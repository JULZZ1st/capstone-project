<?php

namespace App\Services\Inventory;

use App\Models\InventoryItem;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AdjustInventoryStock
{
    /**
     * Record a single release for each selected item in one atomic transaction.
     *
     * @param  array<int, array{inventory_item_id: int|string, quantity: int|float|string}>  $lines
     * @return array<int, InventoryItem>
     */
    public function handleStockOutMany(array $lines, array $data, User $user): array
    {
        Gate::forUser($user)->authorize('stockOut', InventoryItem::class);

        return DB::transaction(function () use ($lines, $data, $user): array {
            $updatedItems = [];

            foreach ($lines as $line) {
                $item = InventoryItem::query()
                    ->whereKey($line['inventory_item_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $updatedItems[] = $this->handle($item, [
                    ...$data,
                    'movement_type' => 'stock_out',
                    'quantity' => $line['quantity'],
                ], $user);
            }

            return $updatedItems;
        });
    }

    public function handle(InventoryItem $inventoryItem, array $data, User $user): InventoryItem
    {
        Gate::forUser($user)->authorize('adjustStock', $inventoryItem);

        return DB::transaction(function () use ($inventoryItem, $data, $user) {
            $item = InventoryItem::query()
                ->whereKey($inventoryItem->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($item->status !== config('inventory.defaults.status')) {
                throw ValidationException::withMessages([
                    'movement_type' => 'Stock can only be adjusted for active inventory items.',
                ]);
            }

            Gate::forUser($user)->authorize('adjustStock', $item);

            $quantity = (string) $data['quantity'];
            $baseQuantity = bcmul($quantity, (string) ($item->base_unit_factor ?: 1), 4);
            $quantityBefore = $item->current_quantity;
            $totalBefore = (float) ($item->total_quantity ?? $item->current_quantity);
            $returnableLoan = $data['movement_type'] === 'stock_out' && $item->classification === 'returnable';
            if ($returnableLoan && (blank($data['expected_return_at'] ?? null) || blank($data['responsible_party'] ?? null))) {
                throw ValidationException::withMessages(['expected_return_at' => 'Returnable releases require a responsible party and expected return date.']);
            }
            $quantityAfter = match ($data['movement_type']) {
                'stock_in', 'adjustment' => bcadd($quantityBefore, $baseQuantity, 4),
                'stock_out' => bcsub($quantityBefore, $baseQuantity, 4),
            };
            $totalAfter = $returnableLoan
                ? $totalBefore
                : round($totalBefore + (in_array($data['movement_type'], ['stock_in', 'adjustment'], true) ? (float) $baseQuantity : -(float) $baseQuantity), 4);

            if (bccomp($quantityAfter, '0', 4) < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Stock out cannot reduce current stock below zero.',
                ]);
            }

            $item->stockMovements()->create([
                'created_by' => $user->id,
                'movement_type' => $data['movement_type'],
                'quantity' => $quantity,
                'quantity_before' => $quantityBefore,
                'quantity_after' => $quantityAfter,
                'reason' => $data['reason'],
                'reference_number' => Arr::get($data, 'reference_number'),
                'remarks' => Arr::get($data, 'remarks'),
                'transaction_reference' => 'MOV-'.strtoupper(substr((string) \Illuminate\Support\Str::uuid(), 0, 12)),
                'batch_number' => $item->batch_number,
                'expected_return_at' => Arr::get($data, 'expected_return_at'),
                'responsible_party' => Arr::get($data, 'responsible_party'),
                'processed_at' => now(),
            ]);

            $item->forceFill([
                'quantity' => $totalAfter,
                'total_quantity' => $totalAfter,
                'current_quantity' => $quantityAfter,
                'last_movement_at' => now(),
                'updated_by' => $user->id,
            ])->save();

            SecurityActivityEvent::query()->create([
                'actor_id' => $user->id,
                'action' => 'inventory_stock_'.$data['movement_type'],
                'summary' => "{$user->name} recorded a {$data['movement_type']} movement of {$quantity} for {$item->name}.",
                'metadata' => [
                    'inventory_item_id' => $item->id,
                    'movement_type' => $data['movement_type'],
                    'quantity' => $quantity,
                    'quantity_before' => $quantityBefore,
                    'quantity_after' => $quantityAfter,
                    'reason' => $data['reason'],
                ],
                'occurred_at' => now(),
            ]);

            return $item;
        });
    }
}
