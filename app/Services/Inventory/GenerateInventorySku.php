<?php

namespace App\Services\Inventory;

use App\Models\InventoryItem;
use Illuminate\Support\Str;

class GenerateInventorySku
{
    private const CATEGORY_PREFIXES = [
        'food' => 'FOOD',
        'medical_supplies' => 'MED',
        'clothing' => 'CLOTH',
        'hygiene_supplies' => 'HYGIENE',
        'baby_supplies' => 'BABY',
        'shelter_materials' => 'SHELTER',
        'school_supplies' => 'SCHOOL',
        'kitchen_supplies' => 'KITCHEN',
        'water_beverages' => 'WATER',
        'disaster_relief_supplies' => 'RELIEF',
        'senior_care_supplies' => 'SENIOR',
        'other' => 'OTHER',
    ];

    public function assign(InventoryItem $item): InventoryItem
    {
        if (filled($item->sku)) {
            return $item;
        }

        $category = self::CATEGORY_PREFIXES[$item->category]
            ?? Str::upper(Str::limit(Str::slug($item->category), 8, ''));
        $product = Str::upper(Str::limit(Str::slug($item->name), 14, '')) ?: 'ITEM';
        $sku = sprintf('IK-%s-%s-%06d', $category ?: 'ITEM', $product, $item->getKey());

        $item->forceFill(['sku' => $sku])->save();

        return $item;
    }
}
