@extends('layouts.app')

@section('title', 'Stock-Out')
@section('page-title', 'Release Inventory')

@section('content')
@php
    $oldLines = old('items');
    $stockOutLines = is_array($oldLines) && count($oldLines) > 0
        ? $oldLines
        : [['inventory_item_id' => '', 'quantity' => '']];
    $nextStockOutLineIndex = max(array_map('intval', array_keys($stockOutLines))) + 1;
@endphp

<div class="mx-auto max-w-4xl space-y-5">
    <p class="text-sm text-slate-600">
        Record one release for multiple items for an assistance activity or program. Recipient names are optional;
        returnable items require a responsible party and expected return date.
    </p>

    @if($errors->any())
        <x-alert type="error" class="mb-4">
            Please correct the release details.
            <ul class="mt-2 list-inside list-disc text-sm">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    @if(session('success'))
        <x-alert type="success" class="mb-4">{{ session('success') }}</x-alert>
    @endif

    <form method="POST" action="{{ route('inventory.stock-out.bulk.store') }}" id="stock-out-form" class="space-y-5 rounded-xl border border-slate-200 bg-white p-6">
        @csrf

        <section class="space-y-3" aria-labelledby="stock-out-items-title">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="stock-out-items-title" class="text-base font-semibold text-slate-900">Items to release</h2>
                    <p class="mt-1 text-xs text-slate-500">Add each item once and enter its release quantity.</p>
                </div>
                <button type="button" id="add-stock-out-line" class="ui-button ui-button--secondary w-auto">Add another item</button>
            </div>

            <div id="stock-out-lines" data-next-index="{{ $nextStockOutLineIndex }}" class="space-y-3">
                @foreach($stockOutLines as $index => $line)
                    <div class="stock-out-line grid gap-3 rounded-lg border border-slate-200 bg-slate-50/60 p-3 md:grid-cols-[minmax(0,1fr)_12rem_auto] md:items-end">
                        <div>
                            <x-form.label for="inventory_item_id_{{ $index }}">Inventory Item</x-form.label>
                            <select id="inventory_item_id_{{ $index }}" name="items[{{ $index }}][inventory_item_id]" class="stock-out-item mt-1 block h-11 w-full rounded-lg border-slate-300" required>
                                <option value="">Select inventory item</option>
                                @foreach($items as $item)
                                    <option value="{{ $item->id }}" data-classification="{{ $item->classification ?? 'non_returnable' }}" @selected((string) ($line['inventory_item_id'] ?? '') === (string) $item->id)>
                                        {{ $item->sku }} · {{ $item->name }} · Available {{ number_format((float) $item->current_quantity / max((float) ($item->base_unit_factor ?? 1), 0.0001), 2) }} {{ $item->unit }}
                                    </option>
                                @endforeach
                            </select>
                            <x-form.error :name="'items.'.$index.'.inventory_item_id'" />
                        </div>
                        <div>
                            <x-form.label for="quantity_{{ $index }}">Quantity</x-form.label>
                            <input id="quantity_{{ $index }}" name="items[{{ $index }}][quantity]" type="number" min="0.01" max="999999.99" step="0.01" value="{{ $line['quantity'] ?? '' }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300" placeholder="Enter quantity" required>
                            <x-form.error :name="'items.'.$index.'.quantity'" />
                        </div>
                        <button type="button" class="remove-stock-out-line ui-button ui-button--secondary w-full md:w-auto" aria-label="Remove item {{ $loop->iteration }}">Remove</button>
                    </div>
                @endforeach
            </div>
        </section>

        <template id="stock-out-line-template">
            <div class="stock-out-line grid gap-3 rounded-lg border border-slate-200 bg-slate-50/60 p-3 md:grid-cols-[minmax(0,1fr)_12rem_auto] md:items-end">
                <div>
                    <label for="inventory_item_id___INDEX__" class="block text-sm font-medium text-slate-700">Inventory Item</label>
                    <select id="inventory_item_id___INDEX__" name="items[__INDEX__][inventory_item_id]" class="stock-out-item mt-1 block h-11 w-full rounded-lg border-slate-300" required>
                        <option value="">Select inventory item</option>
                        @foreach($items as $item)
                            <option value="{{ $item->id }}" data-classification="{{ $item->classification ?? 'non_returnable' }}">{{ $item->sku }} · {{ $item->name }} · Available {{ number_format((float) $item->current_quantity / max((float) ($item->base_unit_factor ?? 1), 0.0001), 2) }} {{ $item->unit }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="quantity___INDEX__" class="block text-sm font-medium text-slate-700">Quantity</label>
                    <input id="quantity___INDEX__" name="items[__INDEX__][quantity]" type="number" min="0.01" max="999999.99" step="0.01" class="mt-1 block h-11 w-full rounded-lg border-slate-300" placeholder="Enter quantity" required>
                </div>
                <button type="button" class="remove-stock-out-line ui-button ui-button--secondary w-full md:w-auto" aria-label="Remove item">Remove</button>
            </div>
        </template>

        <section class="grid gap-4 border-t border-slate-100 pt-5 md:grid-cols-2" aria-label="Release details">
            <div>
                <x-form.label for="reason">Purpose</x-form.label>
                <select id="reason" name="reason" required class="mt-1 block h-11 w-full rounded-lg border-slate-300">
                    <option value="">Select purpose</option>
                    @foreach(config('inventory.adjustment_reasons') as $key => $label)
                        <option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <x-form.error name="reason" />
            </div>

            <div>
                <x-form.label for="reference_number">Reference / Supporting Document Number (Optional)</x-form.label>
                <input id="reference_number" name="reference_number" value="{{ old('reference_number') }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300" placeholder="Enter reference number if available">
                <x-form.error name="reference_number" />
            </div>

            <div id="returnable-fields" class="hidden grid gap-4 rounded-lg border border-amber-200 bg-amber-50 p-4 md:col-span-2 md:grid-cols-2">
                <div>
                    <x-form.label for="responsible_party">Responsible Person / Office / Activity</x-form.label>
                    <input id="responsible_party" name="responsible_party" value="{{ old('responsible_party') }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300" placeholder="Enter responsible person or office">
                    <x-form.error name="responsible_party" />
                </div>
                <div>
                    <x-form.label for="expected_return_at">Expected Return Date</x-form.label>
                    <input id="expected_return_at" type="date" name="expected_return_at" value="{{ old('expected_return_at') }}" min="{{ today()->toDateString() }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300">
                    <x-form.error name="expected_return_at" />
                </div>
                <p class="text-xs text-amber-800 md:col-span-2">At least one selected item is returnable. The responsible party and expected return date will be recorded for each selected item.</p>
            </div>

            <div class="md:col-span-2">
                <x-form.label for="remarks">Purpose Details</x-form.label>
                <textarea id="remarks" name="remarks" rows="3" class="mt-1 block w-full rounded-lg border-slate-300" placeholder="Provide additional details about the inventory release...">{{ old('remarks') }}</textarea>
                <x-form.error name="remarks" />
            </div>
        </section>

        <div class="flex justify-end gap-3 border-t border-slate-100 pt-4">
            <a href="{{ route('inventory.index') }}" class="ui-button ui-button--secondary w-auto">Cancel</a>
            <button type="submit" class="ui-button ui-button--primary w-auto" onclick="return confirm('Confirm this inventory release?')">Confirm Release</button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const lines = document.getElementById('stock-out-lines');
    const template = document.getElementById('stock-out-line-template');
    const addButton = document.getElementById('add-stock-out-line');
    const returnableFields = document.getElementById('returnable-fields');
    const responsibleParty = document.getElementById('responsible_party');
    const expectedReturn = document.getElementById('expected_return_at');

    const updateReturnableFields = () => {
        const hasReturnableItem = [...lines.querySelectorAll('.stock-out-item')].some((select) =>
            select.selectedOptions[0]?.dataset.classification === 'returnable'
        );

        returnableFields.classList.toggle('hidden', !hasReturnableItem);
        responsibleParty.required = hasReturnableItem;
        expectedReturn.required = hasReturnableItem;
    };

    const updateRemoveButtons = () => {
        const buttons = lines.querySelectorAll('.remove-stock-out-line');
        buttons.forEach((button) => {
            button.disabled = buttons.length === 1;
            button.classList.toggle('opacity-50', buttons.length === 1);
            button.classList.toggle('cursor-not-allowed', buttons.length === 1);
        });
    };

    const updateSelectedItems = () => {
        const selects = [...lines.querySelectorAll('.stock-out-item')];
        const chosenIds = selects.map((select) => select.value).filter(Boolean);

        selects.forEach((select) => {
            [...select.options].forEach((option) => {
                option.disabled = option.value !== '' && option.value !== select.value && chosenIds.includes(option.value);
            });
        });
    };

    let nextIndex = Number(lines.dataset.nextIndex || 1);

    addButton.addEventListener('click', () => {
        const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
        lines.insertAdjacentHTML('beforeend', html);
        updateSelectedItems();
        updateRemoveButtons();
    });

    lines.addEventListener('change', (event) => {
        if (event.target.matches('.stock-out-item')) {
            updateReturnableFields();
            updateSelectedItems();
        }
    });

    lines.addEventListener('click', (event) => {
        const removeButton = event.target.closest('.remove-stock-out-line');
        if (!removeButton || lines.querySelectorAll('.stock-out-line').length === 1) return;

        removeButton.closest('.stock-out-line').remove();
        updateReturnableFields();
        updateSelectedItems();
        updateRemoveButtons();
    });

    updateReturnableFields();
    updateSelectedItems();
    updateRemoveButtons();
});
</script>
@endsection
