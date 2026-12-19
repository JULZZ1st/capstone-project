<?php

namespace App\Services\BankReconciliation;

use App\Models\BankLedgerEntry;
use App\Models\CashDisbursement;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MatchWithdrawalDisbursements
{
    public function __construct(private readonly ReconciliationPeriodGuard $periodGuard)
    {
    }

    public function handle(BankLedgerEntry $withdrawal, array $ids, User $actor, ?string $reason = null, bool $finalize = false, bool $automatic = false): BankLedgerEntry
    {
        return DB::transaction(function () use ($withdrawal, $ids, $actor, $reason, $finalize, $automatic) {
            $withdrawal = BankLedgerEntry::query()->lockForUpdate()->findOrFail($withdrawal->id);

            if (! $withdrawal->isWithdrawal() || $withdrawal->status !== 'unreconciled') {
                throw ValidationException::withMessages(['withdrawal' => 'Only unreconciled bank withdrawals can be matched.']);
            }

            $this->periodGuard->assertMutableEntry($withdrawal);

            // Payment recording and cancellation lock these same parent rows.
            $disbursements = CashDisbursement::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $eligible = $disbursements->count() === count($ids);
            foreach ($disbursements as $disbursement) {
                $payment = $disbursement->payment()->lockForUpdate()->first();
                $match = $disbursement->withdrawalMatch()->lockForUpdate()->first();
                if ($disbursement->status !== 'approved' || $disbursement->isVoided()
                    || ! $payment
                    || ! in_array($payment->payment_method, ['bank_transfer', 'check'], true)
                    || $payment->payment_date?->gt($withdrawal->transaction_date)
                    || ($payment->bank_account ?? config('bank_reconciliation.bank_accounts.0')) !== ($withdrawal->bank_account ?? config('bank_reconciliation.bank_accounts.0'))
                    || ($payment->payment_method === 'check' && ! $this->referencesMatch($payment->reference_number, $withdrawal->reference_number, $withdrawal->description))
                    || ($payment->instrument_type === 'pdc' && $payment->maturity_date !== null && $withdrawal->transaction_date->lt($payment->maturity_date))
                    || ($match && (int) $match->bank_ledger_entry_id !== (int) $withdrawal->id)) {
                    $eligible = false;
                    break;
                }
            }

            if (! $eligible) {
                throw ValidationException::withMessages([
                    'disbursement_ids' => 'Selected requests must be approved, active, have a recorded bank-transfer or check payment, and not be matched to another withdrawal. Check payments must match the bank statement reference.',
                ]);
            }

            $total = $disbursements->reduce(function (string $sum, CashDisbursement $item): string {
                $amount = $item->payment()->firstOrFail()->amount;

                return bcadd($sum, (string) $amount, 2);
            }, '0.00');
            $difference = bcsub($withdrawal->amount, $total, 2);
            $balanced = bccomp($difference, '0.00', 2) === 0;

            if ($finalize && ! $balanced) {
                throw ValidationException::withMessages(['finalize' => 'The withdrawal can only be reconciled when the difference is zero.']);
            }

            if (! $balanced && blank($reason)) {
                throw ValidationException::withMessages(['discrepancy_reason' => 'An explanation is required while the withdrawal difference remains unresolved.']);
            }

            $withdrawal->matchedDisbursements()->syncWithPivotValues($ids, [
                'workspace_id' => app(WorkspaceContext::class)->requireId(),
            ]);
            $withdrawal->forceFill([
                'discrepancy_amount' => $balanced ? null : $difference,
                'discrepancy_reason' => $balanced ? null : trim($reason),
            ]);

            if ($finalize) {
                $withdrawal->forceFill([
                    'status' => 'reconciled',
                    'reconciled_by' => $actor->id,
                    'reconciled_at' => now(),
                ]);
            }

            $withdrawal->save();

            if ($finalize) {
                SecurityActivityEvent::query()->create([
                    'actor_id' => $actor->id,
                    'action' => $automatic ? 'bank_reconciliation_auto_matched' : 'bank_reconciliation_withdrawal_matched',
                    'summary' => $automatic
                        ? "{$actor->name} auto-matched bank withdrawal #{$withdrawal->id} against fund request #{$ids[0]}."
                        : "{$actor->name} confirmed bank withdrawal #{$withdrawal->id} against ".count($ids).' fund request(s).',
                    'metadata' => [
                        'bank_ledger_entry_id' => $withdrawal->id,
                        'cash_disbursement_ids' => array_values($ids),
                        'system_record_type' => 'cash_disbursement',
                        'system_record_id' => $ids[0] ?? null,
                        'direction' => 'outgoing',
                        'amount' => (float) $withdrawal->amount,
                        'match_rule' => $automatic ? 'exact_amount_date_reference' : 'manual_confirmation',
                    ],
                    'occurred_at' => now(),
                ]);
            }

            return $withdrawal;
        });
    }

    private function referencesMatch(?string $paymentReference, ?string $statementReference, ?string $statementDescription = null): bool
    {
        if (blank($paymentReference) || blank($statementReference.' '.$statementDescription)) {
            return false;
        }

        $paymentReference = strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', $paymentReference));
        $statementText = trim(implode(' ', array_filter([$statementReference, $statementDescription])));
        $tokens = [strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', $statementReference))];
        preg_match_all('/\b(?:ref(?:erence)?|check|cheque|chk)\s*(?:number|no\.?|#)?\s*[:#-]?\s*([A-Za-z0-9][A-Za-z0-9._\/-]*)/i', $statementText, $matches);
        foreach ($matches[1] ?? [] as $value) {
            $tokens[] = strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', $value));
        }

        return in_array($paymentReference, array_filter($tokens), true);
    }
}
