<?php

namespace App\Http\Requests\Disbursements;

use App\Http\Requests\Concerns\ReadsScalarInput;
use App\Models\CashDisbursement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDisbursementRequest extends FormRequest
{
    use ReadsScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('disbursement')) ?? false;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'purpose' => ['required', 'string', 'max:2000'],
            'expense_category' => ['sometimes', Rule::in(StoreDisbursementRequest::EXPENSE_CATEGORIES)],
            'request_type' => ['sometimes', Rule::in(StoreDisbursementRequest::REQUEST_TYPES)],
            'emergency_category' => ['sometimes', 'nullable', 'required_if:request_type,emergency', Rule::in(StoreDisbursementRequest::EMERGENCY_CATEGORIES)],
            'recipient' => ['required', 'string', 'max:255'],
            'payee_address' => ['required', 'string', 'max:255'],
            'province' => ['nullable', 'string', 'max:255'],
            'city_municipality' => ['nullable', 'string', 'max:255'],
            'barangay' => ['nullable', 'string', 'max:255'],
            'payee_tin' => ['nullable', 'string', 'max:30'],
            'obr_number' => ['nullable', 'string', 'max:255'],
            'requested_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            // The UI intentionally omits this legacy field; do not clear existing values on edit.
            'supporting_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // The edit form may omit this legacy field. Preserve the stored value
        // instead of applying the create-form default and invalidating a
        // Treasurer certification on an otherwise unrelated edit.
        if (! $this->has('request_type')) {
            $this->merge([
                'request_type' => $this->route('disbursement')?->request_type ?: 'non_emergency',
            ]);
        }

        $requestType = $this->scalarInput('request_type') ?: ($this->route('disbursement')?->request_type ?: 'non_emergency');
        $this->merge([
            'request_type' => $requestType,
            'emergency_category' => $requestType === 'emergency'
                ? ($this->scalarInput('emergency_category') ?: $this->route('disbursement')?->emergency_category ?: 'Other Emergency')
                : null,
        ]);

        foreach (['purpose', 'recipient', 'payee_address', 'fund_source'] as $key) {
            $this->merge([$key => trim((string) $this->scalarInput($key))]);
        }

        if (! $this->has('expense_category')) {
            $this->merge([
                'expense_category' => $this->route('disbursement')?->expense_category ?: 'other',
            ]);
        }

        foreach (['province', 'city_municipality', 'barangay', 'payee_tin', 'obr_number', 'notes'] as $key) {
            $value = trim((string) $this->scalarInput($key));
            $this->merge([$key => $value === '' ? null : $value]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return route('disbursements.show', $this->route('disbursement'));
    }
}
