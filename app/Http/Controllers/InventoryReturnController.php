<?php

namespace App\Http\Controllers;

use App\Models\InventoryItem;
use App\Models\InventoryMovementReturn;
use App\Models\InventoryStockMovement;
use App\Models\SecurityActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryReturnController extends Controller
{
    public function store(Request $request, InventoryItem $inventoryItem, InventoryStockMovement $movement): RedirectResponse
    {
        Gate::authorize('adjustStock', $inventoryItem);
        abort_unless((int) $movement->inventory_item_id === (int) $inventoryItem->id && $movement->movement_type === 'stock_out', 404);
        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'returned_at' => ['required', 'date', 'before_or_equal:today'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        DB::transaction(function () use ($data, $movement, $inventoryItem, $request): void {
            $loan = InventoryStockMovement::query()->lockForUpdate()->findOrFail($movement->id);
            if (InventoryMovementReturn::query()->where('idempotency_key', $data['idempotency_key'])->exists()) {
                throw ValidationException::withMessages(['quantity' => 'This return has already been recorded. Refresh the movement history before recording another return.']);
            }
            $open = (float) $loan->quantity - (float) $loan->returned_quantity;
            if ((float) $data['quantity'] > $open) {
                throw ValidationException::withMessages(['quantity' => 'Returned quantity cannot exceed the outstanding borrowed quantity.']);
            }
            $item = InventoryItem::query()->lockForUpdate()->findOrFail($inventoryItem->id);
            $before = (float) $item->current_quantity;
            $after = round($before + ((float) $data['quantity'] * (float) ($item->base_unit_factor ?: 1)), 4);
            $return = InventoryMovementReturn::query()->create([
                'stock_movement_id' => $loan->id,
                'created_by' => $request->user()->id,
                'quantity' => $data['quantity'],
                'returned_at' => $data['returned_at'],
                'reference_number' => $data['reference_number'] ?? null,
                'idempotency_key' => $data['idempotency_key'],
            ]);
            $loan->increment('returned_quantity', $data['quantity']);
            $item->stockMovements()->create([
                'created_by' => $request->user()->id,
                'movement_type' => 'return',
                'quantity' => $data['quantity'],
                'quantity_before' => $before,
                'quantity_after' => $after,
                'reason' => 'returned_borrowed_item',
                'reference_number' => $return->reference_number ?: $loan->transaction_reference,
                'transaction_reference' => 'RET-'.strtoupper(substr((string) Str::uuid(), 0, 12)),
                'batch_number' => $item->batch_number,
                'processed_at' => $data['returned_at'],
                'remarks' => "Partial or full return for movement {$loan->transaction_reference}.",
            ]);
            $item->forceFill(['current_quantity' => $after, 'quantity' => (int) round($after), 'last_movement_at' => now(), 'updated_by' => $request->user()->id])->save();
            SecurityActivityEvent::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'inventory_return_recorded',
                'summary' => "{$request->user()->name} recorded a return of {$data['quantity']} {$item->unit} for {$item->name}.",
                'metadata' => ['inventory_item_id' => $item->id, 'stock_movement_id' => $loan->id, 'quantity' => $data['quantity'], 'outstanding_quantity' => $open - (float) $data['quantity']],
                'occurred_at' => now(),
            ]);
        });

        return back()->with('success', 'Return recorded and available stock updated.');
    }
}
