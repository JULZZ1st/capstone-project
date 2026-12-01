<?php

namespace App\Http\Requests\BankReconciliation;

use App\Http\Requests\Concerns\ReadsScalarInput;
use App\Models\BankLedgerEntry;
use App\Models\CashDisbursement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use App\Support\Workspaces\WorkspaceValidationRules;

class StoreWithdrawalDisbursementMatchRequest extends FormRequest
{
    use ReadsScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->can('create', BankLedgerEntry::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'disbursement_ids' => ['nullable', 'array'],
            'disbursement_ids.*' => ['integer', 'distinct', WorkspaceValidationRules::exists('cash_disbursements')],

            'discrepancy_reason' => ['nullable', 'string', 'max:5000'],
            'finalize' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $withdrawal = $this->route('withdrawal');

                if (! $withdrawal instanceof BankLedgerEntry || ! $withdrawal->isWithdrawal() || $withdrawal->isReconciled()) {
                    $validator->errors()->add('withdrawal', 'Only unreconciled bank withdrawals can be matched.');

                    return;
                }

                $ids = $this->disbursementIds();

                if ($ids === []) {
                    $this->validateDiscrepancyReason($validator, $withdrawal, 0);

                    if ($this->boolean('finalize') && abs((float) $withdrawal->amount) >= 0.005) {
                        $validator->errors()->add('finalize', 'The withdrawal can only be reconciled when the difference is zero.');
                    }

                    return;
                }

                $validCount = CashDisbursement::query()
                    ->eligibleForWithdrawalMatching($withdrawal->id, $withdrawal->transaction_date?->toDateString(), $withdrawal->bank_account ?? config('bank_reconciliation.bank_accounts.0'))
                    ->whereIn('id', $ids)
                    ->count();

                if ($validCount !== count($ids)) {
                    $validator->errors()->add('disbursement_ids', 'Selected requests must be approved, active, have a recorded bank-transfer or check payment, and not be matched to another withdrawal.');

                    return;
                }

                $selected = CashDisbursement::query()->with('payment')->whereIn('id', $ids)->get();
                $invalidCheck = $selected->contains(function (CashDisbursement $disbursement) use ($withdrawal): bool {
                    $payment = $disbursement->payment;

                    return $payment?->payment_method === 'check'
                        && ! $this->referencesMatch($payment->reference_number, $withdrawal->reference_number);
                });

                if ($invalidCheck) {
                    $validator->errors()->add('disbursement_ids', 'Check payments can only be matched when the check reference matches the bank statement reference.');

                    return;
                }

                $selectedTotal = $selected->sum(fn (CashDisbursement $disbursement): float => (float) $disbursement->payment?->amount);

                $difference = (float) $withdrawal->amount - (float) $selectedTotal;

                $this->validateDiscrepancyReason($validator, $withdrawal, (float) $selectedTotal);

                if ($this->boolean('finalize') && abs($difference) >= 0.005) {
                    $validator->errors()->add('finalize', 'The withdrawal can only be reconciled when the difference is zero.');
                }
            },
        ];
    }

    private function validateDiscrepancyReason(Validator $validator, BankLedgerEntry $withdrawal, float $selectedTotal): void
    {
        $difference = (float) $withdrawal->amount - $selectedTotal;

        if (abs($difference) >= 0.005 && trim((string) $this->scalarInput('discrepancy_reason')) === '') {
            $validator->errors()->add('discrepancy_reason', 'An explanation is required while the withdrawal difference remains unresolved.');
        }
    }

    public function disbursementIds(): array
    {
        return collect($this->input('disbursement_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function referencesMatch(?string $paymentReference, ?string $statementReference): bool
    {
        if (blank($paymentReference) || blank($statementReference)) {
            return false;
        }

        return strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', $paymentReference))
            === strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', $statementReference));
    }
}
