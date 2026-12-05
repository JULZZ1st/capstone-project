<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventory\StoreStockAdjustmentRequest;
use App\Http\Requests\Inventory\StoreBulkStockOutRequest;
use App\Models\InventoryItem;
use App\Services\Inventory\AdjustInventoryStock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class InventoryStockOutController extends Controller
{
    public function create(Request $request): View
    {
        Gate::authorize('stockOut', InventoryItem::class);
        $items = InventoryItem::query()->active()->where('current_quantity', '>', 0)->orderBy('name')->get(['id','sku','name','unit','current_quantity','base_unit_factor','classification']);
        return view('inventory.stock-out', compact('items'));
    }

    public function store(StoreStockAdjustmentRequest $request, InventoryItem $inventoryItem, AdjustInventoryStock $adjuster): RedirectResponse
    {
        abort_unless($request->validated('movement_type') === 'stock_out', 422);
        $adjuster->handle($inventoryItem, $request->validated(), $request->user());
        return redirect()->route('inventory.movements')->with('success', 'Stock release recorded.');
    }

    public function storeMany(StoreBulkStockOutRequest $request, AdjustInventoryStock $adjuster): RedirectResponse
    {
        $data = $request->validated();
        $lines = $data['items'];
        unset($data['items']);

        $releasedItems = $adjuster->handleStockOutMany($lines, $data, $request->user());

        return redirect()->route('inventory.movements')
            ->with('success', count($releasedItems).' inventory item'.(count($releasedItems) === 1 ? '' : 's').' released successfully.');
    }
}
