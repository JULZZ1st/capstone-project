<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\Concerns\ReadsScalarInput;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InventoryIndexRequest extends FormRequest
{
    use ReadsScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', InventoryItem::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', Rule::in(array_keys(InventoryCategory::options()))],
            'status' => ['nullable', Rule::in(array_keys(config('inventory.item_statuses')))],
            'stock_status' => ['nullable', Rule::in(['low_stock', 'out_of_stock'])],
            'classification' => ['nullable', Rule::in(['returnable', 'non_returnable'])],
            'storage_location' => ['nullable', 'string', 'max:255'],
            'subcategory_id' => ['nullable', 'integer', 'exists:inventory_subcategories,id'],
            'sort' => ['nullable', Rule::in(['updated_desc', 'updated_asc'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'search' => $this->nullableTrim('search'),
            'category' => $this->nullableLower('category'),
            'status' => $this->nullableLower('status'),
            'stock_status' => $this->nullableLower('stock_status'),
            'classification' => $this->nullableLower('classification'),
            'storage_location' => $this->nullableTrim('storage_location'),
            'subcategory_id' => $this->nullableTrim('subcategory_id'),
            'sort' => $this->nullableLower('sort'),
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
