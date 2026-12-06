<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\InventoryStockMovement;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_inventory_index(): void
    {
        $this->get(route('inventory.index'))->assertRedirect(route('login'));
    }

    public function test_authorized_user_can_view_inventory_index(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('inventory.index'));

        $response->assertOk();
        $response->assertSee('In-Kind Inventory');
        $response->assertSee('Search by item name, category, batch, location, or notes');
    }

    public function test_other_category_is_last_in_inventory_category_filter(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('inventory.index'));

        $response->assertOk();
        $html = $response->getContent();

        $foodPosition = strpos($html, 'value="food"');
        $otherPosition = strpos($html, 'value="other"');

        $this->assertNotFalse($foodPosition);
        $this->assertNotFalse($otherPosition);
        $this->assertGreaterThan($foodPosition, $otherPosition);
    }

    public function test_inventory_movement_history_is_paginated_without_dropping_records(): void
    {
        $user = User::factory()->create();
        $item = $this->inventoryItem();

        foreach (range(1, 26) as $index) {
            InventoryStockMovement::query()->create([
                'inventory_item_id' => $item->id,
                'created_by' => $user->id,
                'movement_type' => 'stock_in',
                'quantity' => 1,
                'quantity_before' => $index - 1,
                'quantity_after' => $index,
                'reason' => 'correction',
                'reference_number' => 'HISTORY-'.$index,
                'remarks' => 'Pagination test movement.',
                'created_at' => now()->subMinutes(26 - $index),
                'updated_at' => now()->subMinutes(26 - $index),
            ]);
        }

        $firstPage = $this->actingAs($user)->get(route('inventory.show', $item));
        $firstPage->assertOk()->assertViewHas('movements', fn ($movements) => $movements->perPage() === 25 && $movements->total() === 26);
        $firstPage->assertSee('26.00')->assertSee('Next');

        $this->actingAs($user)
            ->get(route('inventory.show', [$item, 'page' => 2]))
            ->assertOk()
            ->assertViewHas('movements', fn ($movements) => $movements->currentPage() === 2
                && $movements->first()->reference_number === 'HISTORY-1');

        $livePage = $this->getJson(route('inventory.show', [$item, 'page' => 2]))->assertOk();
        $this->assertStringContainsString('>0.00</td>', $livePage->json('html'));
        $this->assertStringContainsString('page=1', $livePage->json('html'));
        $this->assertStringNotContainsString('>26.00</td>', $livePage->json('html'));
    }

    public function test_inventory_search_filters_items(): void
    {
        $matching = $this->inventoryItem(['name' => 'Rice Packs', 'storage_location' => 'Main Hall']);
        $other = $this->inventoryItem(['name' => 'Blankets', 'storage_location' => 'Clinic']);

        $response = $this->actingAs(User::factory()->create())->get(route('inventory.index', [
            'search' => 'Rice',
        ]));

        $response->assertOk();
        $response->assertSee($matching->name);
        $response->assertDontSee($other->name);
    }

    public function test_movement_pages_with_equal_timestamps_keep_a_stable_newest_first_order(): void
    {
        $item = $this->inventoryItem();
        $user = User::factory()->create();
        $ids = [];
        foreach (range(1, 26) as $quantity) {
            $ids[] = $item->stockMovements()->create([
                'created_by' => $user->id, 'movement_type' => 'stock_in',
                'quantity' => 1, 'quantity_before' => $quantity - 1, 'quantity_after' => $quantity,
                'reason' => 'correction', 'created_at' => '2026-11-20 10:00:00',
            ])->id;
        }

        $this->actingAs($user)->get(route('inventory.show', $item))
            ->assertOk()->assertViewHas('movements', fn ($page) => $page->pluck('id')->all() === array_slice(array_reverse($ids), 0, 25));
        $this->get(route('inventory.show', [$item, 'page' => 2]))
            ->assertOk()->assertViewHas('movements', fn ($page) => $page->pluck('id')->all() === [$ids[0]]);
    }

    public function test_inventory_pdf_cannot_bypass_assigned_report_permissions(): void
    {
        $this->inventoryItem();
        $staff = User::factory()->create();
        $permission = \App\Models\SecurityPermission::create([
            'key' => 'view_reports_donations', 'name' => 'Donation reports',
            'description' => 'Donation reports only', 'sort_order' => 1,
        ]);
        $staff->securityPermissions()->attach($permission);

        $this->actingAs($staff)->get(route('inventory.index'))->assertOk();
        $this->get(route('reports.inventory.pdf'))->assertForbidden();
        $this->get(route('inventory.export.pdf'))->assertForbidden();

        $inventoryPermission = \App\Models\SecurityPermission::create([
            'key' => 'view_reports_inventory', 'name' => 'Inventory reports',
            'description' => 'Inventory reports', 'sort_order' => 2,
        ]);
        $staff->securityPermissions()->attach($inventoryPermission);
        $this->get(route('inventory.export.pdf'))->assertOk();
    }

    public function test_live_inventory_refresh_returns_filtered_current_stock(): void
    {
        $item = $this->inventoryItem(['name' => 'Live Rice', 'current_quantity' => 10]);
        $this->inventoryItem(['name' => 'Blankets']);
        $user = User::factory()->create();
        $url = route('inventory.index', ['search' => 'Live Rice']);

        $before = $this->actingAs($user)->getJson($url)->assertOk();
        $this->assertStringContainsString('10.00', $before->json('html'));
        $this->assertStringNotContainsString('Blankets', $before->json('html'));

        $this->post(route('inventory.adjustments.store', $item), [
            'movement_type' => 'stock_out', 'quantity' => 3, 'reason' => 'distribution',
        ])->assertRedirect();

        $after = $this->getJson($url)->assertOk();
        $this->assertStringContainsString('7.00', $after->json('html'));
        $this->assertStringContainsString('adjust-stock-dialog-'.$item->id, $after->json('html'));
        $this->assertStringContainsString('no-store', $after->headers->get('Cache-Control'));
    }

    public function test_live_item_details_include_new_stock_movements(): void
    {
        $item = $this->inventoryItem(['name' => 'Live Stock History', 'current_quantity' => 10]);
        $this->actingAs(User::factory()->create())->post(route('inventory.adjustments.store', $item), [
            'movement_type' => 'stock_in', 'quantity' => 4, 'reason' => 'correction',
        ])->assertRedirect();

        $response = $this->getJson(route('inventory.show', $item))->assertOk();
        $this->assertStringContainsString('14.00', $response->json('html'));
        $this->assertStringContainsString('Stock In', $response->json('html'));
        $this->assertStringContainsString('Recent Stock Movements', $response->json('html'));
    }

    public function test_guest_cannot_poll_inventory(): void
    {
        $item = $this->inventoryItem();
        $this->getJson(route('inventory.index'))->assertUnauthorized();
        $this->getJson(route('inventory.show', $item))->assertUnauthorized();
    }

    public function test_category_filter_limits_inventory_items(): void
    {
        $food = $this->inventoryItem(['name' => 'Canned Goods', 'category' => 'food']);
        $medical = $this->inventoryItem(['name' => 'Bandages', 'category' => 'medical_supplies']);

        $response = $this->actingAs(User::factory()->create())->get(route('inventory.index', [
            'category' => 'food',
        ]));

        $response->assertOk();
        $response->assertSee($food->name);
        $response->assertDontSee($medical->name);
    }

    public function test_inventory_item_creation_records_initial_stock_movement(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('inventory.create'))
            ->assertOk()
            ->assertDontSee('for="status"', false);

        $response = $this->actingAs($user)->post(route('inventory.store'), [
            'name' => 'Hygiene Kits',
            'category' => 'hygiene_supplies',
            'description' => 'Packed family hygiene kits',
            'unit' => 'pack',
            'initial_quantity' => 25,
            'minimum_reserve_quantity' => 10,
            'estimated_unit_value' => 150,
            'expires_at' => now()->addYear()->toDateString(),
            'batch_number' => 'HK-001',
            'storage_location' => 'Supply Room',
            'notes' => 'For evacuation center use.',
        ]);

        $response->assertRedirect(route('inventory.index'));
        $this->assertDatabaseHas('inventory_items', [
            'name' => 'Hygiene Kits',
            'category' => 'hygiene_supplies',
            'current_quantity' => 25,
            'minimum_reserve_quantity' => 10,
            'created_by' => $user->id,
            'status' => config('inventory.defaults.status'),
        ]);
        $this->assertDatabaseHas('inventory_stock_movements', [
            'movement_type' => 'stock_in',
            'quantity' => 25,
            'quantity_before' => 0,
            'quantity_after' => 25,
            'reason' => 'new_donation',
        ]);
    }

    public function test_stock_out_cannot_reduce_inventory_below_zero(): void
    {
        $item = $this->inventoryItem(['current_quantity' => 5, 'quantity' => 5]);

        $response = $this->actingAs(User::factory()->create())->post(route('inventory.adjustments.store', $item), [
            'movement_type' => 'stock_out',
            'quantity' => 6,
            'reason' => 'distribution',
            'reference_number' => null,
            'remarks' => 'Attempted distribution.',
        ]);

        $response->assertSessionHasErrors('quantity');
        $this->assertDatabaseHas('inventory_items', [
            'id' => $item->id,
            'current_quantity' => 5,
        ]);
        $this->assertSame(0, InventoryStockMovement::query()->count());
    }

    public function test_stock_adjustment_updates_quantity_and_records_movement(): void
    {
        $user = User::factory()->create();
        $item = $this->inventoryItem(['current_quantity' => 10, 'quantity' => 10]);

        $response = $this->actingAs($user)->post(route('inventory.adjustments.store', $item), [
            'movement_type' => 'stock_in',
            'quantity' => 4,
            'reason' => 'correction',
            'reference_number' => 'ADJ-100',
            'remarks' => 'Count correction.',
        ]);

        $response->assertRedirect(route('inventory.index'));
        $this->assertDatabaseHas('inventory_items', [
            'id' => $item->id,
            'current_quantity' => 14,
            'updated_by' => $user->id,
        ]);
        $this->assertDatabaseHas('inventory_stock_movements', [
            'inventory_item_id' => $item->id,
            'movement_type' => 'stock_in',
            'quantity_before' => 10,
            'quantity_after' => 14,
            'reference_number' => 'ADJ-100',
        ]);
    }

    public function test_stock_adjustment_is_recorded_in_the_security_audit_log(): void
    {
        $user = User::factory()->create();
        $item = $this->inventoryItem(['current_quantity' => 10, 'quantity' => 10]);

        $this->actingAs($user)->post(route('inventory.adjustments.store', $item), [
            'movement_type' => 'stock_in',
            'quantity' => 4,
            'reason' => 'correction',
            'reference_number' => 'ADJ-AUDIT',
            'remarks' => 'Count correction.',
        ]);

        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'inventory_stock_stock_in',
            'actor_id' => $user->id,
        ]);
    }

    public function test_low_reserve_status_is_computed_from_dynamic_stock(): void
    {
        $item = $this->inventoryItem([
            'name' => 'Rice Sacks',
            'current_quantity' => 2,
            'quantity' => 2,
            'minimum_reserve_quantity' => 10,
        ]);

        $response = $this->actingAs(User::factory()->create())->get(route('inventory.index'));

        $response->assertOk();
        $response->assertSee($item->name);
        $this->assertSame('critical_stock', $item->fresh()->stockStatus());
    }

    public function test_authorized_user_can_export_inventory_summary_pdf(): void
    {
        $this->inventoryItem(['name' => 'Rice Packs', 'category' => 'food']);

        $response = $this->actingAs(User::factory()->create())->get(route('inventory.export.pdf'));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_inventory_pdf_export_respects_search_filter(): void
    {
        $this->inventoryItem(['name' => 'Rice Packs']);
        $this->inventoryItem(['name' => 'Blankets']);

        $response = $this->actingAs(User::factory()->create())->get(route('inventory.export.pdf', ['search' => 'Rice']));

        $response->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $content);
    }

    public function test_guest_cannot_export_inventory_summary_pdf(): void
    {
        $this->get(route('inventory.export.pdf'))->assertRedirect(route('login'));
    }

    public function test_staff_can_make_stock_adjustments_within_their_workspace(): void
    {
        $staffRole = Role::query()->firstOrCreate(
            ['name' => 'staff'],
            config('auth_defaults.roles.staff')
        );
        $staff = User::factory()->create(['role_id' => $staffRole->id]);
        $item = $this->inventoryItem();

        $response = $this->actingAs($staff)->post(route('inventory.adjustments.store', $item), [
            'movement_type' => 'stock_in',
            'quantity' => 1,
            'reason' => 'correction',
        ]);

        $response->assertRedirect(route('inventory.index'));
        $this->assertDatabaseHas('inventory_stock_movements', [
            'inventory_item_id' => $item->id,
            'movement_type' => 'stock_in',
            'quantity' => 1,
        ]);
    }

    public function test_stock_movements_reject_precision_that_cannot_be_stored(): void
    {
        $item = $this->inventoryItem(['current_quantity' => '0.67']);

        $this->actingAs(User::factory()->create())->postJson(route('inventory.adjustments.store', $item), [
            'movement_type' => 'stock_out', 'quantity' => '0.335', 'reason' => 'distribution',
        ])->assertUnprocessable()->assertJsonValidationErrors('quantity');

        $this->assertSame('0.6700', $item->fresh()->current_quantity);
        $this->assertDatabaseCount('inventory_stock_movements', 0);
    }

    public function test_fractional_stock_movements_keep_the_balance_and_history_consistent(): void
    {
        $item = $this->inventoryItem(['current_quantity' => '0.10']);
        $this->actingAs(User::factory()->create());

        foreach ([['stock_in', '0.20'], ['stock_out', '0.30']] as [$type, $quantity]) {
            $this->post(route('inventory.adjustments.store', $item), [
                'movement_type' => $type, 'quantity' => $quantity, 'reason' => 'correction',
            ])->assertSessionDoesntHaveErrors()->assertRedirect();
        }

        $this->assertSame('0.0000', $item->fresh()->current_quantity);
        $this->assertSame(['0.3000', '0.0000'], $item->stockMovements()->orderBy('id')->pluck('quantity_after')->all());
    }

    private function inventoryItem(array $overrides = []): InventoryItem
    {
        return InventoryItem::query()->create(array_merge([
            'name' => 'Inventory Item',
            'category' => 'food',
            'unit' => 'pack',
            'quantity' => 20,
            'current_quantity' => 20,
            'minimum_reserve_quantity' => 5,
            'storage_location' => 'Main Storage',
            'status' => config('inventory.defaults.status'),
            'received_at' => now(),
        ], $overrides));
    }
}
