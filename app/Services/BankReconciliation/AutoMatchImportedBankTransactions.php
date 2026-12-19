<?php

namespace App\Services\BankReconciliation;

use App\Models\BankLedgerEntry;
use App\Models\CashDisbursement;
use App\Models\Contribution;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Confirms only deterministic, one-to-one matches created by a statement import.
 * Scored or ambiguous matches are deliberately left for the existing review UI.
 */
class AutoMatchImportedBankTransactions
{
    public function __construct(
        private readonly ReconcileLedgerEntry $incomingMatcher,
        private readonly MatchWithdrawalDisbursements $outgoingMatcher,
        private readonly ReconciliationPeriodGuard $periodGuard,
        private readonly ReconciliationPeriodService $periods,
    ) {
    }

    /** @param Collection<int, BankLedgerEntry> $entries */
    public function handle(Collection $entries, User $actor): int
    {
        $matched = 0;

        foreach ($entries as $entry) {
            $entry = BankLedgerEntry::query()->with('cashbookBankDeposit')->find($entry->id);

            if (! $entry || $entry->isReconciled()) {
                continue;
            }

            if ($entry->cashbook_bank_deposit_id !== null) {
                if ($this->cashbookDepositIsExactMatch($entry)) {
                    $this->reconcileCashbookDeposit($entry, $actor);
                    $matched++;
                }

                continue;
            }

            if ($entry->isWithdrawal()) {
                $candidates = $this->withdrawalCandidates($entry);

                if ($candidates->count() !== 1) {
                    continue;
                }

                try {
                    $this->outgoingMatcher->handle($entry, [$candidates->first()->id], $actor, null, true, true);
                    $matched++;
                } catch (ValidationException) {
                    // A concurrent payment/match or a stale candidate must not
                    // abort an otherwise valid import. It remains reviewable.
                }

                continue;
            }

            $candidates = $this->incomingCandidates($entry);

            if ($candidates->count() !== 1) {
                continue;
            }

            try {
                $this->incomingMatcher->handle($entry, $candidates->first(), $actor, true);
                $matched++;
            } catch (ValidationException) {
                // The matcher rechecks locks, workspace, status, and duplicate
                // links. Leave the row unmatched if any of those changed.
            }
        }

        return $matched;
    }

    private function incomingCandidates(BankLedgerEntry $entry): Collection
    {
        $date = $entry->transaction_date?->toDateString();
        $primary = config('bank_reconciliation.bank_accounts.0');

        return Contribution::query()
            ->eligibleForReconciliation()
            ->where('amount', $entry->amount)
            ->whereReconciliationDateBetween($date, $date)
            ->where(function ($query) use ($entry, $primary) {
                $query->where('reconciliation_bank_account', $entry->bank_account);
                if (($entry->bank_account ?? $primary) === $primary) {
                    $query->orWhereNull('reconciliation_bank_account');
                }
            })
            ->get()
            ->filter(fn (Contribution $contribution) => $this->referenceMatches($entry, $contribution->reconciliationReference()))
            ->values();
    }

    private function withdrawalCandidates(BankLedgerEntry $entry): Collection
    {
        $date = $entry->transaction_date?->toDateString();

        return CashDisbursement::query()
            ->eligibleForWithdrawalMatching(throughDate: $date, bankAccount: $entry->bank_account)
            ->whereHas('payment', function ($payment) use ($entry, $date) {
                $payment->where('amount', $entry->amount)->whereDate('payment_date', $date);
            })
            ->with('payment')
            ->get()
            ->filter(fn (CashDisbursement $disbursement) => $this->referenceMatches($entry, $disbursement->payment?->reference_number))
            ->values();
    }

    private function cashbookDepositIsExactMatch(BankLedgerEntry $entry): bool
    {
        $deposit = $entry->cashbookBankDeposit;

        return $deposit !== null
            && $entry->transaction_type !== 'withdrawal'
            && bccomp((string) $entry->amount, (string) $deposit->amount, 2) === 0
            && $entry->transaction_date?->isSameDay($deposit->deposit_date)
            && ($entry->bank_account ?? config('bank_reconciliation.bank_accounts.0'))
                === ($deposit->bank_account ?? config('bank_reconciliation.bank_accounts.0'))
            && $this->referenceMatches($entry, $deposit->reference_number);
    }

    private function reconcileCashbookDeposit(BankLedgerEntry $entry, User $actor): void
    {
        DB::transaction(function () use ($entry, $actor): void {
            $entry = BankLedgerEntry::query()->lockForUpdate()->with('cashbookBankDeposit')->findOrFail($entry->id);

            if ($entry->isReconciled() || ! $this->cashbookDepositIsExactMatch($entry)) {
                return;
            }

            $this->periodGuard->assertMutableEntry($entry);
            $entry->forceFill([
                'status' => 'reconciled',
                'matched_by' => $actor->id,
                'matched_at' => now(),
                'reconciled_by' => $actor->id,
                'reconciled_at' => now(),
            ])->save();

            SecurityActivityEvent::query()->create([
                'actor_id' => $actor->id,
                'action' => 'bank_reconciliation_auto_matched',
                'summary' => "{$actor->name} auto-matched bank statement entry #{$entry->id} with cashbook deposit #{$entry->cashbook_bank_deposit_id}.",
                'metadata' => [
                    'bank_ledger_entry_id' => $entry->id,
                    'system_record_type' => 'cashbook_bank_deposit',
                    'system_record_id' => $entry->cashbook_bank_deposit_id,
                    'direction' => 'incoming',
                    'amount' => $entry->amount,
                    'reference_number' => $entry->reference_number,
                    'match_rule' => 'exact_amount_date_reference',
                ],
                'occurred_at' => now(),
            ]);

            if ($period = $this->periodGuard->forDate($entry->transaction_date->toDateString())) {
                $this->periods->recalculate($period->fresh());
            }
        });
    }

    private function referenceMatches(BankLedgerEntry $entry, ?string $systemReference): bool
    {
        $systemReference = $this->normalizeReference((string) $systemReference);

        return $systemReference !== '' && in_array($systemReference, $this->statementReferenceTokens($entry), true);
    }

    /** @return array<int, string> */
    private function statementReferenceTokens(BankLedgerEntry $entry): array
    {
        $tokens = [];
        $referenceText = trim(implode(' ', array_filter([
            (string) $entry->reference_number,
            (string) $entry->description,
        ])));

        $normalized = $this->normalizeReference((string) $entry->reference_number);
        if ($normalized !== '') {
            $tokens[] = $normalized;
        }

        preg_match_all(
            '/\b(?:ref(?:erence)?|check|cheque|chk)\s*(?:number|no\.?|#)?\s*[:#-]?\s*([A-Za-z0-9][A-Za-z0-9._\/-]*)/i',
            $referenceText,
            $matches,
        );

        foreach ($matches[1] ?? [] as $value) {
            $normalized = $this->normalizeReference($value);
            if ($normalized !== '') {
                $tokens[] = $normalized;
            }
        }

        return array_values(array_unique($tokens));
    }

    private function normalizeReference(string $value): string
    {
        return strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', trim($value)));
    }
}
