<?php

namespace Tests\Feature;

use App\Models\CashDisbursement;
use App\Models\CashDisbursementPayment;
use App\Models\CashbookCertification;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\Role;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use App\Services\Cashbook\CashbookService;
use App\Services\Disbursements\RecordDisbursementPayment;
use App\Services\Disbursements\VoidDisbursement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FundRequestCashbookBalanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_cash_payment_uses_local_treasury_and_not_bank_deductions(): void
    {
        $staff = $this->staff();
        $this->cashDonation($staff, 1000, '2026-12-01');
        $fund = $this->approvedFund($staff, 600);

        $this->actingAs($staff)->post(route('disbursements.payment.store', $fund), [
            'payment_date' => '2026-12-02', 'amount' => 600, 'payment_method' => 'cash',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $report = app(CashbookService::class)->build(2026, 12);
        $row = collect($report['rows'])->where('source', 'Released disbursement')->firstWhere('source_id', $fund->id);

        $this->assertSame(400.0, (float) $report['ending_local_balance']);
        $this->assertSame(0.0, (float) $report['ending_bank_balance']);
        $this->assertSame(600.0, (float) $row['local_outflow']);
        $this->assertSame(0.0, (float) $row['bank_outflow']);
        $this->assertStringContainsString('Local cash outflow', $row['particulars']);
    }

    public function test_cash_payment_over_available_local_treasury_funds_is_rejected(): void
    {
        $staff = $this->staff();
        $this->cashDonation($staff, 1000, '2026-12-01');
        $fund = $this->approvedFund($staff, 1001);

        $this->actingAs($staff)->postJson(route('disbursements.payment.store', $fund), [
            'payment_date' => '2026-12-02', 'amount' => 1001, 'payment_method' => 'cash',
        ])->assertUnprocessable()->assertJsonValidationErrors('amount')
            ->assertJsonPath('errors.amount.0', fn (string $message): bool => str_contains($message, 'Cash in Local Treasury'));

        $this->assertDatabaseCount('cash_disbursement_payments', 0);
    }

    public function test_bank_transfer_uses_selected_bank_balance_and_rejects_overspending(): void
    {
        $staff = $this->staff();
        $account = config('bank_reconciliation.bank_accounts.0');
        $this->cashDonation($staff, 1500, '2026-12-01', 'bank_transfer', $account);
        $fund = $this->approvedFund($staff, 1000);

        $this->actingAs($staff)->post(route('disbursements.payment.store', $fund), [
            'payment_date' => '2026-12-02', 'amount' => 1000, 'payment_method' => 'bank_transfer',
            'bank_account' => $account, 'reference_number' => 'BANK-PAY-001',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $report = app(CashbookService::class)->build(2026, 12, $account);
        $row = collect($report['rows'])->where('source', 'Released disbursement')->firstWhere('source_id', $fund->id);
        $this->assertSame(500.0, (float) $report['ending_bank_balance']);
        $this->assertSame(0.0, (float) $report['ending_local_balance']);
        $this->assertSame(0.0, (float) $row['local_outflow']);
        $this->assertSame(1000.0, (float) $row['bank_outflow']);

        $second = $this->approvedFund($staff, 501);
        $this->actingAs($staff)->postJson(route('disbursements.payment.store', $second), [
            'payment_date' => '2026-12-03', 'amount' => 501, 'payment_method' => 'bank_transfer',
            'bank_account' => $account, 'reference_number' => 'BANK-PAY-002',
        ])->assertUnprocessable()->assertJsonValidationErrors('amount')
            ->assertJsonPath('errors.amount.0', fn (string $message): bool => str_contains($message, 'Cash in Bank'));
    }

    public function test_check_and_pdc_payments_remain_single_bank_deductions(): void
    {
        $staff = $this->staff();
        $account = config('bank_reconciliation.bank_accounts.0');
        $this->cashDonation($staff, 2500, '2026-12-01', 'bank_transfer', $account);
        $check = $this->approvedFund($staff, 1000);
        $pdc = $this->approvedFund($staff, 1000);

        $check->payment()->create([
            'workspace_id' => $check->workspace_id, 'bank_account' => $account, 'payment_date' => '2026-12-02',
            'amount' => 1000, 'payment_method' => 'check', 'instrument_type' => 'regular_cheque',
            'reference_number' => 'CHK-001', 'released_by' => $staff->id, 'released_at' => now(),
        ]);
        $pdc->payment()->create([
            'workspace_id' => $pdc->workspace_id, 'bank_account' => $account, 'payment_date' => '2026-12-03',
            'amount' => 1000, 'payment_method' => 'check', 'instrument_type' => 'pdc', 'maturity_date' => '2026-12-10',
            'reference_number' => 'PDC-001', 'released_by' => $staff->id, 'released_at' => now(),
        ]);

        $report = app(CashbookService::class)->build(2026, 12, $account);
        $outflows = collect($report['rows'])->whereIn('source_id', [$check->id, $pdc->id]);
        $this->assertSame(0.0, (float) $outflows->sum('local_outflow'));
        $this->assertSame(2000.0, (float) $outflows->sum('bank_outflow'));
        $this->assertSame(500.0, (float) $report['ending_bank_balance']);
    }

    public function test_payment_cannot_post_into_a_verified_cashbook_period(): void
    {
        $staff = $this->staff();
        $this->cashDonation($staff, 2000, '2026-12-01');
        CashbookCertification::query()->create(['year' => 2026, 'month' => 12, 'status' => 'verified']);
        $fund = $this->approvedFund($staff, 1000);

        $this->actingAs($staff)->postJson(route('disbursements.payment.store', $fund), [
            'payment_date' => '2026-12-02', 'amount' => 1000, 'payment_method' => 'cash',
        ])->assertUnprocessable()->assertJsonValidationErrors('payment_date');

        $this->assertDatabaseCount('cash_disbursement_payments', 0);
    }

    public function test_duplicate_payment_submission_creates_only_one_payment(): void
    {
        $staff = $this->staff();
        $this->cashDonation($staff, 2500, '2026-12-01');
        $fund = $this->approvedFund($staff, 1000);
        $payload = ['payment_date' => '2026-12-02', 'amount' => 1000, 'payment_method' => 'cash'];

        $this->actingAs($staff)->post(route('disbursements.payment.store', $fund), $payload)->assertRedirect();
        $this->actingAs($staff)->postJson(route('disbursements.payment.store', $fund), $payload)
            ->assertForbidden();

        $this->assertDatabaseCount('cash_disbursement_payments', 1);
    }

    public function test_paid_cash_payment_cannot_be_voided_or_reclassified_and_balance_stays_unchanged(): void
    {
        $staff = $this->staff();
        $this->cashDonation($staff, 2000, '2026-12-01');
        $fund = $this->approvedFund($staff, 1000);

        app(RecordDisbursementPayment::class)->handle($fund, [
            'payment_date' => '2026-12-02', 'amount' => 1000, 'payment_method' => 'cash',
        ], $staff);

        $before = app(CashbookService::class)->build(2026, 12);

        try {
            app(VoidDisbursement::class)->handle($fund, 'Attempted historical correction', $this->admin());
            $this->fail('A paid cash disbursement was voided through the existing correction path.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Paid or bank-matched', $exception->errors()['disbursement'][0]);
        }

        $after = app(CashbookService::class)->build(2026, 12);

        $this->assertSame(1000.0, (float) $before['ending_local_balance']);
        $this->assertSame((float) $before['ending_local_balance'], (float) $after['ending_local_balance']);
        $this->assertFalse($fund->fresh()->isVoided());
        $this->assertDatabaseHas('cash_disbursement_payments', ['cash_disbursement_id' => $fund->id, 'payment_method' => 'cash', 'amount' => 1000]);
        $this->assertDatabaseMissing('security_activity_events', ['action' => 'disbursement_voided', 'metadata->disbursement_id' => $fund->id]);
    }

    private function staff(): User
    {
        $role = Role::query()->firstOrCreate(['name' => Role::STAFF], config('auth_defaults.roles.'.Role::STAFF));
        return User::factory()->create(['role_id' => $role->id]);
    }

    private function admin(): User
    {
        $role = Role::query()->firstOrCreate(['name' => Role::ADMIN], config('auth_defaults.roles.'.Role::ADMIN));

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function approvedFund(User $staff, float $amount): CashDisbursement
    {
        return CashDisbursement::query()->create([
            'amount' => $amount, 'purpose' => 'Cashbook regression fund request', 'recipient' => 'Test recipient',
            'requested_by' => $staff->id, 'approved_by' => $staff->id, 'approved_at' => '2026-12-01 09:00:00', 'status' => 'approved',
        ]);
    }

    private function cashDonation(User $staff, float $amount, string $date, string $method = 'cash', ?string $account = null): Contribution
    {
        $donor = Donor::query()->create(['full_name' => 'Cashbook test donor', 'address' => 'Barangay', 'contact_number' => '09170000000', 'status' => 'active']);

        return Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => $amount,
            'payment_method' => $method, 'reconciliation_bank_account' => $account, 'received_at' => $date,
        ]);
    }
}
