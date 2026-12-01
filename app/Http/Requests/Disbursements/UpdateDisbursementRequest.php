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
            'emergency_category' => ['sometimes', 'nullable', Rule::in(StoreDisbursementRequest::EMERGENCY_CATEGORIES)],
            'recipient' => ['required', 'string', 'max:255'],
            'payee_address' => ['required', 'string', 'max:255'],
            'province' => ['nullable', 'string', 'max:255'],
            'city_municipality' => ['nullable', 'string', 'max:255'],
            'barangay' => ['nullable', 'string', 'max:255'],
            'payee_tin' => ['nullable', 'string', 'max:30'],
            'fund_source' => ['required', 'string', Rule::in(config('disbursements.fund_sources', []))],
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
        if (! $this->has('emergency_category')) {
            $this->merge([
                'emergency_category' => $this->route('disbursement')
                    ? $this->route('disbursement')->emergency_category
                    : 'Other Emergency',
            ]);
        }

        foreach (['purpose', 'recipient', 'payee_address', 'fund_source'] as $key) {
            $this->merge([$key => trim((string) $this->scalarInput($key))]);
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
