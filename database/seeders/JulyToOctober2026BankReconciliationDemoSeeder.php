<?php

namespace Database\Seeders;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\Contribution;
use App\Models\CashDisbursement;
use App\Models\Donor;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Services\BankReconciliation\MatchWithdrawalDisbursements;
use App\Services\BankReconciliation\ReconcileLedgerEntry;
use App\Services\BankReconciliation\ReconciliationApprovalService;
use App\Services\BankReconciliation\ReconciliationPeriodService;
use App\Services\Disbursements\ApproveDisbursement;
use App\Services\Disbursements\GenerateDvNumber;
use App\Services\Disbursements\RecordDisbursementPayment;
use App\Services\Disbursements\RequestDisbursement;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Completes the clearly marked capstone fixtures for July–October 2026.
 * It never imports a statement or creates November; November carry-forward is
 * verified by the period service's existing validation path.
 */
class JulyToOctober2026BankReconciliationDemoSeeder extends Seeder
{
    private const ACCOUNT = 'LANDBANK Barangay Operating Account';
    private const MARKER = 'DEMO-RECON-JUL-OCT-2026';

    public function run(): void
    {
        $workspace = Workspace::query()->where('slug', 'legacy')->firstOrFail();
        $staff = $this->member($workspace, 'staff');
        $admin = $this->member($workspace, 'admin', $staff->id);
        $donor = Donor::query()->where('workspace_id', $workspace->id)->where('status', 'active')->firstOrFail();

        app(WorkspaceContext::class)->set($workspace);
        try {
            $periods = DB::transaction(function () use ($workspace, $staff, $admin, $donor): array {
                $this->assertAndApproveExistingJulyAugust($workspace, $staff, $admin);
                $this->completeExistingOctoberDemo($workspace, $staff, $admin, $donor);
                $september = $this->ensureSeptember($workspace, $staff, $admin, $donor);
                $october = $this->ensureOctober($workspace, $staff, $admin, $september);
                return [$workspace->id, $september->fresh(), $october->fresh()];
            });
        } finally {
            app(WorkspaceContext::class)->clear();
        }

        $this->command?->info('Workspace #'.$periods[0].' | July–October demo reconciliation prepared.');
        foreach (BankReconciliation::query()->where('workspace_id', $periods[0])->whereBetween('period_start', ['2026-07-01', '2026-10-01'])->orderBy('period_start')->get() as $period) {
            $this->command?->line(sprintf(
                '#%d | %s to %s | %s | opening PHP %s | inflows PHP %s | outflows PHP %s | closing PHP %s | difference PHP %s',
                $period->id, $period->period_start->toDateString(), $period->period_end->toDateString(), $period->status,
                number_format((float) $period->opening_balance, 2), number_format((float) $period->calculated_bank_cash_in, 2),
                number_format((float) $period->calculated_bank_cash_out, 2), number_format((float) $period->bank_ending_balance, 2),
                number_format((float) $period->reconciliation_difference, 2),
            ));
        }
    }

    private function assertAndApproveExistingJulyAugust(Workspace $workspace, User $staff, User $admin): void
    {
        foreach ([['2026-07-01', '2026-07-31'], ['2026-08-01', '2026-08-31']] as [$start, $end]) {
            $period = BankReconciliation::query()->where('workspace_id', $workspace->id)->where('bank_account', self::ACCOUNT)
                ->whereDate('period_start', $start)->whereDate('period_end', $end)->first();
            if ($period === null || ! str_contains(strtoupper((string) $period->notes), 'CAPSTONE SAMPLE DATA')) {
                throw new RuntimeException("Refusing to create or modify a missing/conflicting demo period {$start}.");
            }
            if ($period->status === 'ready_for_review') {
                app(ReconciliationApprovalService::class)->approve($period, $admin);
            } elseif ($period->status === 'draft') {
                app(ReconciliationApprovalService::class)->submit($period, $staff);
                app(ReconciliationApprovalService::class)->approve($period->fresh(), $admin);
            } elseif (! $period->isApproved()) {
                throw new RuntimeException('Unexpected July/August period status: '.$period->status);
            }
        }
    }

