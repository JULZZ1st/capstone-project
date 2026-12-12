<?php

namespace App\Services\BankReconciliation;

use App\Models\BankLedgerEntry;
use App\Models\Contribution;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReconcileLedgerEntry
{
    public function __construct(private readonly ReconciliationPeriodGuard $periodGuard)
    {
    }

    public function handle(BankLedgerEntry $entry, Contribution $contribution, User $user): BankLedgerEntry
    {
        return DB::transaction(function () use ($entry, $contribution, $user) {
            $entry = BankLedgerEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $contribution = Contribution::query()->whereKey($contribution->id)->lockForUpdate()->firstOrFail();

            $this->periodGuard->assertMutableEntry($entry);

            if ($entry->status !== 'unmatched' || $entry->matched_contribution_id !== null) {
                throw ValidationException::withMessages([
                    'bank_ledger_entry_id' => 'Only unmatched bank deposits can be reconciled.',
                ]);
            }

            if (! $contribution->isCash()
                || $contribution->status !== 'verified'
                || $contribution->isVoided()
                || ! in_array($contribution->payment_method, config('donations.electronic_payment_methods'), true)) {
                throw ValidationException::withMessages([
                    'contribution_id' => 'Only verified, active electronic cash donations can be reconciled.',
                ]);
            }

            if (! in_array($entry->transaction_type, ['deposit', null], true) || bccomp((string) $entry->amount, (string) $contribution->amount, 2) !== 0) {
                throw ValidationException::withMessages(['contribution_id' => 'Only deposits with an exact contribution amount can be reconciled.']);
            }

            if ($contribution->instrument_type === 'pdc'
                && $contribution->maturity_date !== null
                && $entry->transaction_date->lt($contribution->maturity_date)) {
                throw ValidationException::withMessages(['contribution_id' => 'A Post-Dated Cheque cannot be cleared before its maturity date.']);
            }

            $reconciliationDate = $contribution->reconciliationDate();
            if ($reconciliationDate?->gt($entry->transaction_date->endOfDay())) {
                throw ValidationException::withMessages(['contribution_id' => 'A bank deposit cannot be matched to a future-dated contribution.']);
            }

            $primary = config('bank_reconciliation.bank_accounts.0');
            $entryAccount = $entry->bank_account ?? $primary;
            $contributionAccount = $contribution->reconciliation_bank_account ?? $primary;
            if ($entryAccount !== $contributionAccount) {
                throw ValidationException::withMessages(['contribution_id' => 'The contribution belongs to a different reconciliation bank account.']);
            }

            if ($entry->isReconciled()) {
                throw ValidationException::withMessages([
                    'bank_ledger_entry_id' => 'This ledger entry has already been reconciled.',
                ]);
            }

            if ($contribution->ledgerEntry()->exists()) {
                throw ValidationException::withMessages([
                    'contribution_id' => 'This donation has already been reconciled against another ledger entry.',
                ]);
            }

            $entry->forceFill([
                'matched_contribution_id' => $contribution->id,
                'matched_by' => $user->id,
                'matched_at' => now(),
                'status' => 'reconciled',
            ])->save();

            SecurityActivityEvent::query()->create([
                'actor_id' => $user->id,
                'action' => 'bank_reconciliation_matched',
                'summary' => "{$user->name} reconciled bank ledger entry #{$entry->id} with contribution #{$contribution->id}.",
                'metadata' => ['bank_ledger_entry_id' => $entry->id, 'contribution_id' => $contribution->id, 'amount' => $entry->amount],
                'occurred_at' => now(),
            ]);

            // A successful exact match is a valid final resolution for an already
            // Admin-accepted discrepancy tied to this bank row. Keep the maker-
            // checker boundary: pending reports are not auto-resolved, and no
            // unmatched deposit is ever marked resolved without a real match.
            $resolvedAt = now();
            foreach ($entry->discrepancies()->where('resolution_status', 'unresolved')->where('admin_review_status', 'accepted')->lockForUpdate()->get() as $discrepancy) {
                $explanation = "Matched to verified donation #{$contribution->id} ({$contribution->reference_number}) via bank transaction #{$entry->id}.";
                $discrepancy->update([
                    'resolution_status' => 'resolved',
                    'resolution_explanation' => $explanation,
                    'resolved_by' => $user->id,
                    'resolved_at' => $resolvedAt,
                ]);
                SecurityActivityEvent::query()->create([
                    'actor_id' => $user->id,
                    'action' => 'bank_reconciliation_discrepancy_resolved',
                    'summary' => "{$user->name} resolved discrepancy #{$discrepancy->id} by matching bank transaction #{$entry->id} to verified donation #{$contribution->id}.",
                    'metadata' => [
                        'bank_reconciliation_id' => app(ReconciliationPeriodGuard::class)->forDate($entry->transaction_date->toDateString())?->id,
                        'reconciliation_discrepancy_id' => $discrepancy->id,
                        'bank_ledger_entry_id' => $entry->id,
                        'contribution_id' => $contribution->id,
                        'resolution_method' => 'exact_contribution_match',
                    ],
                    'occurred_at' => $resolvedAt,
                ]);
            }

            if ($period = app(ReconciliationPeriodGuard::class)->forDate($entry->transaction_date->toDateString())) {
                app(ReconciliationPeriodService::class)->recalculate($period->fresh());
            }

            return $entry;
        });
    }
}
