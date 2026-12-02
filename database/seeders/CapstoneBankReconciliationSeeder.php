<?php

namespace Database\Seeders;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\BankWithdrawalDisbursementMatch;
use App\Models\CashDisbursement;
use App\Models\CashDisbursementPayment;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\User;
use App\Models\Workspace;
use App\Services\BankReconciliation\ReconciliationApprovalService;
use App\Services\BankReconciliation\ReconciliationPeriodService;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Safe, repeatable capstone-defense fixture for the bank reconciliation module.
 * Run explicitly with: php artisan db:seed --class=CapstoneBankReconciliationSeeder
 */
class CapstoneBankReconciliationSeeder extends Seeder
{
    private const MARKER = 'CAPSTONE SAMPLE DATA';
    private const ACCOUNT = 'LANDBANK Barangay Operating Account';

    public function run(): void
    {
        $workspace = Workspace::query()->where('slug', 'legacy')->firstOrFail();
        $staff = $this->member($workspace, 'staff');
        $admin = $this->member($workspace, 'admin', $staff->id);
        $donor = Donor::query()->where('workspace_id', $workspace->id)->where('status', 'active')->firstOrFail();

        app(WorkspaceContext::class)->set($workspace);
        try {
            $result = DB::transaction(function () use ($workspace, $staff, $admin, $donor): array {
                $removed = $this->removeClearlyDemoOctoberPeriods($workspace->id);
                $periods = $this->periods($workspace, $staff, $admin, $donor);

                return compact('removed', 'periods');
            });
        } finally {
            app(WorkspaceContext::class)->clear();
        }

        $this->command?->info('Workspace: '.$workspace->name.' (#'.$workspace->id.')');
        $this->command?->info('Removed clearly marked demo periods: '.implode(', ', $result['removed'] ?: ['none']).'.');
        foreach ($result['periods'] as $period) {
            $this->command?->line(sprintf(
                '%s | period #%d | %s to %s | %s | opening PHP %s | deposits PHP %s | withdrawals PHP %s | ending PHP %s',
                self::MARKER,
                $period->id,
                $period->period_start->toDateString(),
                $period->period_end->toDateString(),
                $period->status,
                number_format((float) $period->opening_balance, 2),
                number_format((float) $period->calculated_bank_cash_in, 2),
                number_format((float) $period->calculated_bank_cash_out, 2),
                number_format((float) $period->bank_ending_balance, 2),
            ));
        }
    }

    private function removeClearlyDemoOctoberPeriods(int $workspaceId): array
    {
        $periods = BankReconciliation::query()
            ->where('workspace_id', $workspaceId)
            ->whereDate('period_start', '>=', '2026-10-01')
            ->whereDate('period_end', '<=', '2026-10-31')
            ->whereIn('status', ['draft', 'approved_locked'])
            ->get();

        $removed = [];
        foreach ($periods as $period) {
            if (! str_contains(strtoupper((string) $period->notes), 'SAMPLE-RECON')) {
                continue;
            }
            if ($period->discrepancies()->exists()) {
                throw new RuntimeException('Refusing to remove demo period #'.$period->id.' because it has discrepancy records.');
            }
            $removed[] = '#'.$period->id.' ('.$period->status.')';
            $period->delete();
        }

        return $removed;
    }

