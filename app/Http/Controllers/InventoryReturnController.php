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
        abort_unless(
            (int) $movement->inventory_item_id === (int) $inventoryItem->id
                && $movement->movement_type === 'stock_out'
                && $movement->expected_return_at !== null
                && $inventoryItem->classification === 'returnable',
            404,
        );
        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'returned_at' => ['required', 'date', 'before_or_equal:today'],
            'condition' => ['required', 'in:good,damaged,unusable'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:2000'],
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
            $availableBefore = (float) $item->current_quantity;
            $totalBefore = (float) ($item->total_quantity ?? $item->current_quantity);
            $baseQuantity = round((float) $data['quantity'] * (float) ($item->base_unit_factor ?: 1), 4);
            $condition = $data['condition'];
            $availableAfter = $condition === 'good'
                ? round($availableBefore + $baseQuantity, 4)
                : $availableBefore;
            $totalAfter = in_array($condition, ['damaged', 'unusable'], true)
                ? round($totalBefore - $baseQuantity, 4)
                : $totalBefore;

            if ($totalAfter < 0) {
                throw ValidationException::withMessages(['quantity' => 'The returned quantity exceeds the remaining total stock for this item.']);
            }

            $return = InventoryMovementReturn::query()->create([
                'stock_movement_id' => $loan->id,
                'created_by' => $request->user()->id,
                'quantity' => $data['quantity'],
                'item_condition' => $condition,
                'returned_at' => $data['returned_at'],
                'reference_number' => $data['reference_number'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'idempotency_key' => $data['idempotency_key'],
            ]);
            $loan->increment('returned_quantity', $data['quantity']);
            $item->stockMovements()->create([
                'created_by' => $request->user()->id,
                'movement_type' => 'return',
                'quantity' => $data['quantity'],
                'quantity_before' => $availableBefore,
                'quantity_after' => $availableAfter,
                'reason' => 'borrowed_return_'.$condition,
                'reference_number' => $return->reference_number ?: $loan->transaction_reference,
                'transaction_reference' => 'RET-'.strtoupper(substr((string) Str::uuid(), 0, 12)),
                'batch_number' => $item->batch_number,
                'processed_at' => $data['returned_at'],
                'remarks' => trim(implode(' ', array_filter([
                    "{$condition} return for movement {$loan->transaction_reference}.",
                    $data['remarks'] ?? null,
                    in_array($condition, ['damaged', 'unusable'], true)
                        ? "Total stock: {$totalBefore} → {$totalAfter} base units; not restored to available stock."
                        : "Total stock maintained at {$totalAfter} base units.",
                ]))),
            ]);
            $item->forceFill([
                'current_quantity' => $availableAfter,
                'quantity' => $totalAfter,
                'total_quantity' => $totalAfter,
                'last_movement_at' => now(),
                'updated_by' => $request->user()->id,
            ])->save();
            SecurityActivityEvent::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'inventory_return_recorded',
                'summary' => "{$request->user()->name} recorded a {$condition} return of {$data['quantity']} {$item->unit} for {$item->name}.",
                'metadata' => ['inventory_item_id' => $item->id, 'stock_movement_id' => $loan->id, 'quantity' => $data['quantity'], 'condition' => $condition, 'available_before' => $availableBefore, 'available_after' => $availableAfter, 'total_before' => $totalBefore, 'total_after' => $totalAfter, 'outstanding_quantity' => $open - (float) $data['quantity']],
                'occurred_at' => now(),
            ]);
        });

        return back()->with('success', 'Return recorded and inventory balances updated.');
    }
}
