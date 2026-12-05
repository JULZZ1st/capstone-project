<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\Concerns\ReadsScalarInput;
use App\Models\InventoryCategory;
use App\Models\InventoryUnit;
use App\Models\InventorySubcategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInventoryItemRequest extends FormRequest
{
    use ReadsScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('inventoryItem')) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'brand_name' => ['nullable', 'string', 'max:255'],
            'classification' => ['sometimes', 'required', Rule::in(['returnable', 'non_returnable'])],
            'base_unit_factor' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:999999999'],
            'base_unit' => ['sometimes', 'required', Rule::in(array_keys(InventoryUnit::options()))],
            'category' => ['required', Rule::in([...array_keys(InventoryCategory::options()), $this->route('inventoryItem')->category, '__other__'])],
            'custom_category' => ['required_if:category,__other__', 'nullable', 'string', 'max:255'],
            'subcategory_selection' => ['nullable', 'string', 'max:100'],
            'custom_subcategory' => ['required_if:subcategory_selection,__other__', 'nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'unit' => ['required', Rule::in([...array_keys(InventoryUnit::options()), $this->route('inventoryItem')->unit])],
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
            $item = $this->route('inventoryItem');
            if ($item->stockMovements()->exists()
                && ((($this->exists('classification')) && $this->input('classification') !== ($item->classification ?? 'non_returnable'))
                    || ($this->exists('base_unit_factor') && (float) $this->input('base_unit_factor') !== (float) ($item->base_unit_factor ?? 1))
                    || ($this->exists('base_unit') && $this->input('base_unit') !== ($item->base_unit ?? $item->unit)))) {
                $validator->errors()->add('classification', 'Classification and packaging conversion are locked after movement history exists.');
            }

            $subcategoryKey = $this->input('subcategory_selection');

            if (blank($subcategoryKey) || $subcategoryKey === '__other__') {
                return;
            }

            $categoryKey = $this->input('category');

            if ($categoryKey === '__other__') {
                return;
            }

            $validSubcategory = InventorySubcategory::query()
                ->where('key', $subcategoryKey)
                ->whereHas('category', fn ($query) => $query->where('key', $categoryKey))
                ->where(fn ($query) => $query->where('is_active', true)
                    ->orWhere('id', $this->route('inventoryItem')->inventory_subcategory_id))
                ->exists();

            if (! $validSubcategory) {
                $validator->errors()->add('subcategory_selection', 'The selected subcategory is invalid for the selected category.');
            }
        });
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'brand_name', 'base_unit', 'description', 'estimated_unit_value', 'expires_at', 'batch_number', 'storage_location', 'notes', 'subcategory_selection', 'custom_category', 'custom_subcategory'] as $key) {
            if ($this->exists($key)) {
                $this->merge([$key => $this->nullableTrim($key)]);
            }
        }

        foreach (['category', 'unit', 'status', 'classification'] as $key) {
            if ($this->exists($key)) {
                $this->merge([$key => $this->nullableLower($key)]);
            }
        }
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