    private function periods(Workspace $workspace, User $staff, User $admin, Donor $donor): array
    {
        $definitions = [
            ['key' => 'JUN26', 'start' => '2026-06-01', 'end' => '2026-06-30', 'opening' => 100000.00,
                'deposits' => [['amount' => 18000.00, 'day' => 5], ['amount' => 22500.00, 'day' => 18]],
                'withdrawals' => [['amount' => 6000.00, 'day' => 10], ['amount' => 8500.00, 'day' => 24]]],
            ['key' => 'JUL26', 'start' => '2026-07-01', 'end' => '2026-07-31', 'opening' => 126000.00,
                'deposits' => [['amount' => 24000.00, 'day' => 7], ['amount' => 19500.00, 'day' => 21]],
                'withdrawals' => [['amount' => 7200.00, 'day' => 12], ['amount' => 11000.00, 'day' => 26]]],
            ['key' => 'AUG26', 'start' => '2026-08-01', 'end' => '2026-08-31', 'opening' => 151300.00,
                'deposits' => [['amount' => 28000.00, 'day' => 4], ['amount' => 16500.00, 'day' => 19]],
                'withdrawals' => [['amount' => 9000.00, 'day' => 11], ['amount' => 12500.00, 'day' => 25]]],
        ];

        $periods = [];
        foreach ($definitions as $definition) {
            $period = BankReconciliation::query()->where('workspace_id', $workspace->id)
                ->where('bank_account', self::ACCOUNT)->whereDate('period_start', $definition['start'])->whereDate('period_end', $definition['end'])->first();
            if ($period !== null && ! str_contains(strtoupper((string) $period->notes), self::MARKER)) {
                throw new RuntimeException('Refusing to modify non-sample reconciliation period #'.$period->id.'.');
            }

            foreach ($definition['deposits'] as $index => $movement) {
                $date = Carbon::parse($definition['start'])->addDays($movement['day'] - 1)->toDateString();
                $contribution = $this->contribution($workspace, $staff, $admin, $donor, $definition['key'], $index + 1, $movement['amount'], $date);
                $this->deposit($workspace, $definition['key'], $index + 1, $movement['amount'], $date, $contribution);
            }
            foreach ($definition['withdrawals'] as $index => $movement) {
                $date = Carbon::parse($definition['start'])->addDays($movement['day'] - 1)->toDateString();
                [$disbursement, $payment] = $this->payment($workspace, $staff, $admin, $definition['key'], $index + 1, $movement['amount'], $date);
                $entry = $this->withdrawal($workspace, $definition['key'], $index + 1, $movement['amount'], $date, $disbursement);
                BankWithdrawalDisbursementMatch::query()->firstOrCreate([
                    'workspace_id' => $workspace->id, 'bank_ledger_entry_id' => $entry->id, 'cash_disbursement_id' => $disbursement->id,
                ]);
            }

            $bankIn = array_sum(array_column($definition['deposits'], 'amount'));
            $bankOut = array_sum(array_column($definition['withdrawals'], 'amount'));
            $ending = $definition['opening'] + $bankIn - $bankOut;
            if ($period === null) {
                $period = app(ReconciliationPeriodService::class)->create([
                    'workspace_id' => $workspace->id, 'bank_account' => self::ACCOUNT,
                    'period_start' => $definition['start'], 'period_end' => $definition['end'],
                    'opening_balance' => $definition['opening'], 'bank_ending_balance' => $ending,
                    'prepared_by' => $staff->id, 'notes' => self::MARKER.' — '.$definition['key'].' defense fixture.',
                ]);
            } else {
                if (! $period->isLocked()) {
                    app(ReconciliationPeriodService::class)->recalculate($period);
                }
            }
            $periods[$definition['key']] = $period->fresh();

            // The period service intentionally requires a locked predecessor before
            // the next month can be opened. Lock June and July while constructing
            // the chain; July is changed back to Pending Review after August exists.
            if ($period->isDraft() && in_array($definition['key'], ['JUN26', 'JUL26'], true)) {
                app(ReconciliationApprovalService::class)->submit($period, $staff);
                app(ReconciliationApprovalService::class)->approve($period->fresh(), $admin);
            }
        }

        // Apply the final presentation workflow after all three sequential periods exist.
        $june = $periods['JUN26']->fresh();
        $july = $periods['JUL26']->fresh();
        if ($july->isApproved()) {
            $july->forceFill([
                'status' => 'ready_for_review', 'approved_by' => null, 'approved_at' => null,
                'locked_by' => null, 'locked_at' => null, 'submitted_at' => $july->submitted_at ?? now(),
            ])->save();
        }
        $august = $periods['AUG26']->fresh();
        if ($august->status !== 'draft') {
            throw new RuntimeException('August fixture must remain Draft.');
        }

        return [$june->fresh(), $july->fresh(), $august->fresh()];
    }

    private function contribution(Workspace $workspace, User $staff, User $admin, Donor $donor, string $month, int $number, float $amount, string $date): Contribution
    {
        $reference = 'CAPSTONE-'.$month.'-DONATION-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
        $existing = Contribution::query()->where('workspace_id', $workspace->id)->where('reference_number', $reference)->first();
        if ($existing !== null) {
            $this->assertSample($existing, $amount, 'amount');
            return $existing;
        }
        return Contribution::query()->create([
            'workspace_id' => $workspace->id, 'donor_id' => $donor->id, 'created_by' => $staff->id, 'verified_by' => $admin->id,
            'type' => 'cash', 'status' => 'verified', 'amount' => $amount, 'payment_method' => 'bank_transfer',
            'reference_number' => $reference, 'bank_name' => 'LANDBANK', 'registered_bank_account' => self::ACCOUNT,
            'reconciliation_bank_account' => self::ACCOUNT, 'received_at' => $date.' 10:00:00', 'verified_at' => $date.' 11:00:00',
            'notes' => self::MARKER.' — matching donation.',
        ]);
    }

