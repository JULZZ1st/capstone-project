<?php

namespace Database\Seeders;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\CashDisbursement;
use App\Models\CashDisbursementPayment;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\User;
use App\Services\BankReconciliation\ReconciliationApprovalService;
use App\Services\BankReconciliation\ReconciliationPeriodService;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class JuneToAugust2026BankReconciliationDefenseSeeder extends Seeder
{
    private const MARKER = 'DEFENSE-BR-2026';

    public function run(): void
    {
        $staff = User::query()->where('email', trim((string) env('BANK_RECONCILIATION_DEMO_USER_EMAIL', 'staff@barangay.test')))->firstOrFail();
        if (! $staff->hasRole('staff') || $staff->status !== 'active') {
            throw new RuntimeException('The defense fixture target must be an active Staff account.');
        }

        $workspace = $staff->workspaceMemberships()->where('status', 'active')->with('workspace')->sole()->workspace;
        $admin = User::query()
            ->where('status', 'active')
            ->where('id', '!=', $staff->id)
            ->whereHas('role', fn ($query) => $query->where('name', 'admin'))
            ->whereHas('workspaceMemberships', fn ($query) => $query->where('workspace_id', $workspace->id)->where('status', 'active'))
            ->firstOrFail();
        $donor = Donor::query()->where('workspace_id', $workspace->id)->where('status', 'active')->orderBy('id')->firstOrFail();
        $account = config('bank_reconciliation.bank_accounts.0', 'LANDBANK Barangay Operating Account');

        app(WorkspaceContext::class)->set($workspace);
        try {
            $result = DB::transaction(function () use ($workspace, $staff, $admin, $donor, $account): array {
                $removed = $this->removeSafeOctoberDemoPeriods($workspace, $account);
                $periods = [];
                $created = [];
                $changed = [];

                foreach (array_reverse($this->definitions()) as $definition) {
                    $periods[$definition['key']] = $this->ensurePeriod($workspace, $staff, $account, $definition, $created);
                }

                foreach ($this->definitions() as $definition) {
                    $this->ensureTransactions($workspace, $staff, $admin, $donor, $account, $definition, $created, $changed);
                    $current = $periods[$definition['key']]->fresh();
                    $recalculated = $current->isLocked()
                        ? $current
                        : app(ReconciliationPeriodService::class)->recalculate($current);
                    if (abs((float) $recalculated->closing_balance - (float) $definition['ending']) >= 0.005) {
                        $recalculated->forceFill(['closing_balance' => $definition['ending']])->save();
                        $changed[] = "bank_reconciliations #{$recalculated->id} closing_balance -> {$definition['ending']}";
                    }
                    $periods[$definition['key']] = $recalculated->fresh();
                }

                $this->assertContinuity($periods);
                $this->ensureWorkflowStatuses($periods, $staff, $admin, $changed);

                return compact('removed', 'created', 'changed', 'periods');
            });
        } finally {
            app(WorkspaceContext::class)->clear();
        }

        $this->command?->info('Workspace: '.$workspace->name.' (#'.$workspace->id.')');
        $this->command?->info('Bank account: '.$account);
        $this->command?->info('Safe October demo periods removed: '.count($result['removed']));
        $this->command?->info('Created records: '.count($result['created']));
        $this->command?->info('Changed records: '.count($result['changed']));
        foreach ($result['removed'] as $item) $this->command?->line('REMOVED | '.$item);
        foreach ($result['created'] as $item) $this->command?->line('CREATED | '.$item);
        foreach ($result['changed'] as $item) $this->command?->line('CHANGED | '.$item);
        foreach ($result['periods'] as $period) {
            $this->command?->line(sprintf(
                'PERIOD | #%d | %s to %s | %s | opening PHP %s | deposits PHP %s | withdrawals PHP %s | ending PHP %s | difference PHP %s',
                $period->id,
                $period->period_start->toDateString(),
                $period->period_end->toDateString(),
                $period->status,
                number_format((float) $period->opening_balance, 2),
                number_format((float) $period->cash_in, 2),
                number_format((float) $period->cash_out, 2),
                number_format((float) $period->bank_ending_balance, 2),
                number_format((float) $period->reconciliation_difference, 2),
            ));
        }
    }

    private function definitions(): array
    {
        return [
            [
                'key' => 'jun', 'start' => '2026-06-01', 'end' => '2026-06-30', 'opening' => 250000.00,
                'ending' => 307000.00,
                'deposits' => [['amount' => 45000, 'date' => '2026-06-05'], ['amount' => 32500, 'date' => '2026-06-15'], ['amount' => 60000, 'date' => '2026-06-24']],
                'withdrawals' => [['amount' => 18000, 'date' => '2026-06-08', 'recipient' => 'Maria Teresa Flores', 'purpose' => 'Procurement of relief goods for barangay distribution'], ['amount' => 27500, 'date' => '2026-06-18', 'recipient' => 'Antonio Dela Peña', 'purpose' => 'Purchase of hygiene kits for community health outreach'], ['amount' => 35000, 'date' => '2026-06-27', 'recipient' => 'Carla Mae Mendoza', 'purpose' => 'Emergency shelter materials for affected families']],
                'status' => 'approved_locked',
            ],
            [
                'key' => 'jul', 'start' => '2026-07-01', 'end' => '2026-07-31', 'opening' => 307000.00,
                'ending' => 372000.00,
                'deposits' => [['amount' => 52000, 'date' => '2026-07-04'], ['amount' => 41500, 'date' => '2026-07-13'], ['amount' => 68500, 'date' => '2026-07-25']],
                'withdrawals' => [['amount' => 22000, 'date' => '2026-07-07', 'recipient' => 'Ramon Villareal', 'purpose' => 'Nutrition program food packs for barangay children'], ['amount' => 31000, 'date' => '2026-07-17', 'recipient' => 'Josephine Aquino', 'purpose' => 'Purchase of school supplies for the community learning hub'], ['amount' => 44000, 'date' => '2026-07-29', 'recipient' => 'Mark Anthony Garcia', 'purpose' => 'Repair materials for the barangay evacuation center']],
                'status' => 'ready_for_review',
            ],
            [
                'key' => 'aug', 'start' => '2026-08-01', 'end' => '2026-08-31', 'opening' => 372000.00,
                'ending' => 425000.00,
                'deposits' => [['amount' => 37500, 'date' => '2026-08-06'], ['amount' => 55000, 'date' => '2026-08-14'], ['amount' => 72500, 'date' => '2026-08-26']],
                'withdrawals' => [['amount' => 24500, 'date' => '2026-08-09', 'recipient' => 'Elena Bautista', 'purpose' => 'Medicines and first-aid supplies for the barangay health mission'], ['amount' => 38000, 'date' => '2026-08-19', 'recipient' => 'Daniel Soriano', 'purpose' => 'Community clean-up and sanitation supplies'], ['amount' => 49500, 'date' => '2026-08-28', 'recipient' => 'Patricia Anne Cruz', 'purpose' => 'Purchase of barangay office equipment']],
                'status' => 'draft',
            ],
        ];
    }

    private function ensurePeriod($workspace, User $staff, string $account, array $definition, array &$created): BankReconciliation
    {
        $marker = self::MARKER.'-PERIOD-'.strtoupper($definition['key']);
        $period = BankReconciliation::query()->withoutGlobalScopes()->where('notes', $marker)->first();
        if ($period !== null) {
            $this->assertDemo($period, $workspace->id, 'workspace_id', $marker);
            $this->assertDemo($period, $account, 'bank_account', $marker);
            $this->assertDemo($period, $definition['start'], 'period_start', $marker);
            $this->assertDemo($period, $definition['end'], 'period_end', $marker);
            return $period;
        }

        $period = app(ReconciliationPeriodService::class)->create([
            'workspace_id' => $workspace->id, 'bank_account' => $account,
            'period_start' => $definition['start'], 'period_end' => $definition['end'],
            'opening_balance' => $definition['opening'], 'bank_ending_balance' => $definition['ending'],
            'prepared_by' => $staff->id, 'notes' => $marker,
        ]);
        $created[] = "bank_reconciliations #{$period->id} ({$definition['key']})";
        return $period;
    }

    private function ensureTransactions($workspace, User $staff, User $admin, Donor $donor, string $account, array $definition, array &$created, array &$changed): void
    {
        foreach ($definition['deposits'] as $index => $item) {
            $suffix = sprintf('%s-IN-%02d', strtoupper($definition['key']), $index + 1);
            $reference = self::MARKER.'-'.$suffix;
            $contribution = Contribution::query()->withoutGlobalScopes()->where('reference_number', $reference)->first();
            if ($contribution === null) {
                $contribution = Contribution::query()->create([
                    'workspace_id' => $workspace->id, 'donor_id' => $donor->id, 'created_by' => $staff->id, 'verified_by' => $admin->id,
                    'type' => 'cash', 'status' => 'verified', 'amount' => $item['amount'], 'payment_method' => 'bank_transfer',
                    'reference_number' => $reference, 'bank_name' => 'LANDBANK', 'registered_bank_account' => $account,
                    'reconciliation_bank_account' => $account, 'received_at' => $item['date'].' 10:00:00', 'bank_deposit_date' => $item['date'],
                    'verified_at' => $item['date'].' 11:00:00', 'notes' => self::MARKER.' sample donation',
                ]);
                $created[] = "contributions #{$contribution->id} ({$reference})";
            } else {
                $this->assertDemo($contribution, self::MARKER.' sample donation', 'notes', self::MARKER);
            }
            $entry = $this->ensureEntry($workspace, $admin, $account, $suffix, $item, 'deposit', $contribution, null, $created, $changed);
            if ((int) $entry->matched_contribution_id !== (int) $contribution->id) throw new RuntimeException('Deposit match is inconsistent for '.$reference.'.');
        }

        foreach ($definition['withdrawals'] as $index => $item) {
            $suffix = sprintf('%s-OUT-%02d', strtoupper($definition['key']), $index + 1);
            $reference = self::MARKER.'-'.$suffix;
            $disbursement = CashDisbursement::query()->withoutGlobalScopes()->where('supporting_reference', $reference)->first();
            if ($disbursement === null) {
                $disbursement = CashDisbursement::query()->create([
                    'workspace_id' => $workspace->id, 'amount' => $item['amount'], 'purpose' => $item['purpose'],
                    'recipient' => $item['recipient'], 'payee_address' => 'Barangay Demo Address',
                    'requested_date' => $item['date'], 'supporting_reference' => $reference, 'requested_by' => $staff->id,
                    'approved_by' => $admin->id, 'status' => 'approved', 'payment_status' => 'disbursed',
                    'approved_at' => $item['date'].' 14:00:00', 'disbursed_at' => $item['date'].' 15:00:00', 'notes' => self::MARKER.' sample payment',
                ]);
                $created[] = "cash_disbursements #{$disbursement->id} ({$reference})";
            } else {
                $this->assertDemo($disbursement, self::MARKER.' sample payment', 'notes', self::MARKER);
                if ($disbursement->recipient !== $item['recipient'] || $disbursement->purpose !== $item['purpose']) {
                    $disbursement->forceFill(['recipient' => $item['recipient'], 'purpose' => $item['purpose']])->save();
                    $changed[] = "cash_disbursements #{$disbursement->id} recipient/purpose updated";
                }
            }
            $payment = $disbursement->payment()->first();
            if ($payment === null) {
                $payment = CashDisbursementPayment::query()->create([
                    'workspace_id' => $workspace->id, 'bank_account' => $account, 'cash_disbursement_id' => $disbursement->id,
                    'payment_date' => $item['date'], 'amount' => $item['amount'], 'payment_method' => 'bank_transfer',
                    'reference_number' => $reference, 'released_by' => $staff->id, 'released_at' => $item['date'].' 15:00:00',
                ]);
                $created[] = "cash_disbursement_payments #{$payment->id} ({$reference})";
            } elseif (abs((float) $payment->amount - (float) $item['amount']) >= 0.005 || $payment->bank_account !== $account || $payment->reference_number !== $reference) {
                throw new RuntimeException('Existing demo payment conflicts with '.$reference.'.');
            }
            $this->ensureEntry($workspace, $admin, $account, $suffix, $item, 'withdrawal', null, $disbursement, $created, $changed);
        }
    }

    private function ensureEntry($workspace, User $admin, string $account, string $suffix, array $item, string $type, ?Contribution $contribution, ?CashDisbursement $disbursement, array &$created, array &$changed): BankLedgerEntry
    {
        $statement = self::MARKER.'-'.$suffix;
        $entry = BankLedgerEntry::query()->withoutGlobalScopes()->where('statement_id', $statement)->first();
        $attributes = ['workspace_id' => $workspace->id, 'bank_account' => $account, 'statement_id' => $statement,
            'description' => self::MARKER.' sample '.$type, 'reference_number' => $statement, 'amount' => $item['amount'],
            'transaction_date' => $item['date'], 'transaction_type' => $type, 'payment_method' => 'bank_transfer', 'status' => 'reconciled',
            'matched_contribution_id' => $contribution?->id, 'matched_by' => $admin->id, 'matched_at' => $item['date'].' 16:00:00',
            'reconciled_by' => $admin->id, 'reconciled_at' => $item['date'].' 16:00:00', 'notes' => self::MARKER.' sample bank movement'];
        if ($entry === null) {
            $entry = BankLedgerEntry::query()->create($attributes);
            $created[] = "bank_ledger_entries #{$entry->id} ({$statement})";
        } else {
            foreach (['workspace_id', 'bank_account', 'amount', 'transaction_date', 'transaction_type', 'status'] as $field) $this->assertDemo($entry, $attributes[$field], $field, self::MARKER);
        }
        if ($disbursement !== null) {
            $match = $entry->matchedDisbursements()->whereKey($disbursement->id)->first();
            if ($match === null) {
                $entry->matchedDisbursements()->syncWithoutDetaching([$disbursement->id => ['workspace_id' => $workspace->id]]);
                $changed[] = "bank_withdrawal_disbursement_matches ({$statement} -> {$disbursement->supporting_reference})";
            }
        }
        return $entry->fresh();
    }

    private function ensureWorkflowStatuses(array $periods, User $staff, User $admin, array &$changed): void
    {
        $approval = app(ReconciliationApprovalService::class);
        $june = $periods['jun']->fresh();
        if ($june->status === 'draft') { $approval->submit($june, $staff); $approval->approve($june->fresh(), $admin); $changed[] = "bank_reconciliations #{$june->id} draft -> approved_locked"; }
        elseif ($june->status !== 'approved_locked') throw new RuntimeException('June defense period has an unexpected status.');
        $july = $periods['jul']->fresh();
        if ($july->status === 'draft') { $approval->submit($july, $staff); $changed[] = "bank_reconciliations #{$july->id} draft -> ready_for_review"; }
        elseif ($july->status !== 'ready_for_review') throw new RuntimeException('July defense period has an unexpected status.');
        if ($periods['aug']->fresh()->status !== 'draft') throw new RuntimeException('August defense period must remain Draft.');
    }

    private function assertContinuity(array $periods): void
    {
        $ordered = [$periods['jun']->fresh(), $periods['jul']->fresh(), $periods['aug']->fresh()];
        foreach ($ordered as $index => $period) {
            if (! $period->period_start->isStartOfMonth() || ! $period->period_end->isLastOfMonth() || ! $period->period_start->isSameMonth($period->period_end)) {
                throw new RuntimeException('Defense fixture periods must each cover one complete calendar month.');
            }
            if ($index === 0) continue;
            $previous = $ordered[$index - 1];
            if (! $previous->period_end->copy()->addDay()->isSameDay($period->period_start)) {
                throw new RuntimeException('Defense fixture periods overlap or have a gap.');
            }
            if (abs((float) $period->opening_balance - (float) $previous->bank_ending_balance) >= 0.005) {
                throw new RuntimeException('Defense fixture opening balance does not carry forward correctly.');
            }
        }
    }

    private function removeSafeOctoberDemoPeriods($workspace, string $account): array
    {
        $removed = [];
        $periods = BankReconciliation::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('bank_account', $account)->whereDate('period_start', '2026-10-01')->whereDate('period_end', '2026-10-31')->get();
        foreach ($periods as $period) {
            $notes = strtolower((string) $period->notes);
            if (! str_contains($notes, 'test') && ! str_contains($notes, 'demo') && ! str_contains($notes, 'sample')) continue;
            if ($period->discrepancies()->exists() || BankLedgerEntry::query()->forBankAccount($account)->whereBetween('transaction_date', ['2026-10-01', '2026-10-31'])->exists()) continue;
            $id = $period->id;
            $period->delete();
            $removed[] = "bank_reconciliations #{$id} (October 2026 demo only)";
        }
        return $removed;
    }

    private function assertDemo(Model $record, mixed $expected, string $field, string $marker): void
    {
        $actual = $record->getAttribute($field);
        if ($actual instanceof Carbon) $actual = $actual->toDateString();
        if ($expected instanceof Carbon) $expected = $expected->toDateString();
        $matches = is_numeric($actual) && is_numeric($expected) ? abs((float) $actual - (float) $expected) < 0.005 : (string) $actual === (string) $expected;
        if (! $matches || ($field !== 'workspace_id' && $field !== 'bank_account' && ! str_contains((string) ($record->notes ?? ''), $marker))) throw new RuntimeException('Refusing to overwrite a conflicting non-demo record #'.$record->getKey().' ('.$field.').');
    }
}
