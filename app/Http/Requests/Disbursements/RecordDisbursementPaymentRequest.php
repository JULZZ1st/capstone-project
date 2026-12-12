<?php

namespace App\Http\Requests\Disbursements;

use App\Http\Requests\Concerns\ReadsScalarInput;
use App\Models\CashDisbursement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordDisbursementPaymentRequest extends FormRequest
{
    use ReadsScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->can('recordPayment', $this->route('disbursement')) ?? false;
    }

    public function rules(): array
    {
        return [
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'payment_method' => ['required', Rule::in(['cash', 'check', 'bank_transfer'])],
            'instrument_type' => [Rule::excludeIf(fn () => $this->input('payment_method') !== 'check'), Rule::requiredIf(fn () => $this->input('payment_method') === 'check'), Rule::in(['regular_cheque', 'pdc'])],
            'maturity_date' => [Rule::excludeIf(fn () => $this->input('payment_method') !== 'check' || $this->input('instrument_type') !== 'pdc'), Rule::requiredIf(fn () => $this->input('payment_method') === 'check' && $this->input('instrument_type') === 'pdc'), 'nullable', 'date_format:Y-m-d', 'after_or_equal:payment_date'],
            'bank_account' => ['nullable', 'string', Rule::in(config('bank_reconciliation.bank_accounts', []))],
            'reference_number' => [
                Rule::requiredIf(fn (): bool => in_array($this->input('payment_method'), ['check', 'bank_transfer'], true)),
                'nullable',
                'string',
                'max:255',
            ],
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reference_number' => trim((string) $this->scalarInput('reference_number')) ?: null,
            'instrument_type' => trim((string) $this->scalarInput('instrument_type')) ?: null,
            'maturity_date' => trim((string) $this->scalarInput('maturity_date')) ?: null,
        ]);
    }
}