    private function completeExistingOctoberDemo(Workspace $workspace, User $staff, User $admin, Donor $donor): void
    {
        $sampleEntries = BankLedgerEntry::query()->where('workspace_id', $workspace->id)->whereBetween('transaction_date', ['2026-10-01', '2026-10-31'])
            ->where('statement_id', 'like', 'SAMPLE-BANK-%')->get();
        if ($sampleEntries->count() !== 10 || $sampleEntries->contains(fn (BankLedgerEntry $e) => ! str_contains(strtoupper((string) $e->notes), 'SAMPLE'))) {
            throw new RuntimeException('October contains missing or conflicting SAMPLE-BANK records; refusing to modify it.');
        }

        foreach (['001' => ['18000.00', '2026-10-21'], '002' => ['9500.00', '2026-10-22'], '003' => ['12400.00', '2026-10-23'], '004' => ['7200.00', '2026-10-24']] as $key => [$amount, $date]) {
            $request = CashDisbursement::query()->where('workspace_id', $workspace->id)->where('supporting_reference', 'SAMPLE-FUND-'.$key)->firstOrFail();
            if (! str_contains(strtoupper((string) $request->notes), 'SAMPLE') || $request->status !== 'approved') {
                throw new RuntimeException('Conflicting SAMPLE-FUND-'.$key.' record; refusing to modify it.');
            }
            if ($request->payment === null) {
                app(RecordDisbursementPayment::class)->handle($request, [
                    'payment_date' => $date, 'amount' => $amount, 'payment_method' => 'bank_transfer',
                    'bank_account' => self::ACCOUNT, 'reference_number' => 'SAMPLE-BANK-REF-00'.(4 + (int) $key),
                ], $staff);
            } elseif (abs((float) $request->payment->amount - (float) $amount) >= 0.005) {
                throw new RuntimeException('Conflicting payment amount on SAMPLE-FUND-'.$key.'.');
            }
        }

        $deposit = BankLedgerEntry::query()->where('workspace_id', $workspace->id)->where('statement_id', 'SAMPLE-BANK-009')->firstOrFail();
        if ($deposit->status === 'unmatched') {
            $contribution = Contribution::query()->where('workspace_id', $workspace->id)->where('reference_number', 'DEMO-RECON-OCT-DEPOSIT-4200')->first();
            if ($contribution === null) {
                $contribution = Contribution::query()->create([
                    'workspace_id' => $workspace->id, 'donor_id' => $donor->id, 'created_by' => $staff->id, 'verified_by' => $admin->id,
                    'type' => 'cash', 'status' => 'verified', 'amount' => 4200.00, 'payment_method' => 'bank_transfer',
                    'reference_number' => 'DEMO-RECON-OCT-DEPOSIT-4200', 'bank_name' => 'LANDBANK', 'registered_bank_account' => self::ACCOUNT,
                    'reconciliation_bank_account' => self::ACCOUNT, 'received_at' => '2026-10-25 10:00:00', 'verified_at' => '2026-10-25 11:00:00',
                    'notes' => self::MARKER.' — completed existing sample deposit.',
                ]);
            }
            app(ReconcileLedgerEntry::class)->handle($deposit, $contribution, $staff);
        }

        $withdrawal = BankLedgerEntry::query()->where('workspace_id', $workspace->id)->where('statement_id', 'SAMPLE-BANK-010')->firstOrFail();
        if ($withdrawal->status === 'unreconciled') {
            $request = $this->ensureApprovedRequest($workspace, $staff, $admin, 'ATM-2500', 2500.00, '2026-10-24', '2026-10-26', 'SAMPLE-BANK-REF-010');
            app(MatchWithdrawalDisbursements::class)->handle($withdrawal, [$request->id], $staff, null, true);
        }
    }

