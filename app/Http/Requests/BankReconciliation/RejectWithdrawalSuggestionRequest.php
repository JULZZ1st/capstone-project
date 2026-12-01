<?php

namespace App\Http\Requests\BankReconciliation;

use App\Models\BankLedgerEntry;
use App\Models\CashDisbursement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RejectWithdrawalSuggestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $withdrawal = $this->route('withdrawal');

        return $withdrawal instanceof BankLedgerEntry
            && ($this->user()?->can('matchWithdrawal', $withdrawal) ?? false);
    }

    public function rules(): array
    {
        return ['cash_disbursement_id' => ['required', 'integer']];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $withdrawal = $this->route('withdrawal');
            $id = (int) $this->input('cash_disbursement_id');

            if (! $withdrawal instanceof BankLedgerEntry || ! $withdrawal->isWithdrawal() || $withdrawal->isReconciled()) {
                $validator->errors()->add('withdrawal', 'Only unreconciled bank withdrawals can be reviewed.');
                return;
            }

            if (! CashDisbursement::query()
                ->eligibleForWithdrawalMatching(
                    $withdrawal->id,
                    $withdrawal->transaction_date?->toDateString(),
                    $withdrawal->bank_account,
                )
                ->whereKey($id)
                ->exists()) {
                $validator->errors()->add('cash_disbursement_id', 'The suggested fund request is not available in this workspace.');
            }
        }];
    }
}
