<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\Concerns\ReadsScalarInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockAdjustmentRequest extends FormRequest
{
    use ReadsScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->can('adjustStock', $this->route('inventoryItem')) ?? false;
    }

    public function rules(): array
    {
        return [
            'movement_type' => ['required', Rule::in(array_keys(config('inventory.movement_types')))],
            'quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'reason' => ['required', Rule::in(array_keys(config('inventory.adjustment_reasons')))],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'expected_return_at' => ['nullable', 'date', 'after_or_equal:today'],
            'responsible_party' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'movement_type' => $this->nullableLower('movement_type'),
            'reason' => $this->nullableLower('reason'),
            'reference_number' => $this->nullableTrim('reference_number'),
            'remarks' => $this->nullableTrim('remarks'),
            'expected_return_at' => $this->nullableTrim('expected_return_at'),
            'responsible_party' => $this->nullableTrim('responsible_party'),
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
