@extends('layouts.app')
@section('title', 'Stock-Out')
@section('page-title', 'Release Inventory')
@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <p class="text-sm text-slate-600">Record a release for an assistance activity or program. Recipient names are optional; record a responsible party for returnable items.</p>
    @if($errors->any())<x-alert type="error" class="mb-4">Please correct the release details.</x-alert>@endif
    <form method="POST" action="{{ route('inventory.stock-out.store', ['inventoryItem' => old('inventory_item_id') ?: 'select']) }}" id="stock-out-form" class="space-y-5 rounded-xl border border-slate-200 bg-white p-6">
        @csrf
        <input type="hidden" name="movement_type" value="stock_out">
        <div><x-form.label for="inventory_item_id">Item</x-form.label><select id="inventory_item_id" name="inventory_item_id" class="mt-1 block h-11 w-full rounded-lg border-slate-300" required><option value="">Select item</option>@foreach($items as $item)<option value="{{ $item->id }}" data-classification="{{ $item->classification ?? 'non_returnable' }}" @selected(old('inventory_item_id') == $item->id)>{{ $item->sku }} · {{ $item->name }} · Available {{ number_format((float)$item->current_quantity / max((float)($item->base_unit_factor ?? 1),0.0001),2) }} {{ $item->unit }}</option>@endforeach</select><x-form.error name="inventory_item_id" /></div>
        <div class="grid gap-4 md:grid-cols-2"><div><x-form.label for="quantity">Quantity</x-form.label><input id="quantity" name="quantity" required type="number" min="0.01" step="0.01" value="{{ old('quantity') }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300"><x-form.error name="quantity" /></div><div><x-form.label for="reason">Purpose</x-form.label><select id="reason" name="reason" required class="mt-1 block h-11 w-full rounded-lg border-slate-300">@foreach(config('inventory.adjustment_reasons') as $key=>$label)<option value="{{ $key }}" @selected(old('reason')===$key)>{{ $label }}</option>@endforeach</select><x-form.error name="reason" /></div></div>
        <div id="returnable-fields" class="hidden grid gap-4 rounded-lg bg-amber-50 p-4 md:grid-cols-2"><div><x-form.label for="responsible_party">Responsible person / office / activity</x-form.label><input id="responsible_party" name="responsible_party" value="{{ old('responsible_party') }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300"></div><div><x-form.label for="expected_return_at">Expected return date</x-form.label><input id="expected_return_at" type="date" name="expected_return_at" value="{{ old('expected_return_at') }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300"></div></div>
        <div><x-form.label for="reference_number">Reference / supporting document number (optional)</x-form.label><input id="reference_number" name="reference_number" value="{{ old('reference_number') }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300"></div>
        <div><x-form.label for="remarks">Purpose details</x-form.label><textarea id="remarks" name="remarks" rows="3" class="mt-1 block w-full rounded-lg border-slate-300">{{ old('remarks') }}</textarea><x-form.error name="remarks" /></div>
        <div class="flex justify-end gap-3"><a href="{{ route('inventory.index') }}" class="ui-button ui-button--secondary w-auto">Cancel</a><button class="ui-button w-auto" onclick="return confirm('Confirm this inventory release?')">Confirm Release</button></div>
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('stock-out-form');
  const selector = document.getElementById('inventory_item_id');
  const fields = document.getElementById('returnable-fields');
  const actionBase = @json(route('inventory.stock-out.store', ['inventoryItem' => '__ITEM__']));
  const update = () => { const selected = selector.selectedOptions[0]; const isReturnable = selected?.dataset.classification === 'returnable'; fields.classList.toggle('hidden', !isReturnable); document.getElementById('responsible_party').required = isReturnable; document.getElementById('expected_return_at').required = isReturnable; if (selected?.value) form.action = actionBase.replace('__ITEM__', selected.value); };
  selector.addEventListener('change', update); update();
});
</script>
@endsection
