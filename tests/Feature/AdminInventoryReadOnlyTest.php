<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminInventoryReadOnlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_inventory_records_and_history_but_has_no_write_controls(): void
    {
        $item = InventoryItem::query()->create([
            'name' => 'Read Only Rice', 'category' => 'food', 'unit' => 'sack',
            'quantity' => 8, 'current_quantity' => 8, 'minimum_reserve_quantity' => 1,
            'classification' => 'non_returnable', 'storage_location' => 'Main Storage',
            'status' => 'active',
        ]);
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->get(route('inventory.index'))
            ->assertOk()->assertSee('Read Only Rice')
            ->assertDontSee('Stock-Out')->assertDontSee('Add Inventory Item');
        $this->get(route('inventory.show', $item))->assertOk()->assertSee('Read Only Rice');
        $this->get(route('inventory.categories.index'))->assertOk();
        $this->get(route('inventory.movements'))->assertOk();
        $this->get(route('reports.index'))->assertOk();

        $this->get(route('inventory.create'))->assertForbidden();
        $this->get(route('inventory.stock-out'))->assertForbidden();
        $this->post(route('inventory.stock-out.store', $item), [
            'movement_type' => 'stock_out', 'quantity' => 1, 'reason' => 'distribution',
        ])->assertForbidden();
        $this->post(route('inventory.adjustments.store', $item), [
            'movement_type' => 'stock_in', 'quantity' => 1, 'reason' => 'correction',
        ])->assertForbidden();
        $this->assertSame(8.0, (float) $item->fresh()->current_quantity);
    }

    public function test_admin_cannot_add_donors_or_donations_but_can_view_the_portals(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->get(route('donors.index'))
            ->assertOk()->assertDontSee('Add Donor Profile');
        $this->get(route('donations.index'))->assertOk()->assertDontSee('Add Donation');
        $this->post(route('donors.store'), [])->assertForbidden();
        $this->get(route('donations.type-selection'))->assertForbidden();
        $this->post(route('donations.store'), [])->assertForbidden();
    }

    private function userWithRole(string $name): User
    {
        $role = Role::query()->where('name', $name)->firstOrFail();

        return User::factory()->create(['role_id' => $role->id]);
    }
}
