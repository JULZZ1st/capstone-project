<?php

namespace App\Services\Inventory;

use App\Models\InventoryItem;
use App\Models\InventoryStockMovement;

class InventoryStockBalance
{
    public function borrowedBaseQuantity(): float
    {
        return round(array_sum($this->borrowedBaseQuantityByItem()), 4);
    }

    /** @return array<int, float> */
    public function borrowedBaseQuantityByItem(): array
    {
        $openLoans = InventoryStockMovement::query()
            ->where('movement_type', 'stock_out')
            ->whereNotNull('expected_return_at')
            ->whereHas('inventoryItem', fn ($query) => $query->where('classification', 'returnable'))
            ->with('inventoryItem:id,classification,base_unit_factor')
            ->get(['id', 'inventory_item_id', 'quantity', 'returned_quantity']);

        return $openLoans->reduce(function (array $byItem, InventoryStockMovement $movement): array {
            $outstanding = max(0, (float) $movement->quantity - (float) $movement->returned_quantity);
            $factor = max((float) ($movement->inventoryItem?->base_unit_factor ?: 1), 0.0001);
            $itemId = (int) $movement->inventory_item_id;
            $byItem[$itemId] = ($byItem[$itemId] ?? 0) + ($outstanding * $factor);

            return $byItem;
        }, []);
    }

    public function totalBaseQuantity(): float
    {
        return (float) InventoryItem::query()->sum('total_quantity');
    }
}
