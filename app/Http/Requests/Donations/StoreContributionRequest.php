<?php

namespace App\Http\Requests\Donations;

use App\Http\Requests\Concerns\ReadsScalarInput;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\InventoryCategory;
use App\Models\InventorySubcategory;
use App\Models\InventoryUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Support\Workspaces\WorkspaceValidationRules;

class StoreContributionRequest extends FormRequest
{
    use ReadsScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Contribution::class) ?? false;
    }

    public function rules(): array
    {
        $isInKind = $this->input('donation_type') === 'in_kind';

        return [
            'donation_type' => ['required', Rule::in(array_keys(config('donations.types')))],
            'donor_id' => [
                'nullable',
                'integer',
                WorkspaceValidationRules::exists('donors')
                    ->where('full_name', '!=', Donor::SYSTEM_PLACEHOLDER_NAME)
                    ->where('status', config('donors.defaults.status')),
            ],
            'received_at' => ['nullable', 'date_format:Y-m-d'],
            'amount' => ['required_if:donation_type,cash', 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'payment_method' => ['required_if:donation_type,cash', 'nullable', Rule::in(array_merge(
                array_keys(config('donations.payment_methods')),
                config('donations.legacy_input_payment_methods', []),
            ))],
            'payment_method_name' => ['required_if:payment_method,other', 'nullable', 'string', 'max:100'],
            'instrument_type' => [Rule::excludeIf(fn () => ! $this->usesPaymentMethod('check')), Rule::requiredIf(fn () => $this->usesPaymentMethod('check')), Rule::in(['regular_cheque', 'pdc'])],
            'maturity_date' => [Rule::excludeIf(fn () => ! $this->usesPaymentMethod('check') || $this->input('instrument_type') !== 'pdc'), Rule::requiredIf(fn () => $this->usesPaymentMethod('check') && $this->input('instrument_type') === 'pdc'), 'nullable', 'date_format:Y-m-d', 'after_or_equal:check_date'],
            'official_receipt_number' => [Rule::requiredIf(fn () => $this->input('donation_type') === 'cash'), 'nullable', 'string', 'max:100'],
            'check_number' => [Rule::excludeIf(fn () => ! $this->usesPaymentMethod('check')), Rule::requiredIf(fn () => $this->usesPaymentMethod('check')), 'nullable', 'string', 'max:100'],
            'bank_name' => [Rule::excludeIf(fn () => ! $this->usesPaymentMethod('check')), Rule::requiredIf(fn () => $this->usesPaymentMethod('check')), 'nullable', 'string', 'max:150'],
            'check_date' => [Rule::excludeIf(fn () => ! $this->usesPaymentMethod('check')), Rule::requiredIf(fn () => $this->usesPaymentMethod('check')), 'nullable', 'date_format:Y-m-d'],
            'check_photo' => [Rule::excludeIf(fn () => ! $this->usesPaymentMethod('check')), 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'check_supporting_document' => [Rule::excludeIf(fn () => ! $this->usesPaymentMethod('check')), 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'registered_bank_account' => [
                Rule::excludeIf(fn () => ! $this->usesPaymentMethod('bank_transfer')),
                Rule::requiredIf(fn () => $this->usesPaymentMethod('bank_transfer')),
                'nullable', 'string', Rule::in(config('bank_reconciliation.bank_accounts', [])),
            ],
            'bank_deposit_date' => [Rule::excludeIf(fn () => ! $this->usesPaymentMethod('bank_transfer')), Rule::requiredIf(fn () => $this->usesPaymentMethod('bank_transfer')), 'nullable', 'date_format:Y-m-d'],
            'reference_number' => [
                Rule::requiredIf(fn () => $this->requiresExternalReference()),
                'nullable',
                'string',
                'max:100',
                WorkspaceValidationRules::unique('contributions', 'reference_number')->where(fn ($query) => $query->where('payment_method', $this->input('payment_method'))),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'evidence' => ['nullable', 'array', 'max:5'],
            'evidence.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'bank_transfer_proof' => [Rule::excludeIf(fn () => ! $this->usesPaymentMethod('bank_transfer')), Rule::requiredIf(fn () => $this->usesPaymentMethod('bank_transfer')), 'array', 'min:1', 'max:5'],
            'bank_transfer_proof.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'official_receipt_document' => [Rule::requiredIf(fn () => $this->input('donation_type') === 'cash'), 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'deed_of_donation' => [Rule::requiredIf(fn () => $this->requiresAdditionalDocuments()), 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'certificate_of_acceptance' => [Rule::requiredIf(fn () => $this->requiresCertificateOfAcceptance()), 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'donation_item_list' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'deed_of_donation_acceptance' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'par_ics_acknowledgement' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'certificate_requested' => ['boolean'],
            'donor_tin' => ['nullable', 'string', 'max:30'],
            'items' => $isInKind ? ['required', 'array', 'min:1'] : ['array'],
            'items.*.name' => ['required_if:donation_type,in_kind', 'string', 'max:255'],
            'items.*.category' => ['required_if:donation_type,in_kind', Rule::in(array_merge(
                InventoryCategory::query()->active()->pluck('key')->all(),
                $this->activeContributionCategoryAliases(),
            ))],
            'items.*.category_description' => ['required_if:items.*.category,others', 'nullable', 'string', 'max:255'],
            'items.*.subcategory' => ['nullable', 'string', 'max:100'],
            'items.*.product_description' => ['nullable', 'string', 'max:1000'],
            'items.*.quantity' => ['required_if:donation_type,in_kind', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'items.*.unit' => ['required_if:donation_type,in_kind', Rule::in($this->inventoryUnitKeys())],
            'items.*.base_unit' => ['required_if:donation_type,in_kind', Rule::in($this->inventoryUnitKeys())],
            'items.*.conversion_factor' => ['required_if:donation_type,in_kind', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999999.9999'],
            'items.*.equivalent_quantity' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:999999999.9999'],
            'items.*.condition' => ['required_if:donation_type,in_kind', Rule::in(array_keys(config('donations.item_conditions')))],
            'items.*.expiration_date' => ['nullable', 'date_format:Y-m-d'],
            'items.*.brand' => ['nullable', 'string', 'max:150'],
            'items.*.model' => ['nullable', 'string', 'max:150'],
            'items.*.serial_number' => ['nullable', 'string', 'max:150'],
            'items.*.estimated_value' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'items.*.estimated_unit_value' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'official_receipt_number.required' => 'Enter the Official Receipt Number before saving this cash donation.',
            'official_receipt_document.required' => 'Upload the Official Receipt before saving this cash donation.',
            'check_number.required' => 'Enter the check number for this check donation.',
            'bank_name.required' => 'Enter the issuing bank for this check donation.',
            'check_date.required' => 'Enter the date printed on the check.',
            'registered_bank_account.required' => 'Select the barangay bank account that received this transfer.',
            'registered_bank_account.in' => 'Select a bank account from the approved barangay account list.',
            'bank_deposit_date.required' => 'Enter the actual date the bank received this deposit.',
            'bank_transfer_proof.required' => 'Upload a deposit slip or transfer proof for this bank transfer.',
            'bank_transfer_proof.min' => 'Upload a deposit slip or transfer proof for this bank transfer.',
            'certificate_of_acceptance.required' => 'Upload the Certificate of Acceptance for cash donations of PHP 5,000 or more.',
            'deed_of_donation.required' => 'Upload the Deed of Donation for identified cash donations of PHP 5,000 or more.',
            'items.*.category.in' => 'Select an active parent category from the inventory classification list.',
            'items.*.unit.in' => 'Select an active inventory unit of measurement.',
            'items.*.base_unit.in' => 'Select an active base unit for the inventory conversion.',
            'items.*.conversion_factor.gt' => 'Enter a conversion factor greater than zero for each donated item.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->input('donation_type') !== 'in_kind') {
                return;
            }

            $dimensions = config('inventory.unit_dimensions', []);
            foreach ((array) $this->input('items', []) as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $categoryKey = config("inventory.contribution_category_map.{$item['category']}") ?? $item['category'];
                if (filled($item['subcategory'] ?? null)) {
                    $subcategoryExists = InventorySubcategory::query()
                        ->active()
                        ->where('key', $item['subcategory'])
                        ->whereHas('category', fn ($query) => $query->where('key', $categoryKey)->active())
                        ->exists();
                    if (! $subcategoryExists) {
                        $validator->errors()->add("items.{$index}.subcategory", 'Choose a subcategory that belongs to the selected parent category.');
                    }
                }

                $sourceDimension = $dimensions[$item['unit'] ?? ''] ?? 'package';
                $baseDimension = $dimensions[$item['base_unit'] ?? ''] ?? 'package';
                if ($sourceDimension !== 'package' && $baseDimension !== 'package' && $sourceDimension !== $baseDimension) {
                    $validator->errors()->add("items.{$index}.base_unit", 'Choose a base unit compatible with the received unit.');
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $donationType = $this->nullableLower($this->scalarInput('donation_type'));

        $items = $donationType === 'in_kind'
            ? collect($this->input('items', []))
                ->map(function ($item, $index) {
                    $item = is_array($item) ? $item : [];

                    foreach (['name', 'category', 'category_description', 'subcategory', 'product_description', 'quantity', 'unit', 'base_unit', 'conversion_factor', 'condition', 'expiration_date', 'brand', 'model', 'serial_number', 'estimated_value', 'estimated_unit_value', 'notes'] as $key) {
                        $item[$key] = $this->scalarValue(Arr::get($item, $key), "items.{$index}.{$key}");
                    }

                    $quantity = $this->nullableValue(Arr::get($item, 'quantity'));
                    $unitValue = $this->nullableValue(Arr::get($item, 'estimated_unit_value'));
                    $conversionFactor = $this->nullableValue(Arr::get($item, 'conversion_factor')) ?? '1';
                    $baseUnit = $this->nullableLower(Arr::get($item, 'base_unit'))
                        ?? $this->nullableLower(Arr::get($item, 'unit'));
                    $estimatedTotal = $this->nullableValue(Arr::get($item, 'estimated_value'));
                    if (is_numeric($quantity) && is_numeric($unitValue)) {
                        $estimatedTotal = number_format((float) $quantity * (float) $unitValue, 2, '.', '');
                    }
                    $equivalentQuantity = is_numeric($quantity) && is_numeric($conversionFactor)
                        ? number_format((float) $quantity * (float) $conversionFactor, 4, '.', '')
                        : null;

                    return [
                        'name' => $this->nullableValue(Arr::get($item, 'name')),
                        'category' => $this->nullableLower(Arr::get($item, 'category')),
                        'category_description' => $this->nullableValue(Arr::get($item, 'category_description')),
                        'subcategory' => $this->nullableLower(Arr::get($item, 'subcategory')),
                        'product_description' => $this->nullableValue(Arr::get($item, 'product_description')),
                        'quantity' => $quantity,
                        'unit' => $this->nullableLower(Arr::get($item, 'unit')),
                        'base_unit' => $baseUnit,
                        'conversion_factor' => $conversionFactor,
                        'equivalent_quantity' => $equivalentQuantity,
                        'condition' => $this->nullableLower(Arr::get($item, 'condition')),
                        'expiration_date' => $this->nullableValue(Arr::get($item, 'expiration_date')),
                        'brand' => $this->nullableValue(Arr::get($item, 'brand')),
                        'model' => $this->nullableValue(Arr::get($item, 'model')),
                        'serial_number' => $this->nullableValue(Arr::get($item, 'serial_number')),
                        'estimated_value' => $estimatedTotal,
                        'estimated_unit_value' => $unitValue,
                        'notes' => $this->nullableValue(Arr::get($item, 'notes')),
                    ];
                })
                ->filter(fn ($item) => collect($item)->filter(fn ($value) => $value !== null)->isNotEmpty())
                ->values()
                ->all()
            : [];

        $this->scalarInput('certificate_requested');

        $this->merge([
            'donation_type' => $donationType,
            'amount' => $this->nullableValue($this->scalarInput('amount')),
            'donor_id' => $this->nullableValue($this->scalarInput('donor_id')),
            'payment_method' => $this->nullableLower($this->scalarInput('payment_method')),
            'instrument_type' => $this->nullableLower($this->scalarInput('instrument_type')),
            'payment_method_name' => $this->nullableValue($this->scalarInput('payment_method_name')),
            'official_receipt_number' => $this->nullableValue($this->scalarInput('official_receipt_number')),
            'check_number' => $this->nullableValue($this->scalarInput('check_number')),
            'bank_name' => $this->nullableValue($this->scalarInput('bank_name')),
            'check_date' => $this->nullableValue($this->scalarInput('check_date')),
            'maturity_date' => $this->nullableValue($this->scalarInput('maturity_date')),
            'registered_bank_account' => $this->nullableValue($this->scalarInput('registered_bank_account')),
            'bank_deposit_date' => $this->nullableValue($this->scalarInput('bank_deposit_date')),
            'reference_number' => $this->nullableValue($this->scalarInput('reference_number')),
            'notes' => $this->nullableValue($this->scalarInput('notes')),
            'items' => $items,
            'certificate_requested' => $this->boolean('certificate_requested'),
            'donor_tin' => $this->nullableValue($this->scalarInput('donor_tin')),
        ]);
    }

    private function requiresExternalReference(): bool
    {
        if ($this->input('donation_type') !== 'cash') {
            return false;
        }

        if (in_array($this->input('payment_method'), ['bank_transfer', 'gcash', 'maya'], true)) {
            return true;
        }

        // Preserve validation compatibility for older direct check submissions,
        // while new check donations use check_number and bank_name instead.
        return $this->input('payment_method') === 'check'
            && blank($this->input('check_number'))
            && blank($this->input('bank_name'));
    }

    private function usesPaymentMethod(string $method): bool
    {
        return $this->input('donation_type') === 'cash'
            && $this->input('payment_method') === $method;
    }

    private function requiresAdditionalDocuments(): bool
    {
        return $this->input('donation_type') === 'cash'
            && (float) $this->input('amount', 0) >= 5000
            && filled($this->input('donor_id'));
    }

    private function requiresCertificateOfAcceptance(): bool
    {
        return $this->input('donation_type') === 'cash'
            && (float) $this->input('amount', 0) >= 5000;
    }

    private function inventoryUnitKeys(): array
    {
        return InventoryUnit::query()->active()->pluck('key')->all();
    }

    private function activeContributionCategoryAliases(): array
    {
        $active = InventoryCategory::query()->active()->pluck('key')->all();

        return collect(config('inventory.contribution_category_map', []))
            ->filter(fn (string $target): bool => in_array($target, $active, true))
            ->keys()
            ->all();
    }

    private function nullableValue(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function nullableLower(mixed $value): ?string
    {
        $value = $this->nullableValue($value);

        return $value ? Str::lower($value) : null;
    }
}
