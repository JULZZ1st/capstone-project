<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\Concerns\ReadsScalarInput;
use App\Models\InventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreBulkStockOutRequest extends FormRequest
{
    use ReadsScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->can('stockOut', InventoryItem::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['required', 'array'],
            'items.*.inventory_item_id' => ['required', 'integer', 'distinct', 'exists:inventory_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'reason' => ['required', Rule::in(array_keys(config('inventory.adjustment_reasons')))],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'expected_return_at' => ['nullable', 'date', 'after_or_equal:today'],
            'responsible_party' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $lines = $this->input('items', []);
            if (! is_array($lines)) {
                return;
            }

            $selectedIds = collect($lines)
                ->pluck('inventory_item_id')
                ->filter(fn ($id) => is_numeric($id))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $activeItems = InventoryItem::query()
                ->active()
                ->whereIn('id', $selectedIds)
                ->get(['id', 'classification']);

            foreach ($lines as $index => $line) {
                $id = is_array($line) ? (int) ($line['inventory_item_id'] ?? 0) : 0;
                if ($id && ! $activeItems->contains('id', $id)) {
                    $validator->errors()->add("items.{$index}.inventory_item_id", 'Select an active inventory item in your workspace.');
                }
            }

            if ($activeItems->contains(fn (InventoryItem $item) => $item->classification === 'returnable')) {
                if (blank($this->input('responsible_party'))) {
                    $validator->errors()->add('responsible_party', 'A responsible party is required when releasing returnable items.');
                }

                if (blank($this->input('expected_return_at'))) {
                    $validator->errors()->add('expected_return_at', 'An expected return date is required when releasing returnable items.');
                }
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reason' => $this->nullableTrim('reason'),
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
}
