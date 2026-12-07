<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class InventoryMovementReturn extends Model
{
    protected $fillable = ['stock_movement_id', 'created_by', 'quantity', 'item_condition', 'returned_at', 'reference_number', 'remarks', 'idempotency_key'];
    protected function casts(): array { return ['quantity' => 'decimal:4', 'returned_at' => 'datetime']; }

    public function stockMovement(): BelongsTo
    {
        return $this->belongsTo(InventoryStockMovement::class, 'stock_movement_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
