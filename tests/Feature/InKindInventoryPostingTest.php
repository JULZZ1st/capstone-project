<?php

namespace Tests\Feature;

use App\Models\Contribution;
use App\Models\ContributionItem;
use App\Models\Donor;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryStockMovement;
use App\Models\InventoryUnit;
use App\Models\User;
use App\Services\Contributions\LogContribution;
use App\Services\Inventory\PostContributionToInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InKindInventoryPostingTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_in_kind_contribution_does_not_post_until_verified(): void
    {
        $user = User::factory()->create();
        $donor = $this->donor('New Inventory Donor');

        $response = $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'in_kind',
            'donor_id' => $donor->id,
            'items' => [[
                'name' => 'Rice',
                'category' => 'food_relief',
                'quantity' => 10,
                'unit' => 'sack',
                'condition' => 'new',
            ]],
        ]);

        $response->assertSessionDoesntHaveErrors();
        $contribution = Contribution::query()->latest('id')->firstOrFail();
        $item = ContributionItem::query()->where('contribution_id', $contribution->id)->firstOrFail();
        $this->assertSame('received', $contribution->status);
        $this->assertNull($item->inventory_item_id);
        $this->assertDatabaseMissing('inventory_stock_movements', ['contribution_item_id' => $item->id]);

        $contribution->forceFill(['status' => 'verified'])->save();
        app(PostContributionToInventory::class)->handle($contribution->fresh(), $user);
        $item->refresh();
        $inventoryItem = InventoryItem::query()->whereKey($item->inventory_item_id)->firstOrFail();
        $movement = InventoryStockMovement::query()->where('contribution_item_id', $item->id)->firstOrFail();
        $this->assertSame('food', $inventoryItem->category);
        $this->assertSame('sack', $inventoryItem->unit);
        $this->assertSame(10.0, (float) $inventoryItem->current_quantity);
        $this->assertSame(10.0, (float) $movement->quantity);
        $this->assertSame(0.0, (float) $movement->quantity_before);
        $this->assertSame(10.0, (float) $movement->quantity_after);
        $this->assertSame($contribution->receipt_number, $movement->reference_number);

        $this->actingAs($user)
            ->get(route('inventory.show', $inventoryItem))
            ->assertOk()
            ->assertSee($contribution->receipt_number);
    }

    public function test_classified_items_persist_conversion_and_value_then_post_base_quantity_once(): void
    {
        $user = User::factory()->create();
        $donor = $this->donor('Classified Donation Donor');
        $food = InventoryCategory::query()->where('key', 'food')->firstOrFail();
        $subcategory = $food->subcategories()->firstOrCreate(
            ['key' => 'rice_grains'],
            ['label' => 'Rice & Grains', 'is_active' => true],
        );

        $payload = [
            'donation_type' => 'in_kind',
            'donor_id' => $donor->id,
            'items' => [[
                'category' => 'food', 'subcategory' => $subcategory->key,
                'brand' => 'Harvest', 'name' => 'Premium Rice', 'product_description' => '25 kg sack',
                'quantity' => 2, 'unit' => 'sack', 'base_unit' => 'kilogram', 'conversion_factor' => 25,
                'condition' => 'new', 'estimated_unit_value' => 1500,
            ]],
        ];

        $this->actingAs($user)->post(route('donations.store'), $payload)
            ->assertRedirect()->assertSessionDoesntHaveErrors();
        $contribution = Contribution::query()->latest('id')->firstOrFail();
        $item = ContributionItem::query()->where('contribution_id', $contribution->id)->firstOrFail();

        $this->assertSame('rice_grains', $item->subcategory);
        $this->assertSame('Harvest', $item->brand);
        $this->assertSame('25 kg sack', $item->product_description);
        $this->assertSame('kilogram', $item->base_unit);
        $this->assertSame(25.0, (float) $item->conversion_factor);
        $this->assertSame(50.0, (float) $item->equivalent_quantity);
        $this->assertSame(3000.0, (float) $item->estimated_value);
        $this->assertNull($item->inventory_item_id, 'Received but unverified donations must not change stock.');

        $contribution->forceFill(['status' => 'verified'])->save();
        app(PostContributionToInventory::class)->handle($contribution->fresh(), $user);
        $item->refresh();
        $inventoryItem = $item->inventoryItem()->firstOrFail();
        $sku = $inventoryItem->sku;
        $this->assertSame(50.0, (float) $inventoryItem->current_quantity);
        $this->assertSame('kilogram', $inventoryItem->unit, 'Inventory balances should use the normalized base unit.');
        $this->assertSame('kilogram', $inventoryItem->base_unit);
        $this->assertStringStartsWith('IK-FOOD-PREMIUM-RICE-', $sku);
        $this->assertSame(50.0, (float) InventoryStockMovement::query()->where('contribution_item_id', $item->id)->firstOrFail()->quantity);

        app(PostContributionToInventory::class)->handle($contribution->fresh(), $user);
        $this->assertSame(1, InventoryStockMovement::query()->where('contribution_item_id', $item->id)->count());
        $this->assertSame($sku, $inventoryItem->fresh()->sku);
        $this->assertSame(50.0, (float) $inventoryItem->fresh()->current_quantity);
    }

    public function test_inactive_units_and_parent_mismatched_subcategories_are_rejected(): void
    {
        $user = User::factory()->create();
        $donor = $this->donor('Classification Validation Donor');
        $food = InventoryCategory::query()->where('key', 'food')->firstOrFail();
        $subcategory = $food->subcategories()->firstOrFail();
        InventoryUnit::query()->create(['key' => 'retired_unit', 'label' => 'Retired Unit', 'is_active' => false]);

        $this->actingAs($user)->from(route('donations.create', ['type' => 'in_kind']))
            ->post(route('donations.store'), [
                'donation_type' => 'in_kind', 'donor_id' => $donor->id,
                'items' => [[
                    'name' => 'Invalid Unit Item', 'category' => 'food', 'quantity' => 1,
                    'unit' => 'retired_unit', 'base_unit' => 'kilogram', 'conversion_factor' => 1, 'condition' => 'new',
                ]],
            ])->assertSessionHasErrors('items.0.unit');

        $this->actingAs($user)->from(route('donations.create', ['type' => 'in_kind']))
            ->post(route('donations.store'), [
                'donation_type' => 'in_kind', 'donor_id' => $donor->id,
                'items' => [[
                    'name' => 'Mismatched Subcategory Item', 'category' => 'medical_supplies',
                    'subcategory' => $subcategory->key, 'quantity' => 1,
                    'unit' => 'box', 'base_unit' => 'box', 'conversion_factor' => 1, 'condition' => 'new',
                ]],
            ])->assertSessionHasErrors('items.0.subcategory');
    }

    public function test_received_is_not_a_user_selectable_status_control(): void
    {
        $user = User::factory()->create();
        $contribution = Contribution::query()->create([
            'donor_id' => $this->donor('Status Control Donor')->id,
            'created_by' => $user->id,
            'type' => 'in_kind',
            'status' => 'pending',
            'received_at' => now(),
            'receipt_number' => 'DON-STATUS-CONTROL-001',
        ]);

        $this->actingAs($user)
            ->get(route('donations.index'))
            ->assertOk()
            ->assertDontSee('<option value="received"', false);

        $this->actingAs($user)
            ->get(route('donations.show', $contribution))
            ->assertOk()
            ->assertDontSee('<option value="received"', false);
    }

    public function test_legacy_in_kind_transition_to_received_does_not_post_inventory(): void
    {
        $user = User::factory()->create();
        $contribution = Contribution::query()->create([
            'donor_id' => $this->donor('Legacy Transition Donor')->id,
            'created_by' => $user->id,
            'type' => 'in_kind',
            'status' => 'pending',
            'received_at' => now(),
            'receipt_number' => 'DON-LEGACY-TRANSITION-001',
        ]);
        $item = $contribution->items()->create([
            'name' => 'Legacy Rice',
            'category' => 'food_relief',
            'quantity' => 6,
            'unit' => 'sack',
            'condition' => 'good',
        ]);

        $this->actingAs($user)
            ->patch(route('donations.update', $contribution), ['status' => 'received'])
            ->assertRedirect();

        $this->assertSame('received', $contribution->fresh()->status);
        $this->assertSame(0, InventoryStockMovement::query()->where('contribution_item_id', $item->id)->count());
        $this->assertNull($item->fresh()->inventory_item_id);

        $this->actingAs($user)
            ->patch(route('donations.update', $contribution), ['status' => 'received'])
            ->assertRedirect();

        $this->assertSame(0, InventoryStockMovement::query()->where('contribution_item_id', $item->id)->count());
    }

    public function test_posting_reuses_an_active_matching_inventory_item(): void
    {
        $user = User::factory()->create();
        $donor = $this->donor('Existing Inventory Donor');
        $inventoryItem = InventoryItem::query()->create([
            'name' => 'Rice',
            'category' => 'food',
            'unit' => 'sack',
            'quantity' => 5,
            'current_quantity' => 5,
            'minimum_reserve_quantity' => 0,
            'storage_location' => 'Main Storage',
            'status' => 'active',
            'received_at' => now(),
        ]);

        $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'in_kind',
            'donor_id' => $donor->id,
            'items' => [[
                'name' => 'Rice',
                'category' => 'food_relief',
                'quantity' => 3,
                'unit' => 'sack',
                'condition' => 'good',
            ]],
        ])->assertSessionDoesntHaveErrors();

        $contribution = Contribution::query()->latest('id')->firstOrFail();
        $contribution->forceFill(['status' => 'verified'])->save();
        app(PostContributionToInventory::class)->handle($contribution, $user);

        $this->assertSame(1, InventoryItem::query()->where('name', 'Rice')->count());
        $this->assertSame(8.0, (float) $inventoryItem->fresh()->current_quantity);
        $this->assertDatabaseHas('contribution_items', [
            'inventory_item_id' => $inventoryItem->id,
            'name' => 'Rice',
        ]);
    }

    public function test_reposting_a_contribution_item_does_not_duplicate_stock_in(): void
    {
        $user = User::factory()->create();
        $contribution = Contribution::query()->create([
            'donor_id' => $this->donor('Retry Donor')->id,
            'created_by' => $user->id,
            'type' => 'in_kind',
            'status' => 'verified',
            'received_at' => now(),
            'receipt_number' => 'DON-RETRY-001',
        ]);
        $item = $contribution->items()->create([
            'name' => 'Rice',
            'category' => 'food_relief',
            'quantity' => 4,
            'unit' => 'sack',
            'condition' => 'new',
        ]);
        $poster = app(PostContributionToInventory::class);

        $poster->handle($contribution, $user);
        $poster->handle($contribution->fresh(), $user);

        $this->assertSame(1, InventoryStockMovement::query()->where('contribution_item_id', $item->id)->count());
        $this->assertSame(4.0, (float) InventoryItem::query()->where('name', 'Rice')->firstOrFail()->current_quantity);
    }

    public function test_returnable_release_tracks_partial_returns_without_over_returning(): void
    {
        $user = User::factory()->create();
        $item = InventoryItem::query()->create([
            'name' => 'Chairs', 'category' => 'furniture', 'unit' => 'piece',
            'quantity' => 20, 'current_quantity' => 20, 'minimum_reserve_quantity' => 0,
            'storage_location' => 'Hall', 'status' => 'active', 'classification' => 'returnable',
        ]);
        $this->actingAs($user)->get(route('inventory.stock-out'))->assertOk()->assertSee('Release Inventory');
        $this->actingAs($user)->post(route('inventory.stock-out.store', $item), [
            'movement_type' => 'stock_out', 'quantity' => 20, 'reason' => 'distribution',
            'responsible_party' => 'Community Hall', 'expected_return_at' => today()->addDays(10)->toDateString(),
        ])->assertRedirect();
        $loan = InventoryStockMovement::query()->where('inventory_item_id', $item->id)->where('movement_type', 'stock_out')->firstOrFail();
        $this->assertSame(0.0, (float) $item->fresh()->current_quantity);

        $this->actingAs($user)->post(route('inventory.returns.store', [$item, $loan]), [
            'quantity' => 12, 'returned_at' => today()->toDateString(), 'condition' => 'good', 'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertRedirect();
        $this->assertSame(12.0, (float) $item->fresh()->current_quantity);
        $this->assertSame(8.0, (float) $loan->fresh()->quantity - (float) $loan->fresh()->returned_quantity);

        $this->actingAs($user)->post(route('inventory.returns.store', [$item, $loan]), [
            'quantity' => 9, 'returned_at' => today()->toDateString(), 'condition' => 'good', 'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertSessionHasErrors('quantity');
        $this->assertSame(12.0, (float) $item->fresh()->current_quantity);
    }

    public function test_item_packaging_factor_tracks_stock_in_base_units(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('inventory.store'), [
            'name' => 'Rice Sack', 'brand_name' => 'Harvest', 'category' => 'food',
            'unit' => 'sack', 'base_unit' => 'kilogram', 'base_unit_factor' => 50,
            'initial_quantity' => 1, 'minimum_reserve_quantity' => 0.5,
            'storage_location' => 'Main Store', 'status' => 'active', 'classification' => 'non_returnable',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();
        $item = InventoryItem::query()->where('name', 'Rice Sack')->firstOrFail();
        $this->assertSame(50.0, (float) $item->current_quantity);
        $this->assertSame(25.0, (float) $item->minimum_reserve_quantity);
        $this->assertSame('IK-', substr($item->sku, 0, 3));
        $this->assertSame('Harvest', $item->brand_name);

        $this->actingAs($user)->post(route('inventory.adjustments.store', $item), [
            'movement_type' => 'stock_out', 'quantity' => 0.5, 'reason' => 'distribution',
        ])->assertRedirect();
        $this->assertSame(25.0, (float) $item->fresh()->current_quantity);
    }

    public function test_multi_item_posting_rolls_back_contribution_and_inventory_when_any_item_cannot_post(): void
    {
        $user = User::factory()->create();
        $donor = $this->donor('Rollback Donor');
        InventoryCategory::query()->where('key', 'medical_supplies')->update(['is_active' => false]);

        try {
            app(LogContribution::class)->handle([
                'donation_type' => 'in_kind',
                'donor_id' => $donor->id,
                'items' => [
                    ['name' => 'Rice', 'category' => 'food_relief', 'quantity' => 5, 'unit' => 'sack', 'condition' => 'new'],
                    ['name' => 'Bandages', 'category' => 'medical_health', 'quantity' => 2, 'unit' => 'box', 'condition' => 'new'],
                ],
            ], $user);

            $contribution = Contribution::query()->firstOrFail();
        $contribution->forceFill(['status' => 'verified'])->save();
            app(PostContributionToInventory::class)->handle($contribution, $user);
            $this->fail('Posting should fail when a mapped inventory category is inactive.');
        } catch (ValidationException) {
            $this->assertSame(1, Contribution::query()->count());
            $this->assertSame(2, ContributionItem::query()->count());
            $this->assertSame(0, InventoryItem::query()->count());
            $this->assertSame(0, InventoryStockMovement::query()->count());
        }
    }

    public function test_negative_in_kind_quantity_is_rejected_before_any_posting(): void
    {
        $response = $this->actingAs(User::factory()->create())->post(route('donations.store'), [
            'donation_type' => 'in_kind',
            'donor_id' => $this->donor('Negative Quantity Donor')->id,
            'items' => [[
                'name' => 'Rice',
                'category' => 'food_relief',
                'quantity' => -1,
                'unit' => 'sack',
                'condition' => 'new',
            ]],
        ]);

        $response->assertSessionHasErrors('items.0.quantity');
        $this->assertSame(0, Contribution::query()->count());
        $this->assertSame(0, InventoryStockMovement::query()->count());
    }

    public function test_simplified_donation_search_covers_item_names(): void
    {
        $user = User::factory()->create();
        $matchingDonor = $this->donor('Filter Match Donor');
        $otherDonor = $this->donor('Filter Other Donor');
        $matching = Contribution::query()->create([
            'donor_id' => $matchingDonor->id,
            'created_by' => $user->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 750,
            'received_at' => Carbon::parse('2026-11-05'),
        ]);
        $matching->forceFill(['receipt_number' => 'DON-FILTER-MATCH'])->save();
        $other = Contribution::query()->create([
            'donor_id' => $otherDonor->id,
            'created_by' => $user->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 2500,
            'received_at' => Carbon::parse('2026-10-01'),
        ]);
        $other->forceFill(['receipt_number' => 'DON-FILTER-OTHER'])->save();
        $matching->items()->create([
            'name' => 'Rice Packs',
            'category' => 'food_relief',
            'quantity' => 2,
            'unit' => 'pack',
            'condition' => 'new',
        ]);
        $other->items()->create([
            'name' => 'Blankets',
            'category' => 'furniture_fixtures',
            'quantity' => 2,
            'unit' => 'piece',
            'condition' => 'good',
        ]);

        $this->actingAs($user)->get(route('donations.index', [
            'search' => 'Rice Packs',
            'type' => 'cash',
        ]))->assertOk()
            ->assertSee('DON-FILTER-MATCH')
            ->assertDontSee('DON-FILTER-OTHER');
    }

    private function donor(string $name): Donor
    {
        return Donor::query()->create([
            'donor_type' => 'individual',
            'full_name' => $name,
            'address' => 'Brgy. San Isidro',
            'contact_number' => '09171234567',
            'status' => config('donors.defaults.status'),
        ]);
    }
}
