<?php

namespace App\Services\Reports;

use App\Models\InventoryStockMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class InKindAuditReportBuilder
{
    /**
     * @return array{period: Carbon, summary: array{movement_count: int, item_count: int, stock_in_quantity: float, stock_out_quantity: float, adjustment_quantity: float}, movements: Collection}
     */
    public function build(int $year, int $month, string $periodType = 'monthly', ?string $date = null, ?string $search = null, ?string $sort = null): array
    {
        if ($periodType === 'quarterly') {
            $month = (int) (ceil($month / 3) * 3 - 2);
        }
        $start = match ($periodType) {
            'daily' => Carbon::parse($date ?? now()->toDateString())->startOfDay(),
            'yearly' => Carbon::create($year, 1, 1)->startOfYear(),
            'quarterly' => Carbon::create($year, $month, 1)->startOfQuarter(),
            default => Carbon::create($year, $month, 1)->startOfMonth(),
        };
        $end = match ($periodType) {
            'daily' => $start->copy()->endOfDay(),
            'yearly' => $start->copy()->endOfYear(),
            'quarterly' => $start->copy()->endOfQuarter(),
            default => $start->copy()->endOfMonth(),
        };
        $periodLabel = match ($periodType) {
            'daily' => $start->format('F j, Y'),
            'yearly' => $start->format('Y'),
            'quarterly' => sprintf('Q%d %d', (int) ceil($month / 3), $year),
            default => $start->format('F Y'),
        };

        $movements = InventoryStockMovement::query()
            ->with([
                'inventoryItem:id,sku,name,category,inventory_subcategory_id,unit,base_unit,classification',
                'inventoryItem.subcategory:id,label',
                'creator:id,name,first_name,last_name',
            ])
            ->whereBetween('created_at', [$start, $end])
            ->latest('created_at')
            ->latest('id')
            ->get();

        if ($search) {
            $needle = strtolower(trim($search));
            $movements = $movements->filter(fn ($movement) => str_contains(strtolower(implode(' ', [$movement->inventoryItem?->name, $movement->movement_type, $movement->reason, $movement->reference_number, $movement->remarks])), $needle));
        }
        if ($sort === 'oldest') $movements = $movements->sortBy('created_at');
        if ($sort === 'name_asc') $movements = $movements->sortBy(fn ($movement) => $movement->inventoryItem?->name);
        $movements = $movements->values();

        return [
            'period' => $start,
            'period_end' => $end,
            'period_label' => $periodLabel,
            'summary' => [
                'movement_count' => $movements->count(),
                'item_count' => $movements->pluck('inventory_item_id')->unique()->count(),
                'stock_in_quantity' => (float) $movements->where('movement_type', 'stock_in')->sum('quantity'),
                'stock_out_quantity' => (float) $movements->where('movement_type', 'stock_out')->sum('quantity'),
                'adjustment_quantity' => (float) $movements->where('movement_type', 'adjustment')->sum('quantity'),
                'return_quantity' => (float) $movements->where('movement_type', 'return')->sum('quantity'),
            ],
            'movements' => $movements,
        ];
    }
}
