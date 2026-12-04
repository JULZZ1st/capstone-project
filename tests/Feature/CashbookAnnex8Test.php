<?php

namespace Tests\Feature;

use App\Models\BankLedgerEntry;
use App\Models\CashbookBankDeposit;
use App\Models\CashbookCertification;
use App\Models\CashbookAdjustingEntry;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\Role;
use App\Models\User;
use App\Services\Cashbook\CashbookService;
use Illuminate\Support\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CashbookAnnex8Test extends TestCase
{
    use RefreshDatabase;

    public function test_annex8_separates_local_and_bank_balances_and_excludes_internal_transfers_from_kpis(): void
    {
        $staff = $this->staff();
        $donor = Donor::query()->create(['full_name' => 'Annex 8 Donor', 'address' => 'Barangay', 'contact_number' => '09170000000']);
        $localDonation = Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 1000, 'payment_method' => 'cash', 'reference_number' => 'ANNEX-LOCAL-001', 'received_at' => '2026-12-02']);
        Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 500, 'payment_method' => 'bank_transfer', 'reference_number' => 'ANNEX-BANK-001', 'received_at' => '2026-12-03']);
        $this->actingAs($staff)->post(route('cashbook.bank-deposits.store'), ['deposit_date' => '2026-12-04', 'amount' => 400, 'reference_number' => 'ANNEX-DEP-001', 'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'source_contribution_id' => $localDonation->id, 'supporting_document' => UploadedFile::fake()->create('annex-deposit.pdf', 10, 'application/pdf'), 'remarks' => 'Validated deposit'])->assertRedirect();

        $report = app(CashbookService::class)->build(2026, 12);
        $this->assertSame(1500.0, (float) $report['total_cash_in']);
        $this->assertSame(600.0, (float) $report['ending_local_balance']);
        $this->assertSame(900.0, (float) $report['ending_bank_balance']);
        $this->assertSame(1500.0, (float) $report['ending_balance']);
        $this->assertSame(1500.0, (float) $report['total_cash_in']);
        $this->assertSame(400.0, (float) $report['local_deposits']);
    }

    public function test_staff_deposit_is_atomic_limited_and_available_to_reconciliation(): void
    {
        $staff = $this->staff();
        $donor = Donor::query()->create(['full_name' => 'Deposit Donor', 'address' => 'Barangay', 'contact_number' => '09170000001']);
        $cashDonation = Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 100, 'payment_method' => 'cash', 'reference_number' => 'DEP-CASH-001', 'received_at' => '2026-12-02']);
        $payload = ['deposit_date' => '2026-12-04', 'amount' => 100, 'reference_number' => 'DEP-SLIP-001', 'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'source_contribution_id' => $cashDonation->id, 'supporting_document' => UploadedFile::fake()->create('deposit.pdf', 10, 'application/pdf')];
        $this->actingAs($staff)->post(route('cashbook.bank-deposits.store'), $payload)->assertRedirect();
        $deposit = CashbookBankDeposit::query()->where('reference_number', 'DEP-SLIP-001')->firstOrFail();
        $this->assertDatabaseHas('bank_ledger_entries', ['cashbook_bank_deposit_id' => $deposit->id, 'reference_number' => 'DEP-SLIP-001', 'transaction_type' => 'deposit']);
        $this->actingAs($staff)->post(route('cashbook.bank-deposits.store'), [...$payload, 'amount' => 1, 'reference_number' => 'DEP-SLIP-002'])->assertSessionHasErrors('amount');
        $this->actingAs($staff)->post(route('cashbook.bank-deposits.store'), [...$payload, 'amount' => 1])->assertSessionHasErrors('reference_number');
        $this->actingAs($this->admin())->post(route('cashbook.bank-deposits.store'), [...$payload, 'reference_number' => 'DEP-ADMIN-001'])->assertForbidden();
    }

    public function test_deposit_source_supports_partial_allocation_without_duplicate_posting(): void
    {
        $staff = $this->staff();
        $donor = Donor::query()->create(['full_name' => 'Partial Deposit Donor', 'address' => 'Barangay', 'contact_number' => '09170000005']);
        $donation = Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 100, 'payment_method' => 'cash', 'reference_number' => 'PARTIAL-CASH-001', 'received_at' => '2026-12-04']);
        $base = ['deposit_date' => '2026-12-04', 'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'source_contribution_id' => $donation->id];

        $this->actingAs($staff)->post(route('cashbook.bank-deposits.store'), [...$base, 'amount' => 60, 'reference_number' => 'PARTIAL-DEP-001', 'supporting_document' => UploadedFile::fake()->create('partial-1.pdf', 10, 'application/pdf')])->assertRedirect();
        $this->actingAs($staff)->post(route('cashbook.bank-deposits.store'), [...$base, 'amount' => 40, 'reference_number' => 'PARTIAL-DEP-002', 'supporting_document' => UploadedFile::fake()->create('partial-2.pdf', 10, 'application/pdf')])->assertRedirect();
        $this->actingAs($staff)->post(route('cashbook.bank-deposits.store'), [...$base, 'amount' => 1, 'reference_number' => 'PARTIAL-DEP-003', 'supporting_document' => UploadedFile::fake()->create('partial-3.pdf', 10, 'application/pdf')])->assertSessionHasErrors('amount');

        $this->assertSame(2, CashbookBankDeposit::query()->where('source_contribution_id', $donation->id)->count());
        $this->assertSame(100.0, (float) CashbookBankDeposit::query()->where('source_contribution_id', $donation->id)->sum('amount'));
    }

    public function test_adjustment_types_and_monthly_admin_verification_are_authorized_and_audited(): void
    {
        $staff = $this->staff(); $admin = $this->admin();
        $adjustmentDate = now(config('cashbook.timezone', 'Asia/Manila'))->toDateString();
        $this->actingAs($staff)->post(route('cashbook.adjusting-entries.store'), ['transaction_date' => $adjustmentDate, 'reference_number' => 'ANNEX-TAX-001', 'description' => 'Bank withholding tax', 'adjustment_type' => 'bank_tax', 'direction' => 'inflow', 'amount' => '10.00', 'explanation' => 'LandBank debit memo'])->assertRedirect();
        $this->assertDatabaseHas('cashbook_adjusting_entries', ['reference_number' => 'ANNEX-TAX-001', 'adjustment_type' => 'bank_tax', 'direction' => 'outflow']);
        $this->actingAs($admin)->post(route('cashbook.adjusting-entries.store'), ['transaction_date' => '2026-12-10', 'reference_number' => 'ANNEX-ADMIN-001', 'description' => 'Not allowed', 'direction' => 'outflow', 'amount' => '1.00', 'explanation' => 'Not allowed'])->assertForbidden();
        $this->actingAs($staff)->post(route('cashbook.certification.submit'), ['year' => 2026, 'month' => 11, 'certification_date' => '2026-11-30', 'remarks' => 'Prepared for review'])->assertRedirect();
        $certification = CashbookCertification::query()->where(['year' => 2026, 'month' => 11])->firstOrFail();
        $this->assertSame('pending_verification', $certification->status);
        $this->actingAs($admin)->post(route('cashbook.certification.verify', $certification), ['remarks' => 'Verified by Admin'])->assertRedirect();
        $this->assertDatabaseHas('cashbook_certifications', ['id' => $certification->id, 'status' => 'verified', 'verified_by' => $admin->id]);
        $this->actingAs($staff)->post(route('cashbook.certification.submit'), ['year' => 2026, 'month' => 11])->assertStatus(422);
        $today = now(config('cashbook.timezone', 'Asia/Manila'));
        $this->actingAs($staff)->post(route('cashbook.certification.submit'), ['year' => $today->year, 'month' => $today->month, 'certification_date' => $today->toDateString()])->assertRedirect()->assertSessionHasErrors('year');
        $this->actingAs($staff)->post(route('cashbook.certification.submit'), ['year' => $today->copy()->subMonth()->year, 'month' => $today->copy()->subMonth()->month, 'certification_date' => $today->copy()->subMonth()->endOfMonth()->subDay()->toDateString()])->assertRedirect()->assertSessionHasErrors('certification_date');
    }

    public function test_adjustment_dates_are_limited_to_the_selected_manila_period_and_open_periods(): void
    {
        $staff = $this->staff();
        $today = Carbon::today(config('cashbook.timezone', 'Asia/Manila'));

        $this->actingAs($staff)->post(route('cashbook.adjusting-entries.store'), [
            'year' => $today->year, 'month' => $today->month, 'transaction_date' => $today->copy()->addDay()->toDateString(),
            'reference_number' => 'DATE-FUTURE-001', 'description' => 'Future adjustment', 'adjustment_type' => 'bank_interest',
            'direction' => 'inflow', 'amount' => '10.00', 'explanation' => 'Future date must be rejected',
        ])->assertRedirect()->assertSessionHasErrors('transaction_date');

        $previous = $today->copy()->subMonthNoOverflow();
        $this->actingAs($staff)->post(route('cashbook.adjusting-entries.store'), [
            'year' => $previous->year, 'month' => $previous->month, 'transaction_date' => $today->toDateString(),
            'reference_number' => 'DATE-WRONG-MONTH-001', 'description' => 'Wrong period adjustment', 'adjustment_type' => 'bank_charge',
            'direction' => 'outflow', 'amount' => '10.00', 'explanation' => 'Selected period must be enforced',
        ])->assertRedirect()->assertSessionHasErrors('transaction_date');

        $this->assertDatabaseMissing('cashbook_adjusting_entries', ['reference_number' => 'DATE-FUTURE-001']);
        $this->assertDatabaseMissing('cashbook_adjusting_entries', ['reference_number' => 'DATE-WRONG-MONTH-001']);

        CashbookCertification::query()->create(['year' => $today->year, 'month' => $today->month, 'status' => 'verified']);
        $this->actingAs($staff)->post(route('cashbook.adjusting-entries.store'), [
            'year' => $today->year, 'month' => $today->month, 'transaction_date' => $today->toDateString(),
            'reference_number' => 'DATE-LOCKED-001', 'description' => 'Locked period adjustment', 'adjustment_type' => 'bank_interest',
            'direction' => 'inflow', 'amount' => '10.00', 'explanation' => 'Verified periods remain locked',
        ])->assertRedirect()->assertSessionHasErrors('transaction_date');
    }

    public function test_annex8_exports_include_grouped_sections_and_certification(): void
    {
        $staff = $this->staff();
        $csv = $this->actingAs($staff)->get(route('cashbook.export.csv', ['year' => 2026, 'month' => 12]));
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=utf-8');
        $this->assertStringContainsString('Local Treasury Collections', $csv->streamedContent());
        $this->assertStringContainsString('Cash Advance', $csv->streamedContent());
        $this->assertStringContainsString('Certification', $csv->streamedContent());
        $this->actingAs($staff)->get(route('cashbook.export.pdf', ['year' => 2026, 'month' => 12]))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_beginning_balances_carry_forward_and_internal_deposit_is_neutral(): void
    {
        $staff = $this->staff();
        $donor = Donor::query()->create(['full_name' => 'Carry Forward Donor', 'address' => 'Barangay', 'contact_number' => '09170000002']);
        $carryDonation = Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 1000, 'payment_method' => 'cash', 'reference_number' => 'CARRY-LOCAL-001', 'received_at' => '2026-11-15']);
        $this->actingAs($staff)->post(route('cashbook.bank-deposits.store'), ['deposit_date' => '2026-11-20', 'amount' => 600, 'reference_number' => 'CARRY-DEP-001', 'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'source_contribution_id' => $carryDonation->id, 'supporting_document' => UploadedFile::fake()->create('carry-deposit.pdf', 10, 'application/pdf')])->assertRedirect();

        $december = app(CashbookService::class)->build(2026, 12);
        $this->assertSame(400.0, (float) $december['beginning_local_balance']);
        $this->assertSame(600.0, (float) $december['beginning_bank_balance']);
        $this->assertSame(1000.0, (float) $december['beginning_balance']);
        $this->assertSame(0.0, (float) $december['total_cash_in']);
    }

    public function test_selected_bank_account_excludes_other_bank_activity(): void
    {
        config(['bank_reconciliation.bank_accounts' => ['LandBank Account A', 'LandBank Account B']]);
        $staff = $this->staff();
        $donor = Donor::query()->create(['full_name' => 'Bank Account Donor', 'address' => 'Barangay', 'contact_number' => '09170000003']);
        Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 100, 'payment_method' => 'bank_transfer', 'reconciliation_bank_account' => 'LandBank Account A', 'reference_number' => 'ACCOUNT-A-001', 'received_at' => '2026-12-10']);
        Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 300, 'payment_method' => 'bank_transfer', 'reconciliation_bank_account' => 'LandBank Account B', 'reference_number' => 'ACCOUNT-B-001', 'received_at' => '2026-12-10']);

        $accountA = app(CashbookService::class)->build(2026, 12, 'LandBank Account A');
        $accountB = app(CashbookService::class)->build(2026, 12, 'LandBank Account B');
        $this->assertSame(100.0, (float) $accountA['ending_bank_balance']);
        $this->assertSame(300.0, (float) $accountB['ending_bank_balance']);
        $this->assertSame(100.0, (float) $accountA['total_cash_in']);
        $this->assertSame(300.0, (float) $accountB['total_cash_in']);
    }

    public function test_known_development_adjustment_is_hidden_without_deleting_audit_record(): void
    {
        $staff = $this->staff();
        $entry = CashbookAdjustingEntry::query()->create([
            'workspace_id' => 1,
            'transaction_date' => '2026-12-04',
            'reference_number' => 'AUDIT-STAFF-20261204-INT',
            'description' => 'Development-only adjustment',
            'adjustment_type' => 'manual',
            'direction' => 'inflow',
            'amount' => 1,
            'explanation' => 'Retained audit fixture',
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'created_by' => $staff->id,
        ]);

        $report = app(CashbookService::class)->build(2026, 12);
        $this->assertFalse(collect($report['rows'])->contains('reference', $entry->reference_number));
        $this->assertDatabaseHas('cashbook_adjusting_entries', ['id' => $entry->id, 'reference_number' => $entry->reference_number]);

        config(['cashbook.hide_development_entries' => false]);
        $this->assertTrue(collect(app(CashbookService::class)->build(2026, 12)['rows'])->contains('reference', $entry->reference_number));
    }

    public function test_entry_pages_preserve_selected_period_and_success_redirects_to_cashbook(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff)->get(route('cashbook.adjusting-entries.create', ['year' => 2026, 'month' => 11]))
            ->assertOk()->assertSee('Back to Cashbook')->assertSee('name="year" value="2026"', false)->assertSee('name="month" value="11"', false);
        $this->actingAs($staff)->get(route('cashbook.bank-deposits.create', ['year' => 2026, 'month' => 11]))
            ->assertOk()->assertSee('Back to Cashbook')->assertSee('name="year" value="2026"', false)->assertSee('name="month" value="11"', false);

        $this->actingAs($staff)->post(route('cashbook.adjusting-entries.store'), [
            'year' => 2026, 'month' => 11, 'transaction_date' => '2026-11-30', 'reference_number' => 'PAGE-ADJUSTMENT-001',
            'description' => 'Page adjustment', 'adjustment_type' => 'bank_interest', 'direction' => 'inflow', 'amount' => '1.00', 'explanation' => 'Page flow test',
        ])->assertRedirect(route('cashbook.index', ['year' => 2026, 'month' => 11]));

        $donor = Donor::query()->create(['full_name' => 'Page Deposit Donor', 'address' => 'Barangay', 'contact_number' => '09170000004']);
        $pageDonation = Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 100, 'payment_method' => 'cash', 'reference_number' => 'PAGE-CASH-001', 'received_at' => '2026-12-04']);
        $this->actingAs($staff)->post(route('cashbook.bank-deposits.store'), [
            'year' => 2026, 'month' => 12, 'deposit_date' => '2026-12-04', 'amount' => '50.00', 'reference_number' => 'PAGE-DEPOSIT-001',
            'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'source_contribution_id' => $pageDonation->id, 'supporting_document' => UploadedFile::fake()->create('page-deposit.pdf', 10, 'application/pdf'), 'remarks' => 'Page flow test',
        ])->assertRedirect(route('cashbook.index', ['year' => 2026, 'month' => 12]));
    }

    private function staff(): User { $role = Role::query()->firstOrCreate(['name' => Role::STAFF], config('auth_defaults.roles.'.Role::STAFF)); return User::factory()->create(['role_id' => $role->id]); }
    private function admin(): User { $role = Role::query()->firstOrCreate(['name' => Role::ADMIN], config('auth_defaults.roles.'.Role::ADMIN)); return User::factory()->create(['role_id' => $role->id]); }
}
