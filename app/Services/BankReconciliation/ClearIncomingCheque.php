<?php

namespace App\Services\BankReconciliation;

use App\Models\BankLedgerEntry;
use App\Models\CashbookCertification;
use App\Models\Contribution;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClearIncomingCheque
{
    public function handle(Contribution $contribution, array $data, User $user): BankLedgerEntry
    {
        return DB::transaction(fn (): BankLedgerEntry => $this->post($contribution, $data, $user));
    }

    private function post(Contribution $contribution, array $data, User $user): BankLedgerEntry
    {
        $contribution = Contribution::query()->lockForUpdate()->findOrFail($contribution->id);
        $statusDate = Carbon::parse($data['status_date'])->toDateString();

        if (! $contribution->isCash() || ! in_array($contribution->payment_method, ['check', 'cheque', 'pdc'], true)
            || $contribution->status !== 'verified' || $contribution->isVoided()) {
            throw ValidationException::withMessages(['status' => 'Only verified, active incoming cheques can be cleared.']);
        }
        if (! filled($data['status_reference'] ?? null) || ! filled($data['explanation'] ?? null)) {
            throw ValidationException::withMessages(['status_reference' => 'Clearance evidence requires a supporting reference and explanation.']);
        }
        if ($contribution->instrument_type === 'pdc' && $contribution->maturity_date?->gt($statusDate)) {
            throw ValidationException::withMessages(['status_date' => 'A Post-Dated Cheque cannot be cleared before its maturity date.']);
        }

        app(ReconciliationPeriodGuard::class)->assertMutableDate($statusDate);
        if (CashbookCertification::query()->where('year', Carbon::parse($statusDate)->year)->where('month', Carbon::parse($statusDate)->month)->first()?->isLocked()) {
            throw ValidationException::withMessages(['period' => 'The Cashbook period for this clearance date is verified and locked. Use the controlled correction workflow before posting.']);
        }

        $account = $contribution->reconciliation_bank_account
            ?: ($contribution->registered_bank_account ?: config('bank_reconciliation.bank_accounts.0'));
        $reference = $contribution->check_number ?: ($contribution->reference_number ?: 'CHEQUE-'.$contribution->id);
        $amount = (string) $contribution->amount;

        $ledger = BankLedgerEntry::query()->where('matched_contribution_id', $contribution->id)->lockForUpdate()->first();
        if (! $ledger) {
            $ledger = BankLedgerEntry::query()
                ->where('status', 'unmatched')
                ->where(function ($query): void {
                    $query->where('transaction_type', 'deposit')->orWhereNull('transaction_type');
                })
                ->where(function ($query) use ($account): void {
                    $query->where('bank_account', $account);
                    if ($account === config('bank_reconciliation.bank_accounts.0')) {
                        $query->orWhereNull('bank_account');
                    }
                })
                ->where('amount', $amount)
                ->where(function ($query) use ($reference, $statusDate): void {
                    $query->where('reference_number', $reference)
                        ->orWhereDate('transaction_date', $statusDate);
                })
                ->lockForUpdate()
                ->first();
        }

        $created = false;
        if (! $ledger) {
            $ledger = BankLedgerEntry::query()->create([
                'bank_account' => $account,
                'statement_id' => 'CHEQUE-CLEARANCE-'.$contribution->id,
                'description' => 'Cleared incoming cheque '.$reference,
                'reference_number' => $reference,
                'amount' => $contribution->amount,
                'transaction_date' => $statusDate,
                'transaction_type' => 'deposit',
                'payment_method' => 'cheque_clearance',
                'status' => 'reconciled',
                'matched_contribution_id' => $contribution->id,
                'matched_by' => $user->id,
                'matched_at' => now(),
                'notes' => $data['explanation'],
            ]);
            $created = true;
        } else {
            $ledger->forceFill([
                'matched_contribution_id' => $contribution->id,
                'status' => 'reconciled',
                'matched_by' => $user->id,
                'matched_at' => $ledger->matched_at ?: now(),
            ])->save();
        }

        SecurityActivityEvent::query()->create([
            'actor_id' => $user->id,
            'action' => 'incoming_cheque_cashbook_posted',
            'summary' => "{$user->name} linked cleared cheque {$reference} to bank ledger entry #{$ledger->id}.",
            'metadata' => [
                'contribution_id' => $contribution->id, 'bank_ledger_entry_id' => $ledger->id,
                'amount' => $contribution->amount, 'bank_account' => $account,
                'status_date' => $statusDate, 'created' => $created,
                'supporting_reference' => $data['status_reference'],
            ],
            'occurred_at' => now(),
        ]);

        return $ledger;
    }
}