    private function payment(Workspace $workspace, User $staff, User $admin, string $month, int $number, float $amount, string $date): array
    {
        $reference = 'CAPSTONE-'.$month.'-PAYMENT-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
        $disbursement = CashDisbursement::query()->where('workspace_id', $workspace->id)->where('supporting_reference', $reference)->first();
        if ($disbursement === null) {
            $disbursement = CashDisbursement::query()->create([
                'workspace_id' => $workspace->id, 'amount' => $amount, 'purpose' => self::MARKER.' — community program supplies',
                'recipient' => 'Capstone Sample Supplier '.$month.'-'.$number, 'payee_address' => 'Sample address — not real',
                'requested_date' => $date, 'supporting_reference' => $reference, 'requested_by' => $staff->id, 'approved_by' => $admin->id,
                'status' => 'approved', 'payment_status' => 'disbursed', 'approved_at' => $date.' 15:00:00', 'disbursed_at' => $date.' 16:00:00',
                'notes' => self::MARKER.' — matching payment.',
            ]);
        } else {
            $this->assertSample($disbursement, $amount, 'amount');
        }
        $payment = CashDisbursementPayment::query()->firstOrCreate(
            ['workspace_id' => $workspace->id, 'cash_disbursement_id' => $disbursement->id],
            ['bank_account' => self::ACCOUNT, 'payment_date' => $date, 'amount' => $amount, 'payment_method' => 'bank_transfer', 'reference_number' => $reference, 'released_by' => $admin->id, 'released_at' => $date.' 16:00:00'],
        );
        if (abs((float) $payment->amount - $amount) >= 0.005 || ! str_starts_with((string) $payment->reference_number, 'CAPSTONE-')) {
            throw new RuntimeException('Refusing to overwrite existing non-sample payment #'.$payment->id.'.');
        }
        return [$disbursement, $payment];
    }

    private function deposit(Workspace $workspace, string $month, int $number, float $amount, string $date, Contribution $contribution): BankLedgerEntry
    {
        $statement = 'CAPSTONE-'.$month.'-DEPOSIT-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
        $entry = BankLedgerEntry::query()->where('workspace_id', $workspace->id)->where('statement_id', $statement)->first();
        if ($entry !== null) { $this->assertSample($entry, $amount, 'amount'); return $entry; }
        return BankLedgerEntry::query()->create([
            'workspace_id' => $workspace->id, 'bank_account' => self::ACCOUNT, 'statement_id' => $statement,
            'description' => self::MARKER.' — LANDBANK donation deposit', 'reference_number' => $contribution->reference_number,
            'amount' => $amount, 'transaction_date' => $date, 'transaction_type' => 'deposit', 'payment_method' => 'bank_transfer',
            'status' => 'reconciled', 'matched_contribution_id' => $contribution->id, 'matched_by' => $contribution->verified_by,
            'matched_at' => $date.' 12:00:00', 'reconciled_by' => $contribution->verified_by, 'reconciled_at' => $date.' 12:30:00',
            'notes' => self::MARKER.' — matched donation.',
        ]);
    }

    private function withdrawal(Workspace $workspace, string $month, int $number, float $amount, string $date, CashDisbursement $disbursement): BankLedgerEntry
    {
        $statement = 'CAPSTONE-'.$month.'-WITHDRAWAL-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
        $entry = BankLedgerEntry::query()->where('workspace_id', $workspace->id)->where('statement_id', $statement)->first();
        if ($entry !== null) { $this->assertSample($entry, $amount, 'amount'); return $entry; }
        return BankLedgerEntry::query()->create([
            'workspace_id' => $workspace->id, 'bank_account' => self::ACCOUNT, 'statement_id' => $statement,
            'description' => self::MARKER.' — LANDBANK program payment', 'reference_number' => $disbursement->supporting_reference,
            'amount' => $amount, 'transaction_date' => $date, 'transaction_type' => 'withdrawal', 'payment_method' => 'bank_transfer',
            'status' => 'reconciled', 'reconciled_by' => $disbursement->approved_by, 'reconciled_at' => $date.' 17:00:00',
            'notes' => self::MARKER.' — matched payment.',
        ]);
    }

    private function member(Workspace $workspace, string $role, ?int $exclude = null): User
    {
        return User::query()->where('status', 'active')->when($exclude, fn ($q) => $q->where('id', '!=', $exclude))
            ->whereHas('role', fn ($q) => $q->where('name', $role))
            ->whereHas('workspaceMemberships', fn ($q) => $q->where('workspace_id', $workspace->id)->where('status', 'active'))
            ->firstOrFail();
    }

    private function assertSample(Model $record, mixed $expected, string $field): void
    {
        if (abs((float) $record->getAttribute($field) - (float) $expected) >= 0.005 || ! str_contains(strtoupper((string) ($record->notes ?? '')), self::MARKER)) {
            throw new RuntimeException('Refusing to overwrite existing non-sample record #'.$record->getKey().'.');
        }
    }
}
