<?php

namespace App\Http\Requests\Disbursements;

use App\Http\Requests\Concerns\ReadsScalarInput;
use App\Models\CashDisbursement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDisbursementRequest extends FormRequest
{
    use ReadsScalarInput;

    public const EMERGENCY_CATEGORIES = ['Fire', 'Typhoon', 'Flood', 'Earthquake', 'Landslide', 'Volcanic Activity', 'Drought', 'Health Outbreak', 'Other Emergency'];
    public const REQUEST_TYPES = ['emergency', 'non_emergency'];
    public const EXPENSE_CATEGORIES = [
        'office_supplies',
        'utilities',
        'maintenance',
        'administrative_services',
        'program_operations',
        'emergency_relief',
        'other',
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('create', CashDisbursement::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'purpose' => ['required', 'string', 'max:2000'],
            'expense_category' => ['required', Rule::in(self::EXPENSE_CATEGORIES)],
            'request_type' => ['required', Rule::in(self::REQUEST_TYPES)],
            'emergency_category' => ['nullable', 'required_if:request_type,emergency', Rule::in(self::EMERGENCY_CATEGORIES)],
            'recipient' => ['required', 'string', 'max:255'],
            'payee_address' => ['required', 'string', 'max:255'],
            'payee_tin' => ['nullable', 'string', 'max:30'],
            'obr_number' => ['nullable', 'string', 'max:255'],
            'requested_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $requestType = $this->scalarInput('request_type') ?: 'non_emergency';
        $this->merge([
            'request_type' => $requestType,
            'emergency_category' => $requestType === 'emergency'
                ? ($this->has('request_type') ? $this->scalarInput('emergency_category') : ($this->scalarInput('emergency_category') ?: 'Other Emergency'))
                : null,
            'purpose' => trim((string) $this->scalarInput('purpose')),
            'expense_category' => $this->scalarInput('expense_category') ?: 'other',
            'recipient' => trim((string) $this->scalarInput('recipient')),
            'payee_address' => trim((string) $this->scalarInput('payee_address')),
            'province' => $this->nullableTrim('province'),
            'city_municipality' => $this->nullableTrim('city_municipality'),
            'barangay' => $this->nullableTrim('barangay'),
            'payee_tin' => $this->nullableTrim('payee_tin'),
            'fund_source' => trim((string) $this->scalarInput('fund_source')),
            'obr_number' => $this->nullableTrim('obr_number'),
            'notes' => $this->nullableTrim('notes'),
        ]);
    }

    private function nullableTrim(string $key): ?string
    {
        $value = trim((string) $this->scalarInput($key));

        return $value === '' ? null : $value;
    }
}
