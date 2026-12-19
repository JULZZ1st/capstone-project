<?php

namespace Tests\Feature;

use App\Models\BankReconciliation;
use App\Models\CashbookCertification;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\ReconciliationDiscrepancy;
use App\Models\Role;
use App\Models\User;
use App\Support\ActionIndicators\ActionIndicatorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ActionIndicatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_badges_are_role_scoped_and_do_not_count_the_admins_own_pending_donation(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();
        $donor = Donor::query()->create([
            'full_name' => 'Indicator Donor',
            'address' => 'Barangay',
            'contact_number' => '09170000000',
        ]);

        Contribution::query()->create([
            'donor_id' => $donor->id,
            'created_by' => $admin->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 100,
            'payment_method' => 'cash',
            'reference_number' => 'IND-ADMIN-OWN',
            'received_at' => now(),
        ]);
        Contribution::query()->create([
            'donor_id' => $donor->id,
            'created_by' => $staff->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 100,
            'payment_method' => 'cash',
            'reference_number' => 'IND-STAFF-PENDING',
            'received_at' => now(),
        ]);
        CashbookCertification::query()->create(['year' => 2026, 'month' => 11, 'status' => 'pending_verification']);
        CashbookCertification::query()->create(['year' => 2026, 'month' => 10, 'status' => 'returned_for_correction']);

        $this->actingAs($admin)
            ->get(route('action-indicators'))
            ->assertOk()
            ->assertJsonPath('indicators.donations', 1)
            ->assertJsonPath('indicators.cashbook', 1);

        $this->actingAs($staff)
            ->get(route('action-indicators'))
            ->assertOk()
            ->assertJsonPath('indicators.donations', 0)
            ->assertJsonPath('indicators.cashbook', 1);
    }

    public function test_admin_bank_badge_counts_submitted_periods_and_each_pending_discrepancy_then_refreshes_after_resolution(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'opening_balance' => 10000,
            'prepared_by' => $staff->id,
        ]);
        $period->update(['status' => 'ready_for_review']);

        $first = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'type' => 'bank_charge',
            'classification' => 'accounting_adjustment',
            'amount' => 100,
            'explanation' => 'First pending discrepancy.',
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'pending',
        ]);
        $second = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'type' => 'other',
            'custom_type' => 'Unmatched bank row',
            'classification' => 'timing_difference',
            'amount' => 200,
            'explanation' => 'Second pending discrepancy.',
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->get(route('action-indicators'))
            ->assertOk()
            ->assertJsonPath('indicators.bank_reconciliation', 3);

        $first->update(['resolution_status' => 'resolved']);

        $this->actingAs($admin)
            ->get(route('action-indicators'))
            ->assertOk()
            ->assertJsonPath('indicators.bank_reconciliation', 2);

        $second->update(['admin_review_status' => 'accepted']);

        $this->actingAs($admin)
            ->get(route('action-indicators'))
            ->assertOk()
            ->assertJsonPath('indicators.bank_reconciliation', 1);
    }

    public function test_cashbook_month_indicators_and_review_modals_use_the_implemented_states(): void
    {
        $staff = $this->staff();
        $admin = $this->admin();
        CashbookCertification::query()->create(['year' => 2026, 'month' => 11, 'status' => 'pending_verification']);
        CashbookCertification::query()->create(['year' => 2026, 'month' => 10, 'status' => 'returned_for_correction']);
        CashbookCertification::query()->create(['year' => 2026, 'month' => 9, 'status' => 'verified']);

        $adminPage = $this->actingAs($admin)->get(route('cashbook.index', ['year' => 2026, 'month' => 11]));
        $adminPage->assertOk()
            ->assertSee('cashbook-verify-dialog')
            ->assertSee('Verification Remarks')
            ->assertSee('Correction Reason')
            ->assertSee('Pending verification')
            ->assertSee('Verified')
            ->assertDontSee('placeholder="Verification remarks"', false)
            ->assertDontSee($this->escapedUrl(route('cashbook.adjusting-entries.create', ['year' => 2026, 'month' => 11])), false)
            ->assertDontSee($this->escapedUrl(route('cashbook.bank-deposits.create', ['year' => 2026, 'month' => 11])), false);

        $adjustmentUrl = $this->escapedUrl(route('cashbook.adjusting-entries.create', ['year' => 2026, 'month' => 11]));
        $depositUrl = $this->escapedUrl(route('cashbook.bank-deposits.create', ['year' => 2026, 'month' => 11]));
        $this->actingAs($staff)
            ->get(route('cashbook.index', ['year' => 2026, 'month' => 11]))
            ->assertOk()
            ->assertSee($adjustmentUrl, false)
            ->assertSee($depositUrl, false);

        $this->actingAs($staff)
            ->get(route('cashbook.index', ['year' => 2026, 'month' => 10]))
            ->assertOk()
            ->assertSee($this->escapedUrl(route('cashbook.adjusting-entries.create', ['year' => 2026, 'month' => 10])), false)
            ->assertSee($this->escapedUrl(route('cashbook.bank-deposits.create', ['year' => 2026, 'month' => 10])), false);

        $this->actingAs($staff)
            ->get(route('cashbook.index', ['year' => 2026, 'month' => 9]))
            ->assertOk()
            ->assertDontSee($this->escapedUrl(route('cashbook.adjusting-entries.create', ['year' => 2026, 'month' => 9])), false)
            ->assertDontSee($this->escapedUrl(route('cashbook.bank-deposits.create', ['year' => 2026, 'month' => 9])), false);

        $this->actingAs($staff)
            ->get(route('cashbook.index', ['year' => 2026, 'month' => 8]))
            ->assertOk()
            ->assertSee($this->escapedUrl(route('cashbook.adjusting-entries.create', ['year' => 2026, 'month' => 8])), false)
            ->assertSee($this->escapedUrl(route('cashbook.bank-deposits.create', ['year' => 2026, 'month' => 8])), false);

        $this->actingAs($admin)
            ->post(route('cashbook.certification.return', CashbookCertification::query()->where('month', 11)->firstOrFail()), [])
            ->assertSessionHasErrors('remarks');

        $this->actingAs($staff)
            ->get(route('cashbook.index', ['year' => 2026, 'month' => 10]))
            ->assertOk()
            ->assertSee('Needs correction')
            ->assertDontSee('cashbook-verify-dialog');
    }

    public function test_donation_indicators_move_a_returned_record_from_admin_to_its_staff_creator(): void
    {
        $staff = $this->staff();
        $admin = $this->admin();
        $donor = Donor::query()->create([
            'full_name' => 'Returned Indicator Donor',
            'address' => 'Barangay',
            'contact_number' => '09170000002',
        ]);
        Contribution::query()->create([
            'donor_id' => $donor->id,
            'created_by' => $staff->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 100,
            'payment_method' => 'cash',
            'document_request_reason' => 'Upload the missing certificate.',
            'received_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('action-indicators'))
            ->assertOk()
            ->assertJsonPath('indicators.donations', 0);

        $this->actingAs($staff)
            ->get(route('action-indicators'))
            ->assertOk()
            ->assertJsonPath('indicators.donations', 1);
    }

    public function test_verified_period_rejects_direct_entry_requests_for_staff(): void
    {
        $staff = $this->staff();
        $donor = Donor::query()->create([
            'full_name' => 'Locked Period Donor',
            'address' => 'Barangay',
            'contact_number' => '09170000001',
        ]);
        $donation = Contribution::query()->create([
            'donor_id' => $donor->id,
            'created_by' => $staff->id,
            'type' => 'cash',
            'status' => 'verified',
            'amount' => 100,
            'payment_method' => 'cash',
            'reference_number' => 'IND-LOCKED-SOURCE',
            'received_at' => '2026-12-02',
        ]);
        CashbookCertification::query()->create(['year' => 2026, 'month' => 12, 'status' => 'verified']);

        $this->actingAs($staff)
            ->post(route('cashbook.adjusting-entries.store'), [
                'year' => 2026,
                'month' => 12,
                'transaction_date' => '2026-12-10',
                'reference_number' => 'IND-LOCKED-ADJUSTMENT',
                'description' => 'Should remain blocked',
                'adjustment_type' => 'bank_charge',
                'direction' => 'outflow',
                'amount' => '10.00',
                'explanation' => 'Verified period must remain read-only',
            ])
            ->assertSessionHasErrors('transaction_date');

        $this->actingAs($staff)
            ->post(route('cashbook.bank-deposits.store'), [
                'year' => 2026,
                'month' => 12,
                'deposit_date' => '2026-12-10',
                'amount' => '10.00',
                'reference_number' => 'IND-LOCKED-DEPOSIT',
                'bank_account' => config('bank_reconciliation.bank_accounts.0'),
                'source_contribution_id' => $donation->id,
                'supporting_document' => UploadedFile::fake()->create('locked-period.pdf', 10, 'application/pdf'),
            ])
            ->assertSessionHasErrors('deposit_date');

        $this->assertDatabaseMissing('cashbook_adjusting_entries', ['reference_number' => 'IND-LOCKED-ADJUSTMENT']);
        $this->assertDatabaseMissing('cashbook_bank_deposits', ['reference_number' => 'IND-LOCKED-DEPOSIT']);
    }

    public function test_zero_action_counts_render_hidden_badges(): void
    {
        $response = $this->actingAs($this->staff())->get(route('dashboard'));

        $response->assertOk()->assertSee('data-action-indicator="cashbook"', false);
        $this->assertMatchesRegularExpression(
            '/data-action-indicator="cashbook"[^>]*class="[^"]*hidden/',
            $response->getContent(),
        );
    }

    private function admin(): User
    {
        $role = Role::query()->firstOrCreate(['name' => Role::ADMIN], config('auth_defaults.roles.'.Role::ADMIN));

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function escapedUrl(string $url): string
    {
        return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    }

    private function staff(): User
    {
        $role = Role::query()->firstOrCreate(['name' => Role::STAFF], config('auth_defaults.roles.'.Role::STAFF));

        return User::factory()->create(['role_id' => $role->id]);
    }
}
