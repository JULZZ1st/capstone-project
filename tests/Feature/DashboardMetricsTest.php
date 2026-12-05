<?php

namespace Tests\Feature;

use App\Models\BankLedgerEntry;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\Role;
use App\Models\User;
use App\Support\Dashboard\DashboardMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_kpi_cards_link_to_their_record_pages(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/');

        $response->assertOk()
            ->assertSee('href="'.route('donations.index', ['type' => 'cash']).'"', false)
            ->assertSee('href="'.e(route('donations.index', ['type' => 'cash', 'status' => 'pending'])).'"', false)
            ->assertSee('href="'.route('disbursements.index').'"', false)
            ->assertSee('href="'.route('inventory.index').'"', false)
            ->assertSee('href="'.route('donors.index').'"', false);
    }

    public function test_dashboard_greets_admin_by_role_name(): void
    {
        $adminRole = Role::query()->firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Admin', 'description' => 'Administers the barangay system.'],
        );

        $admin = User::factory()->create([
            'first_name' => 'Barangay',
            'last_name' => 'Administrator',
            'role_id' => $adminRole->id,
        ]);

        $response = $this->actingAs($admin)->get('/');

        $response->assertOk()
            ->assertSee('Welcome back, Admin!');
    }

    public function test_dashboard_greets_staff_by_last_name(): void
    {
        $staffRole = Role::query()->firstOrCreate(
            ['name' => 'staff'],
            ['display_name' => 'Staff', 'description' => 'Manages barangay operations.'],
        );

        $staff = User::factory()->create([
            'first_name' => 'Barangay',
            'last_name' => 'Staff',
            'role_id' => $staffRole->id,
        ]);

        $response = $this->actingAs($staff)->get('/');

        $response->assertOk()
            ->assertSee('Welcome back, Staff!')
            ->assertDontSee('Welcome back, Barangay!');
    }

    public function test_total_cash_ledger_sums_only_verified_cash_contributions(): void
    {
        $donor = $this->donor();

        Contribution::query()->create([
            'donor_id' => $donor->id,
            'type' => 'cash',
            'status' => 'verified',
            'amount' => 1000,
            'payment_method' => 'cash',
            'received_at' => now(),
        ]);
        Contribution::query()->create([
            'donor_id' => $donor->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 500,
            'payment_method' => 'cash',
            'received_at' => now(),
        ]);
        Contribution::query()->create([
            'donor_id' => $donor->id,
            'type' => 'cash',
            'status' => 'verified',
            'amount' => 200,
            'payment_method' => 'cash',
            'received_at' => now(),
            'voided_at' => now(),
        ]);
        Contribution::query()->create([
            'donor_id' => $donor->id,
            'type' => 'in_kind',
            'status' => 'received',
            'received_at' => now(),
        ]);

        $response = $this->actingAs(User::factory()->create())->get('/');

        $response->assertOk();
        $response->assertSee('1,000.00');
        $response->assertDontSee('1,500.00');
        $response->assertDontSee('1,200.00');
    }

    public function test_pending_cash_verification_counts_only_pending_cash_contributions(): void
    {
        $donor = $this->donor();

        Contribution::query()->create([
            'donor_id' => $donor->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 250,
            'payment_method' => 'cash',
            'received_at' => now(),
        ]);
        Contribution::query()->create([
            'donor_id' => $donor->id,
            'type' => 'cash',
            'status' => 'verified',
            'amount' => 999,
            'payment_method' => 'cash',
            'received_at' => now(),
        ]);

        $response = $this->actingAs(User::factory()->create())->get('/');

        $response->assertOk();
        $response->assertSeeInOrder(['Pending Cash Verification', '1']);
    }

    public function test_dashboard_keeps_verified_cash_totals_without_campaigns(): void
    {
        $donor = $this->donor();

        Contribution::query()->create([
            'donor_id' => $donor->id,
            'type' => 'cash',
            'status' => 'verified',
            'amount' => 2000,
            'payment_method' => 'cash',
            'received_at' => now(),
        ]);

        $response = $this->actingAs(User::factory()->create())->get('/');

        $response->assertOk();
        $response->assertSee('2,000.00');
        $response->assertDontSee('Funding Distribution');
    }

    public function test_recent_donations_stream_shows_cash_and_in_kind_contributions(): void
    {
        $donor = $this->donor();

        Contribution::query()->create([
            'donor_id' => $donor->id,
            'type' => 'cash',
            'status' => 'verified',
            'amount' => 400,
            'payment_method' => 'cash',
            'received_at' => now(),
        ]);

        $inKind = Contribution::query()->create([
            'donor_id' => $donor->id,
            'type' => 'in_kind',
            'status' => 'received',
            'received_at' => now(),
        ]);
        $inKind->items()->create([
            'name' => 'Canned Goods',
            'category' => 'food',
            'quantity' => 10,
            'unit' => 'can',
            'condition' => 'new',
        ]);

        $response = $this->actingAs(User::factory()->create())->get('/');

        $response->assertOk();
        $response->assertSee($donor->full_name);
        $response->assertSee('1 item(s)');
    }

    public function test_staff_finance_action_items_reflect_bank_ledger_reconciliation_state(): void
    {
        $donor = $this->donor();
        $contribution = Contribution::query()->create([
            'donor_id' => $donor->id,
            'type' => 'cash',
            'status' => 'received',
            'amount' => 5000,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'REF-DASH-1',
            'received_at' => now(),
        ]);

        BankLedgerEntry::query()->create([
            'statement_id' => 'stmt-dash-1',
            'description' => 'Bank transfer receipt',
            'reference_number' => 'REF-DASH-1',
            'amount' => 5000,
            'transaction_date' => now()->toDateString(),
            'payment_method' => 'bank_transfer',
            'status' => 'reconciled',
            'matched_contribution_id' => $contribution->id,
            'matched_by' => User::factory()->create()->id,
            'matched_at' => now(),
        ]);

        BankLedgerEntry::query()->create([
            'statement_id' => 'stmt-dash-2',
            'description' => 'Unmatched ledger entry',
            'reference_number' => 'REF-DASH-2',
            'amount' => 750,
            'transaction_date' => now()->toDateString(),
            'payment_method' => 'gcash',
            'status' => 'unmatched',
        ]);

        // Staff finance action items are no longer rendered on the dashboard (intentional UI
        // redesign), but the underlying calculation still drives other workflows, so verify it directly.
        $actionItems = app(DashboardMetrics::class)->build()['staff_finance_action_items'];

        $this->assertSame(1, $actionItems['unreconciled_ledger_count']);
        $this->assertNotNull($actionItems['latest_reconciliation']);
        $this->assertEquals(5000, $actionItems['latest_reconciliation']->amount);
    }

    public function test_staff_finance_action_items_show_outgoing_reconciliation_work(): void
    {
        BankLedgerEntry::query()->create([
            'statement_id' => 'stmt-dash-withdrawal-1',
            'description' => 'Withdrawal awaiting review',
            'reference_number' => 'WD-DASH-1',
            'amount' => 10000,
            'transaction_date' => now()->toDateString(),
            'transaction_type' => 'withdrawal',
            'status' => 'unreconciled',
        ]);

        BankLedgerEntry::query()->create([
            'statement_id' => 'stmt-dash-withdrawal-2',
            'description' => 'Withdrawal with discrepancy',
            'reference_number' => 'WD-DASH-2',
            'amount' => 8000,
            'transaction_date' => now()->toDateString(),
            'transaction_type' => 'withdrawal',
            'status' => 'unreconciled',
            'discrepancy_amount' => 500,
            'discrepancy_reason' => 'Pending liquidation.',
        ]);

        // Staff finance action items are no longer rendered on the dashboard (intentional UI
        // redesign), but the underlying calculation still drives other workflows, so verify it directly.
        $actionItems = app(DashboardMetrics::class)->build()['staff_finance_action_items'];

        $this->assertSame(2, $actionItems['bank_withdrawals_awaiting_reconciliation']);
        $this->assertSame(1, $actionItems['discrepancies_requiring_review']);
        $this->assertEquals(500, $actionItems['unresolved_difference_amount']);
    }

    public function test_dashboard_uses_active_contribution_ledger_without_legacy_table_queries(): void
    {
        $donor = $this->donor();
        Contribution::query()->create([
            'donor_id' => $donor->id,
            'type' => 'cash',
            'status' => 'verified',
            'amount' => 1234.56,
            'payment_method' => 'cash',
            'received_at' => now(),
        ]);

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $response = $this->actingAs(User::factory()->create())->get('/');

        $response->assertOk();
        $response->assertSee('1,234.56');
        $legacyQueries = array_filter(
            $queries,
            fn (string $query): bool => str_contains($query, 'donations') || str_contains($query, 'cash_transactions'),
        );

        $this->assertSame([], array_values($legacyQueries));
    }

    public function test_dashboard_page_skips_widgets_that_are_not_rendered(): void
    {
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $response = $this->actingAs(User::factory()->create())->get('/');

        $response->assertOk();
        $this->assertSame([], array_values(array_filter(
            $queries,
            fn (string $query): bool => str_contains($query, 'bank_ledger_entries')
                || str_contains($query, 'group by "status"'),
        )));
    }

    private function donor(): Donor
    {
        return Donor::query()->create([
            'donor_type' => 'individual',
            'full_name' => 'Dashboard Test Donor',
            'address' => 'Brgy. San Isidro',
            'contact_number' => '09171234567',
            'email' => 'dashboard-donor-'.random_int(1, 1000000).'@example.com',
            'status' => config('donors.defaults.status'),
        ]);
    }
}
