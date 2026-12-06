<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventory\InventoryIndexRequest;
use App\Http\Requests\Inventory\StoreInventoryItemRequest;
use App\Http\Requests\Inventory\UpdateInventoryItemRequest;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryUnit;
use App\Services\Inventory\CreateInventoryItem;
use App\Services\Inventory\ResolveInventoryClassification;
use App\Services\Inventory\UpdateInventoryItem;
use App\Services\Reports\InventoryReportBuilder;
use App\Services\Reports\InventoryReportPdfExporter;
use App\Support\Authorization\ReportAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use App\Models\InventoryStockMovement;

class InventoryController extends Controller
{
    public function movements(Request $request): View
    {
        Gate::authorize('viewAny', InventoryItem::class);
        $query = InventoryStockMovement::query()->with(['inventoryItem:id,sku,name,category,unit,base_unit', 'creator:id,name,first_name,last_name'])
            ->when($request->filled('type'), fn ($q) => $q->where('movement_type', $request->string('type')))
            ->when($request->filled('item'), fn ($q) => $q->where('inventory_item_id', $request->integer('item')))
            ->when($request->filled('category'), fn ($q) => $q->whereHas('inventoryItem', fn ($item) => $item->where('category', $request->string('category'))))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('created_at', '>=', $request->date('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('created_at', '<=', $request->date('date_to')))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($sub) => $sub->where('transaction_reference', 'like', '%'.$request->string('search').'%')->orWhere('reference_number', 'like', '%'.$request->string('search').'%')->orWhere('reason', 'like', '%'.$request->string('search').'%')->orWhere('responsible_party', 'like', '%'.$request->string('search').'%')->orWhereHas('inventoryItem', fn ($item) => $item->where('name', 'like', '%'.$request->string('search').'%')->orWhere('sku', 'like', '%'.$request->string('search').'%'))))
            ->latest('created_at')->latest('id');
        return view('inventory.movements', [
            'movements' => $query->paginate(30)->withQueryString(),
            'filters' => $request->only(['type','item','category','date_from','date_to','search']),
            'categories' => InventoryCategory::query()->active()->orderBy('label')->get(['key','label']),
        ]);
    }

    public function index(InventoryIndexRequest $request): View|JsonResponse
    {
        $filters = $request->validated();
        $sortDirection = ($filters['sort'] ?? 'updated_desc') === 'updated_asc' ? 'asc' : 'desc';

        $items = InventoryItem::query()
            ->select([
                'id',
                'workspace_id',
                'sku',
                'brand_name',
                'name',
                'category',
                'inventory_subcategory_id',
                'description',
                'unit',
                'base_unit',
                'base_unit_factor',
                'classification',
                'current_quantity',
                'minimum_reserve_quantity',
                'estimated_unit_value',
                'expires_at',
                'batch_number',
                'storage_location',
                'notes',
                'last_audited_at',
                'updated_at',
                'status',
            ])
            ->with('subcategory:id,key,label')
            ->search($filters['search'] ?? null)
            ->category($filters['category'] ?? null)
            ->status($filters['status'] ?? null)
            ->when(($filters['stock_status'] ?? null) === 'low_stock', fn ($q) => $q->lowStock())
            ->when(($filters['stock_status'] ?? null) === 'out_of_stock', fn ($q) => $q->outOfStock())
            ->when(isset($filters['classification']), fn ($q) => $q->where('classification', $filters['classification']))
            ->when(isset($filters['storage_location']), fn ($q) => $q->where('storage_location', $filters['storage_location']))
            ->when(isset($filters['subcategory_id']), fn ($q) => $q->where('inventory_subcategory_id', $filters['subcategory_id']))
            ->orderByRaw(
                'CASE
                    WHEN expires_at < ? AND current_quantity > 0 THEN 4
                    WHEN current_quantity <= 0 THEN 3
                    WHEN current_quantity <= minimum_reserve_quantity * ? THEN 2
                    WHEN current_quantity <= minimum_reserve_quantity THEN 1
                    ELSE 0
                END ASC',
                [now()->toDateString(), (float) config('inventory.critical_stock_ratio')],
            )
            ->orderBy('updated_at', $sortDirection)
            ->orderBy('id', $sortDirection)
            ->paginate(config('inventory.pagination.per_page'))
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json([
                'html' => view('inventory.partials.results', compact('items'))->render(),
            ])->header('Cache-Control', 'no-store, private');
        }

        return view('inventory.index', [
            'items' => $items,
            'filters' => $filters,
            'filterCategories' => InventoryCategory::query()
                ->active()
                ->where(fn ($query) => $query
                    ->whereIn('key', ['food', 'medical_supplies', 'water_beverages', 'other'])
                    ->orWhereNotIn('key', array_keys(config('inventory.categories'))))
                ->orderByRaw('CASE WHEN inventory_categories.key = "other" THEN 1 ELSE 0 END')
                ->orderBy('label')
                ->get(),
            ...$this->referenceData(),
            'inventorySummary' => [
                'items' => InventoryItem::query()->count(),
                'available' => InventoryItem::query()->sum('current_quantity'),
                'low' => InventoryItem::query()->lowStock()->count(),
                'empty' => InventoryItem::query()->outOfStock()->count(),
                'returnable' => InventoryItem::query()->where('classification', 'returnable')->count(),
                'outstanding' => InventoryStockMovement::query()->where('movement_type', 'stock_out')->whereNotNull('expected_return_at')->selectRaw('COALESCE(SUM(quantity - returned_quantity), 0) as total')->value('total'),
            ],
            'filterSubcategories' => \App\Models\InventorySubcategory::query()->active()->orderBy('label')->get(['id','label']),
            'filterLocations' => InventoryItem::query()->whereNotNull('storage_location')->distinct()->orderBy('storage_location')->pluck('storage_location'),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', InventoryItem::class);

        return view('inventory.create', $this->referenceData());
    }

    private function referenceData(?InventoryItem $item = null): array
    {
        return [
            'categories' => InventoryCategory::query()
                ->where(fn ($query) => $query->where('is_active', true)
                    ->when($item, fn ($query) => $query->orWhere('key', $item->category)))
                ->with(['subcategories' => fn ($query) => $query
                    ->where(fn ($query) => $query->where('is_active', true)
                        ->when($item?->inventory_subcategory_id, fn ($query) => $query->orWhere('id', $item->inventory_subcategory_id)))
                    ->orderBy('label')])
                ->orderByRaw('CASE WHEN inventory_categories.key = "other" THEN 1 ELSE 0 END')
                ->orderBy('label')
                ->get(),
            'units' => InventoryUnit::query()
                ->where(fn ($query) => $query->where('is_active', true)
                    ->when($item, fn ($query) => $query->orWhere('key', $item->unit)))
                ->orderBy('label')->get(),
        ];
    }

    public function exportPdf(InventoryIndexRequest $request, InventoryReportBuilder $builder, InventoryReportPdfExporter $exporter): Response
    {
        app(ReportAccess::class)->authorize($request->user(), 'inventory');
        $report = $builder->build($request->validated());

        $filename = sprintf('inventory-summary-report-%s.pdf', now()->toDateString());

        return $exporter->handle($report, $filename);
    }

    public function store(StoreInventoryItemRequest $request, CreateInventoryItem $creator, ResolveInventoryClassification $resolver): RedirectResponse
    {
        $item = $creator->handle($request->validated(), $request->user(), $resolver);

        return redirect()
            ->route('inventory.index')
            ->with('success', 'Inventory item created successfully.')
            ->with('highlight_inventory_item', $item->id);
    }

    public function show(Request $request, InventoryItem $inventoryItem): View|JsonResponse
    {
        Gate::authorize('view', $inventoryItem);

        $inventoryItem->load([
            'creator:id,first_name,last_name,name',
            'updater:id,first_name,last_name,name',
            'subcategory:id,key,label',
        ]);

        $movements = $inventoryItem->stockMovements()
            ->with([
                'creator:id,first_name,last_name,name',
                'contributionItem.contribution:id,receipt_number,donor_id',
                'contributionItem.contribution.donor:id,full_name',
            ])
            ->latest()
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json([
                'html' => view('inventory.partials.details', compact('inventoryItem', 'movements'))->render(),
            ])->header('Cache-Control', 'no-store, private');
        }

        return view('inventory.show', compact('inventoryItem', 'movements'));
    }

    public function edit(InventoryItem $inventoryItem): View
    {
        Gate::authorize('update', $inventoryItem);

        $inventoryItem->load('subcategory:id,key,label');

        return view('inventory.edit', [
            'inventoryItem' => $inventoryItem,
            ...$this->referenceData($inventoryItem),
        ]);
    }

    public function update(UpdateInventoryItemRequest $request, InventoryItem $inventoryItem, ResolveInventoryClassification $resolver, UpdateInventoryItem $updater): RedirectResponse
    {
        $updater->handle($inventoryItem, $request->validated(), $request->user(), $resolver);

        return redirect()
            ->route('inventory.show', $inventoryItem)
            ->with('success', 'Inventory item updated successfully.');
    }
}
