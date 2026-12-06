<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContributionItem extends Model
{
    use HasFactory;
    use Concerns\WorkspaceScoped;

    protected $fillable = [
        'workspace_id',
        'contribution_id',
        'inventory_item_id',
        'name',
        'category',
        'category_description',
        'subcategory',
        'product_description',
        'quantity',
        'unit',
        'base_unit',
        'conversion_factor',
        'equivalent_quantity',
        'condition',
        'expiration_date',
        'brand',
        'model',
        'serial_number',
        'estimated_value',
        'estimated_unit_value',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'conversion_factor' => 'decimal:4',
            'equivalent_quantity' => 'decimal:4',
            'estimated_value' => 'decimal:2',
            'estimated_unit_value' => 'decimal:2',
            'expiration_date' => 'date',
        ];
    }

    public function contribution(): BelongsTo
    {
        return $this->belongsTo(Contribution::class);
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }
}
