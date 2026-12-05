<?php

namespace Tests\Feature;

use App\Models\BankReconciliation;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_log_in_and_use_the_cashbook(): void
    {
        $staff = $this->staff();

        $this->post(route('login.store'), ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->actingAs($staff)->get(route('cashbook.index'))->assertOk()->assertSee('Cashbook');
        $this->actingAs($staff)->get(route('bank-reconciliation.index'))->assertOk();
        $this->actingAs($staff)->get(route('reports.index'))->assertOk()->assertSee('Financial Ledgers');
    }

    public function test_staff_sees_operations_but_not_system_administration(): void
    {
        $staff = $this->staff();
        $sidebar = $this->actingAs($staff)->get(route('dashboard'));

        $sidebar->assertOk()->assertSee('Cashbook')->assertSee('Donations Portal')->assertSee('Fund Requests')->assertSee('In-Kind Inventory')->assertSee('Bank Reconciliation')->assertSee('Report Generator')->assertDontSee('System Administration');
        $this->actingAs($staff)->get(route('system-security.index'))->assertForbidden();
    }

    public function test_staff_can_record_adjustments_and_cannot_approve_reconciliation(): void
    {
        $staff = $this->staff();
        $period = BankReconciliation::query()->create([
            'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'date' => '2026-06-30',
            'period_start' => '2026-06-01', 'period_end' => '2026-06-30', 'opening_balance' => 0,
            'status' => 'draft', 'prepared_by' => $staff->id,
        ]);

        $adjustmentDate = now(config('cashbook.timezone', 'Asia/Manila'))->toDateString();
        $this->actingAs($staff)->post(route('cashbook.adjusting-entries.store'), [
            'transaction_date' => $adjustmentDate, 'reference_number' => 'STAFF-ADJ-001',
            'description' => 'Bank charge', 'explanation' => 'LandBank statement charge',
            'direction' => 'outflow', 'amount' => '15.00',
        ])->assertRedirect();

        $this->assertDatabaseHas('cashbook_adjusting_entries', ['reference_number' => 'STAFF-ADJ-001']);
        $this->actingAs($staff)->post(route('bank-reconciliation.periods.approve', $period))->assertForbidden();
    }

    public function test_staff_cashbook_reads_verified_donation_data_without_editing_source_records(): void
    {
        $staff = $this->staff();
        $donor = Donor::query()->create(['full_name' => 'Staff Cash Donor', 'address' => 'Barangay', 'contact_number' => '09170000000']);
        Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'verified_by' => $staff->id,
            'type' => 'cash', 'status' => 'verified', 'amount' => 2500, 'payment_method' => 'cash',
            'reference_number' => 'STAFF-DON-001', 'received_at' => now(),
        ]);

        $this->actingAs($staff)->get(route('cashbook.index', ['year' => now()->year, 'month' => now()->month]))
            ->assertOk()->assertSee('STAFF-DON-001')->assertSee('2,500.00');
        $this->actingAs($staff)->patch(route('donations.update', 1), ['notes' => 'not allowed'])->assertForbidden();
    }

    private function staff(): User
    {
        $role = Role::query()->firstOrCreate(['name' => Role::STAFF], config('auth_defaults.roles.'.Role::STAFF));
        return User::factory()->create(['role_id' => $role->id]);
    }
}
