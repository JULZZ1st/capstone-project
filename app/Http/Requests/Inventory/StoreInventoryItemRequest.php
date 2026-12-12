<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\Concerns\ReadsScalarInput;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventorySubcategory;
use App\Models\InventoryUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventoryItemRequest extends FormRequest
{
    use ReadsScalarInput;

    public function authorize(): bool
    {
        return ($this->user()?->can('create', InventoryItem::class) ?? false)
            && ($this->input('status') !== 'archived' || $this->user()->hasRole('admin'));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'brand_name' => ['nullable', 'string', 'max:255'],
            'classification' => ['required', Rule::in(['returnable', 'non_returnable'])],
            'base_unit_factor' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'base_unit' => ['required', Rule::in(array_keys(InventoryUnit::options()))],
            'category' => ['required', Rule::in([...array_keys(InventoryCategory::options()), '__other__'])],
            'custom_category' => ['required_if:category,__other__', 'nullable', 'string', 'max:255'],
            'subcategory_selection' => ['nullable', 'string', 'max:100'],
            'custom_subcategory' => ['required_if:subcategory_selection,__other__', 'nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'unit' => ['required', Rule::in(array_keys(InventoryUnit::options()))],
            'initial_quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'],
            'minimum_reserve_quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'],
            'estimated_unit_value' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'expires_at' => ['nullable', 'date'],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'storage_location' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(array_keys(config('inventory.item_statuses')))],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $subcategoryKey = $this->input('subcategory_selection');

            if (blank($subcategoryKey) || $subcategoryKey === '__other__') {
                return;
            }

            $categoryKey = $this->input('category');

            if ($categoryKey === '__other__') {
                return;
            }

            $validSubcategory = InventorySubcategory::query()->active()
                ->where('key', $subcategoryKey)
                ->whereHas('category', fn ($query) => $query->where('key', $categoryKey))
                ->exists();

            if (! $validSubcategory) {
                $validator->errors()->add('subcategory_selection', 'The selected subcategory is invalid for the selected category.');
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => $this->nullableTrim('name'),
            'brand_name' => $this->nullableTrim('brand_name'),
            'classification' => $this->nullableLower('classification') ?? 'non_returnable',
            'base_unit_factor' => $this->input('base_unit_factor', 1),
            'base_unit' => $this->nullableTrim('base_unit') ?? $this->nullableLower('unit'),
            'category' => $this->nullableLower('category'),
            'subcategory_selection' => $this->nullableTrim('subcategory_selection'),
            'custom_category' => $this->nullableTrim('custom_category'),
            'custom_subcategory' => $this->nullableTrim('custom_subcategory'),
            'description' => $this->nullableTrim('description'),
            'unit' => $this->nullableLower('unit'),
            'estimated_unit_value' => $this->nullableTrim('estimated_unit_value'),
            'expires_at' => $this->nullableTrim('expires_at'),
            'batch_number' => $this->nullableTrim('batch_number'),
            'storage_location' => $this->nullableTrim('storage_location'),
            'notes' => $this->nullableTrim('notes'),
            'status' => $this->nullableLower('status') ?? config('inventory.defaults.status'),
        ]);
    }

    private function nullableTrim(string $key): ?string
    {
        $value = trim((string) $this->scalarInput($key));

        return $value === '' ? null : $value;
    }

    private function nullableLower(string $key): ?string
    {
        $value = $this->nullableTrim($key);

        return $value ? strtolower($value) : null;
    }
}
