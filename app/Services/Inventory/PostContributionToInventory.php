<?php

namespace App\Services\Inventory;

use App\Models\Contribution;
use App\Models\ContributionItem;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventorySubcategory;
use App\Models\InventoryStockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PostContributionToInventory
{
    /**
     * Post a received in-kind contribution exactly once per contribution item.
     *
     * This method deliberately does not handle distribution or stock-out. It
     * only records the receipt represented by the contribution item.
     */
    public function handle(Contribution $contribution, User $user): void
    {
        if (! $contribution->isInKind() || $contribution->status !== 'received') {
            return;
        }

        Gate::forUser($user)->authorize('postInventory', $contribution);

        DB::transaction(function () use ($contribution, $user): void {
            $items = ContributionItem::query()
                ->where('contribution_id', $contribution->id)
                ->lockForUpdate()
                ->get();

            foreach ($items as $item) {
                $this->postItem($contribution, $item, $user);
            }
        });
    }

    private function postItem(Contribution $contribution, ContributionItem $item, User $user): void
    {
        $quantity = (float) $item->quantity;

        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'items' => "The quantity for {$item->name} must be greater than zero.",
            ]);
        }

        $existingMovement = InventoryStockMovement::query()
            ->where('contribution_item_id', $item->id)
            ->lockForUpdate()
            ->first();

        if ($existingMovement) {
            if ((int) $item->inventory_item_id !== (int) $existingMovement->inventory_item_id) {
                $item->forceFill(['inventory_item_id' => $existingMovement->inventory_item_id])->save();
            }

            return;
        }

        $inventoryItem = $item->inventory_item_id
            ? InventoryItem::query()->whereKey($item->inventory_item_id)->lockForUpdate()->first()
            : $this->findMatchingInventoryItem($item);

        if (! $inventoryItem) {
            $inventoryItem = $this->createInventoryItem($contribution, $item, $user);
        }

        if ($inventoryItem->status !== config('inventory.defaults.status')) {
            throw ValidationException::withMessages([
                'items' => "The inventory item for {$item->name} is not active and cannot receive stock.",
            ]);
        }

        $quantityBefore = (float) $inventoryItem->current_quantity;
        $totalBefore = (float) ($inventoryItem->total_quantity ?? $inventoryItem->current_quantity);
        $baseUnit = $item->base_unit ?: ($inventoryItem->base_unit ?: $inventoryItem->unit);
        $baseQuantity = (float) ($item->equivalent_quantity
            ?? round($quantity * (float) ($item->conversion_factor ?: 1), 4));
        $quantityAfter = round($quantityBefore + $baseQuantity, 4);
        $skuGenerator = app(GenerateInventorySku::class);
        $skuGenerator->assign($inventoryItem);

        $movement = InventoryStockMovement::query()->create([
            'inventory_item_id' => $inventoryItem->id,
            'contribution_item_id' => $item->id,
            'transaction_reference' => sprintf('STK-IN-%d-%d', $contribution->id, $item->id),
            'created_by' => $user->id,
            'movement_type' => 'stock_in',
            'quantity' => $baseQuantity,
            'quantity_before' => $quantityBefore,
            'quantity_after' => $quantityAfter,
            'reason' => 'new_donation',
            'reference_number' => $contribution->receipt_number,
            'remarks' => sprintf(
                'Received %s %s (%s %s base quantity) from contribution %s.',
                rtrim(rtrim(number_format($quantity, 2, '.', ''), '0'), '.'),
                $item->unit,
                rtrim(rtrim(number_format($baseQuantity, 4, '.', ''), '0'), '.'),
                $baseUnit,
                $contribution->receipt_number,
            ),
        ]);

        if (! $movement->exists) {
            throw new \RuntimeException('The inventory stock movement could not be recorded.');
        }

        $inventoryItem->forceFill([
            'quantity' => round($totalBefore + $baseQuantity, 4),
            'total_quantity' => round($totalBefore + $baseQuantity, 4),
            'current_quantity' => $quantityAfter,
            'last_movement_at' => now(),
            'updated_by' => $user->id,
        ])->save();

        $item->forceFill(['inventory_item_id' => $inventoryItem->id])->save();
    }

    private function findMatchingInventoryItem(ContributionItem $item): ?InventoryItem
    {
        $category = $this->inventoryCategory($item->category);
        $name = trim($item->name);
        $subcategoryId = $this->subcategoryId($item, $category);

        return InventoryItem::query()
            ->active()
            ->where('category', $category)
            ->when($subcategoryId, fn ($query) => $query->where('inventory_subcategory_id', $subcategoryId), fn ($query) => $query->whereNull('inventory_subcategory_id'))
            ->where(function ($query) use ($item): void {
                $query->where('base_unit', $item->base_unit ?: $item->unit)
                    ->orWhere(function ($legacy) use ($item): void {
                        $legacy->whereNull('base_unit')->where('unit', $item->base_unit ?: $item->unit);
                    });
            })
            ->whereRaw('LOWER(COALESCE(brand_name, "")) = ?', [Str::lower(trim((string) $item->brand))])
            ->whereRaw('LOWER(name) = ?', [Str::lower($name)])
            ->lockForUpdate()
            ->first();
    }

    private function createInventoryItem(Contribution $contribution, ContributionItem $item, User $user): InventoryItem
    {
        $category = $this->inventoryCategory($item->category);
        $subcategoryId = $this->subcategoryId($item, $category);
        $categoryExists = InventoryCategory::query()
            ->active()
            ->where('key', $category)
            ->exists();

        if (! $categoryExists) {
            throw ValidationException::withMessages([
                'items' => "The inventory category for {$item->name} is not available.",
            ]);
        }

        $quantity = (float) $item->quantity;
        $factor = (float) ($item->conversion_factor ?: 1);
        $unitValue = $item->estimated_unit_value !== null && $factor > 0
            ? round((float) $item->estimated_unit_value / $factor, 2)
            : null;

        $inventoryItem = InventoryItem::query()->create([
            'sku' => null,
            'brand_name' => $item->brand,
            'classification' => 'non_returnable',
            'name' => trim($item->name),
            'category' => $category,
            'inventory_subcategory_id' => $subcategoryId,
            'unit' => $item->base_unit ?: $item->unit,
            'base_unit' => $item->base_unit ?: $item->unit,
            'base_unit_factor' => 1,
            'quantity' => 0,
            'total_quantity' => 0,
            'current_quantity' => 0,
            'minimum_reserve_quantity' => 0,
            'estimated_unit_value' => $unitValue,
            'expires_at' => $item->expiration_date,
            'batch_number' => "DON-{$contribution->id}-{$item->id}",
            'storage_location' => 'Main Storage',
            'description' => $item->product_description,
            'notes' => "Created automatically from contribution item #{$item->id}.",
            'received_at' => $contribution->received_at ?? now(),
            'status' => config('inventory.defaults.status'),
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        return app(GenerateInventorySku::class)->assign($inventoryItem);
    }

    private function inventoryCategory(string $contributionCategory): string
    {
        return config("inventory.contribution_category_map.{$contributionCategory}")
            ?? $contributionCategory;
    }

    private function subcategoryId(ContributionItem $item, string $categoryKey): ?int
    {
        if (blank($item->subcategory)) {
            return null;
        }

        $id = InventorySubcategory::query()
            ->active()
            ->where('key', $item->subcategory)
            ->whereHas('category', fn ($query) => $query->where('key', $categoryKey))
            ->value('id');

        if ($id === null) {
            throw ValidationException::withMessages([
                'items' => "The selected subcategory for {$item->name} is not available under its inventory category.",
            ]);
        }

        return (int) $id;
    }
}
