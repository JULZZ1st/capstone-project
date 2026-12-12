<?php

namespace App\Services\Inventory;

use App\Models\InventoryItem;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CreateInventoryItem
{
    public function handle(array $data, User $user, ResolveInventoryClassification $resolver): InventoryItem
    {
        Gate::forUser($user)->authorize('create', InventoryItem::class);

        return DB::transaction(function () use ($data, $user, $resolver) {
            $initialQuantity = (float) $data['initial_quantity'];
            $factor = (float) ($data['base_unit_factor'] ?? 1);
            $initialBaseQuantity = round($initialQuantity * $factor, 4);
            $minimumBaseQuantity = round((float) $data['minimum_reserve_quantity'] * $factor, 4);
            $category = $resolver->category($user, $data['category'], $data['custom_category'] ?? null);
            $subcategory = $resolver->subcategory($user, $category, $data['subcategory_selection'] ?? null, $data['custom_subcategory'] ?? null);

            $item = InventoryItem::query()->create([
                'sku' => null,
                'brand_name' => Arr::get($data, 'brand_name'),
                'classification' => $data['classification'] ?? 'non_returnable',
                'base_unit_factor' => $data['base_unit_factor'] ?? 1,
                'base_unit' => $data['base_unit'] ?? $data['unit'],
                'name' => $data['name'],
                'category' => $category->key,
                'inventory_subcategory_id' => $subcategory?->id,
                'unit' => $data['unit'],
                'quantity' => $initialBaseQuantity,
                'total_quantity' => $initialBaseQuantity,
                'current_quantity' => $initialBaseQuantity,
                'minimum_reserve_quantity' => $minimumBaseQuantity,
                'estimated_unit_value' => Arr::get($data, 'estimated_unit_value'),
                'expires_at' => Arr::get($data, 'expires_at'),
                'batch_number' => Arr::get($data, 'batch_number'),
                'storage_location' => $data['storage_location'],
                'description' => Arr::get($data, 'description'),
                'notes' => Arr::get($data, 'notes'),
                'received_at' => now(),
                'status' => $data['status'] ?? config('inventory.defaults.status'),
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
            app(GenerateInventorySku::class)->assign($item);

            if ($initialQuantity > 0) {
                $item->stockMovements()->create([
                    'created_by' => $user->id,
                    'movement_type' => 'stock_in',
                    'transaction_reference' => 'STK-IN-'.strtoupper(substr((string) \Illuminate\Support\Str::uuid(), 0, 12)),
                    'quantity' => $initialQuantity,
                    'quantity_before' => 0,
                    'quantity_after' => $initialBaseQuantity,
                    'reason' => 'new_donation',
                    'remarks' => 'Initial inventory quantity.',
                ]);

                $item->forceFill(['last_movement_at' => now()])->save();
            }

            return $item;
        });
    }
}
