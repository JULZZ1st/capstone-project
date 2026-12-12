<?php

namespace App\Services\Inventory;

use App\Models\InventoryItem;

class InventoryStockBalance
{
    public function totalBaseQuantity(): float
    {
        return (float) InventoryItem::query()->sum('total_quantity');
    }
}
