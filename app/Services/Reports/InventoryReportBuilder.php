<?php

namespace App\Services\Reports;

use App\Models\ContributionItem;
use App\Models\InventoryItem;
use App\Models\InventoryStockMovement;
use Illuminate\Support\Carbon;

class InventoryReportBuilder
{
    /**
     * @param  array{search?: string|null, category?: string|null, status?: string|null}  $filters
     */
    public function build(array $filters = []): array
    {
        $periodType = $filters['period_type'] ?? 'monthly';
        $year = (int) ($filters['year'] ?? now()->year);
        $month = (int) ($filters['month'] ?? now()->month);
        if ($periodType === 'quarterly') {
            $month = (int) (ceil($month / 3) * 3 - 2);
        }
        $periodStart = match ($periodType) {
            'daily' => Carbon::parse($filters['date'] ?? now()->toDateString())->startOfDay(),
            'yearly' => Carbon::create($year, 1, 1)->startOfYear(),
            'quarterly' => Carbon::create($year, $month, 1)->startOfQuarter(),
            default => Carbon::create($year, $month, 1)->startOfMonth(),
        };
        $periodEnd = match ($periodType) {
            'daily' => $periodStart->copy()->endOfDay(),
            'yearly' => $periodStart->copy()->endOfYear(),
            'quarterly' => $periodStart->copy()->endOfQuarter(),
            default => $periodStart->copy()->endOfMonth(),
        };
        $periodLabel = match ($periodType) {
            'daily' => $periodStart->format('F j, Y'),
            'yearly' => $periodStart->format('Y'),
            'quarterly' => sprintf('Q%d %d', (int) ceil($month / 3), $year),
            default => $periodStart->format('F Y'),
        };

        $items = InventoryItem::query()
            ->with('subcategory:id,key,label')
            ->search($filters['search'] ?? null)
            ->category($filters['category'] ?? null)
            ->status($filters['status'] ?? null)
            ->get();

        $items = match ($filters['sort'] ?? null) {
            'highest' => $items->sortByDesc('current_quantity'),
            'lowest' => $items->sortBy('current_quantity'),
            'name_desc' => $items->sortByDesc('name', SORT_NATURAL | SORT_FLAG_CASE),
            default => $items->sortBy([['category', 'asc'], ['name', 'asc']]),
        };

        $summary = InventoryItem::query()
            ->active()
            ->selectRaw(<<<'SQL'
                COUNT(*) as total_items,
                SUM(CASE WHEN current_quantity <= 0 THEN 1 ELSE 0 END) as out_of_stock,
                SUM(CASE WHEN current_quantity > 0 AND current_quantity <= minimum_reserve_quantity THEN 1 ELSE 0 END) as low_stock,
                SUM(CASE WHEN current_quantity > minimum_reserve_quantity THEN 1 ELSE 0 END) as in_stock
            SQL)
            ->first();

        $inKindReceived = ContributionItem::query()
            ->whereHas('contribution', fn ($query) => $query
                ->where('type', 'in_kind')
                ->where('status', 'verified')
                ->whereBetween('received_at', [$periodStart, $periodEnd]))
            ->sum('quantity');

        $movementTotals = InventoryStockMovement::query()
            ->whereBetween('created_at', [$periodStart, $periodEnd])
            ->selectRaw("SUM(CASE WHEN movement_type = 'stock_in' THEN quantity ELSE 0 END) as stock_in")
            ->selectRaw("SUM(CASE WHEN movement_type = 'stock_out' THEN quantity ELSE 0 END) as stock_out")
            ->first();

        return [
            'items' => $items,
            'summary' => $summary,
            'movement_totals' => [
                'in_kind_received' => (float) $inKindReceived,
                'stock_in' => (float) ($movementTotals->stock_in ?? 0),
                'stock_out' => (float) ($movementTotals->stock_out ?? 0),
                'current_stock' => (float) $items->sum('current_quantity'),
                'low_stock' => (int) InventoryItem::query()->active()->lowStock()->count(),
                'critical_stock' => (int) InventoryItem::query()->active()->criticalStock()->count(),
                'expired' => (int) InventoryItem::query()->expired()->count(),
            ],
            'period' => $periodStart,
            'period_end' => $periodEnd,
            'period_label' => $periodLabel,
            'filters' => $filters,
        ];
    }
}