    private function ensureSeptember(Workspace $workspace, User $staff, User $admin, Donor $donor): BankReconciliation
    {
        $period = BankReconciliation::query()->where('workspace_id', $workspace->id)->where('bank_account', self::ACCOUNT)->whereDate('period_start', '2026-09-01')->whereDate('period_end', '2026-09-30')->first();
        if ($period !== null) {
            if (! str_contains(strtoupper((string) $period->notes), self::MARKER) && ! $period->isApproved()) throw new RuntimeException('Conflicting September period.');
            return $period->isApproved() ? $period : $this->approvePeriod($period, $staff, $admin);
        }
        $this->createSeptemberTransactions($workspace, $staff, $admin, $donor);
        $period = app(ReconciliationPeriodService::class)->create([
            'workspace_id' => $workspace->id, 'bank_account' => self::ACCOUNT, 'period_start' => '2026-09-01', 'period_end' => '2026-09-30',
            'opening_balance' => 174300.00, 'bank_ending_balance' => 198800.00, 'prepared_by' => $staff->id, 'notes' => self::MARKER.' — September fixture.',
        ]);
        return $this->approvePeriod($period, $staff, $admin);
    }

    private function createSeptemberTransactions(Workspace $workspace, User $staff, User $admin, Donor $donor): void
    {
        foreach ([['001', 32000.00, '2026-09-05'], ['002', 14500.00, '2026-09-18']] as [$key, $amount, $date]) {
            $ref = 'DEMO-RECON-SEP-DONATION-'.$key;
            $contribution = Contribution::query()->where('workspace_id', $workspace->id)->where('reference_number', $ref)->first();
            if ($contribution === null) $contribution = Contribution::query()->create([
                'workspace_id' => $workspace->id, 'donor_id' => $donor->id, 'created_by' => $staff->id, 'verified_by' => $admin->id, 'type' => 'cash', 'status' => 'verified', 'amount' => $amount,
                'payment_method' => 'bank_transfer', 'reference_number' => $ref, 'bank_name' => 'LANDBANK', 'registered_bank_account' => self::ACCOUNT, 'reconciliation_bank_account' => self::ACCOUNT,
                'received_at' => $date.' 10:00:00', 'verified_at' => $date.' 11:00:00', 'notes' => self::MARKER.' — September deposit.',
            ]);
            $entry = BankLedgerEntry::query()->firstOrCreate(['workspace_id' => $workspace->id, 'statement_id' => 'DEMO-RECON-SEP-DEPOSIT-'.$key], [
                'bank_account' => self::ACCOUNT, 'description' => self::MARKER.' — LANDBANK September deposit', 'reference_number' => $ref, 'amount' => $amount, 'transaction_date' => $date, 'transaction_type' => 'deposit', 'payment_method' => 'bank_transfer', 'status' => 'unmatched', 'notes' => self::MARKER,
            ]);
            if ($entry->status === 'unmatched') app(ReconcileLedgerEntry::class)->handle($entry, $contribution, $staff);
        }
        foreach ([['001', 8500.00, '2026-09-10'], ['002', 13500.00, '2026-09-24']] as [$key, $amount, $date]) {
            $request = $this->ensureApprovedRequest($workspace, $staff, $admin, 'SEP-'.$key, $amount, $date, $date, 'DEMO-RECON-SEP-PAYMENT-'.$key);
            $entry = BankLedgerEntry::query()->firstOrCreate(['workspace_id' => $workspace->id, 'statement_id' => 'DEMO-RECON-SEP-WITHDRAWAL-'.$key], [
                'bank_account' => self::ACCOUNT, 'description' => self::MARKER.' — LANDBANK September payment', 'reference_number' => 'DEMO-RECON-SEP-PAYMENT-'.$key, 'amount' => $amount, 'transaction_date' => $date, 'transaction_type' => 'withdrawal', 'payment_method' => 'bank_transfer', 'status' => 'unreconciled', 'notes' => self::MARKER,
            ]);
            if ($entry->status === 'unreconciled') app(MatchWithdrawalDisbursements::class)->handle($entry, [$request->id], $staff, null, true);
        }
    }

