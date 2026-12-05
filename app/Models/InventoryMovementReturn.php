<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryMovementReturn extends Model
{
    protected $fillable = ['stock_movement_id', 'created_by', 'quantity', 'returned_at', 'reference_number', 'idempotency_key'];
    protected function casts(): array { return ['quantity' => 'decimal:4', 'returned_at' => 'datetime']; }
}