    private function ensureOctober(Workspace $workspace, User $staff, User $admin, BankReconciliation $september): BankReconciliation
    {
        $period = BankReconciliation::query()->where('workspace_id', $workspace->id)->where('bank_account', self::ACCOUNT)->whereDate('period_start', '2026-10-01')->whereDate('period_end', '2026-10-31')->first();
        if ($period !== null) {
            if (! str_contains(strtoupper((string) $period->notes), self::MARKER)) throw new RuntimeException('Conflicting October period.');
            return $period->isApproved() ? $period : $this->approvePeriod($period, $staff, $admin);
        }
        $period = app(ReconciliationPeriodService::class)->create([
            'workspace_id' => $workspace->id, 'bank_account' => self::ACCOUNT, 'period_start' => '2026-10-01', 'period_end' => '2026-10-31',
            'opening_balance' => (float) $september->bank_ending_balance, 'bank_ending_balance' => (float) $september->bank_ending_balance + 2400.00,
            'prepared_by' => $staff->id, 'notes' => self::MARKER.' — October fixture using completed SAMPLE-BANK records.',
        ]);
        return $this->approvePeriod($period, $staff, $admin);
    }

    private function approvePeriod(BankReconciliation $period, User $staff, User $admin): BankReconciliation
    {
        if ($period->status === 'draft') app(ReconciliationApprovalService::class)->submit($period, $staff);
        $period = $period->fresh();
        if ($period->status === 'ready_for_review') app(ReconciliationApprovalService::class)->approve($period->fresh(), $admin);
        return $period->fresh();
    }

    private function ensureApprovedRequest(Workspace $workspace, User $staff, User $admin, string $key, float $amount, string $requestedDate, string $paymentDate, string $reference): CashDisbursement
    {
        $marker = self::MARKER.'-REQUEST-'.$key;
        $request = CashDisbursement::query()->where('workspace_id', $workspace->id)->where('notes', $marker)->first();
        if ($request === null) {
            $request = app(RequestDisbursement::class)->handle(['amount' => $amount, 'purpose' => self::MARKER.' payment '.$key, 'emergency_category' => 'Other Emergency', 'recipient' => self::MARKER.' Supplier '.$key, 'requested_date' => $requestedDate, 'payee_address' => 'DEMO sample address', 'fund_source' => config('disbursements.fund_sources.0', 'General Fund'), 'obr_number' => 'DEMO-OBR-'.$key, 'notes' => $marker], $staff);
            $request->forceFill(['dv_number' => app(GenerateDvNumber::class)->handle($workspace->id, $request->requested_date)])->save();
            $this->signedVoucher($request, $staff);
            $this->reviewVoucher($request, $admin);
            $request = app(ApproveDisbursement::class)->handle($request->fresh(), $admin);
        }
        if ($request->payment === null) app(RecordDisbursementPayment::class)->handle($request, ['payment_date' => $paymentDate, 'amount' => $amount, 'payment_method' => 'bank_transfer', 'bank_account' => self::ACCOUNT, 'reference_number' => $reference], $staff);
        return $request->fresh();
    }

    private function signedVoucher(CashDisbursement $request, User $staff): void
    {
        $path = 'disbursements/'.$request->id.'/signed-vouchers/demo-recon-signed-dv.pdf';
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 0/Kids[]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
        Storage::disk('local')->put($path, $pdf);
        $request->vouchers()->create(['document_type' => 'signed_voucher', 'review_status' => 'pending_review', 'disk' => 'local', 'path' => $path, 'original_name' => 'demo-recon-signed-dv.pdf', 'mime_type' => 'application/pdf', 'size' => strlen($pdf), 'uploaded_by' => $staff->id]);
        $request->forceFill(['signed_voucher_status' => 'pending_review', 'treasurer_certified_by' => $staff->id, 'treasurer_certified_at' => now(), 'treasurer_certification_notes' => 'DEMO fixture certification.'])->save();
    }

    private function reviewVoucher(CashDisbursement $request, User $admin): void
    {
        Gate::forUser($admin)->authorize('review', $request);
        $voucher = $request->latestVoucher;
        $voucher->forceFill(['review_status' => 'reviewed', 'reviewed_by' => $admin->id, 'reviewed_at' => now()])->save();
        $request->forceFill(['signed_voucher_status' => 'reviewed'])->save();
    }

    private function member(Workspace $workspace, string $role, ?int $exclude = null): User
    {
        return User::query()->where('status', 'active')->when($exclude, fn ($q) => $q->where('id', '!=', $exclude))->whereHas('role', fn ($q) => $q->where('name', $role))->whereHas('workspaceMemberships', fn ($q) => $q->where('workspace_id', $workspace->id)->where('status', 'active'))->firstOrFail();
    }
}
