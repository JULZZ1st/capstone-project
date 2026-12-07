@extends('layouts.app')
@section('title', 'Inventory Movement History')
@section('page-title', 'Inventory Movement History')
@section('content')
<div class="space-y-5">
    @if ($errors->any())
        <x-alert type="error">{{ $errors->first() }}</x-alert>
    @endif
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <a href="{{ route('inventory.index') }}" class="inline-flex h-10 w-fit items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 shadow-sm transition hover:border-slate-400 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 focus-visible:ring-offset-2">
            <x-icon name="chevron-left" class="h-4 w-4" />
            Back to Inventory
        </a>
        <form method="GET" action="{{ route('inventory.movements') }}" class="flex justify-end">
            <div class="flex items-center gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2 shadow-sm">
                <label for="movement-type" class="text-sm font-medium text-slate-700">Movement Type</label>
                <select id="movement-type" name="type" onchange="this.form.submit()" class="min-w-44 rounded-md border-slate-300 py-1.5 text-sm focus:border-violet-500 focus:ring-violet-500">
                    <option value="" @selected($movementType === '')>All movements</option>
                    <option value="stock_in" @selected($movementType === 'stock_in')>Stock in</option>
                    <option value="stock_out" @selected($movementType === 'stock_out')>Stock out</option>
                </select>
            </div>
        </form>
    </div>
    <section class="grid gap-3 sm:grid-cols-3" aria-label="Inventory stock balances">
        @foreach ([['Total Stock', $totalStock], ['Available Stock', $availableStock], ['Borrowed Stock', $borrowedStock]] as [$label, $value])
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</p>
                <p class="mt-1 text-lg font-bold tabular-nums text-slate-950">{{ number_format((float) $value, 2) }}</p>
            </div>
        @endforeach
    </section>
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-4 py-3">Reference</th><th class="px-4 py-3">Item / SKU</th><th class="px-4 py-3">Movement</th><th class="px-4 py-3">Quantity</th><th class="px-4 py-3">Balance</th><th class="px-4 py-3">Purpose / Source</th><th class="px-4 py-3">Date / Staff</th><th class="px-4 py-3">Return tracking</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($movements as $movement)
                <tr class="align-top">
                    <td class="px-4 py-3 font-mono text-xs">{{ $movement->transaction_reference ?? $movement->reference_number ?? '—' }}</td>
                    <td class="px-4 py-3"><a class="font-medium text-violet-700" href="{{ route('inventory.show', $movement->inventoryItem) }}">{{ $movement->inventoryItem?->name }}</a><div class="text-xs text-slate-500">{{ $movement->inventoryItem?->sku }}</div></td>
                    <td class="px-4 py-3">{{ str_replace('_',' ',ucfirst($movement->movement_type)) }}</td>
                    <td class="px-4 py-3">{{ number_format((float)$movement->quantity,2) }} {{ $movement->inventoryItem?->unit }}</td>
                    <td class="px-4 py-3">{{ number_format((float)$movement->quantity_before,2) }} → {{ number_format((float)$movement->quantity_after,2) }} {{ $movement->inventoryItem?->base_unit ?? $movement->inventoryItem?->unit }}</td>
                    <td class="px-4 py-3">
                        {{ $movement->reason }}
                        @if($movement->movement_type === 'return' && str_starts_with((string) $movement->reason, 'borrowed_return_'))
                            <div class="text-xs font-semibold text-slate-600">Condition: {{ ucfirst(str_replace('borrowed_return_', '', $movement->reason)) }}</div>
                        @endif
                        @if($movement->batch_number)<div class="text-xs text-slate-500">{{ $movement->batch_number }}</div>@endif
                        @if($movement->remarks)<div class="mt-1 max-w-xs whitespace-normal text-xs text-slate-500">{{ $movement->remarks }}</div>@endif
                    </td>
                    <td class="px-4 py-3">{{ ($movement->processed_at ?? $movement->created_at)?->format('M j, Y H:i') }}<div class="text-xs text-slate-500">{{ $movement->creator?->name ?? trim(($movement->creator?->first_name ?? '').' '.($movement->creator?->last_name ?? '')) }}</div></td>
                    <td class="px-4 py-3">
                        @if($movement->movement_type === 'stock_out' && $movement->expected_return_at)
                            <div>{{ $movement->responsible_party }}</div>
                        <div class="text-xs text-slate-500">Due {{ $movement->expected_return_at->format('M j, Y') }} · Returned {{ number_format((float)$movement->returned_quantity,2) }} {{ $movement->inventoryItem?->unit }}</div>
                        <div class="mt-1 text-xs font-semibold text-amber-800">Outstanding borrowed: {{ number_format(max(0, (float)$movement->quantity - (float)$movement->returned_quantity), 2) }} {{ $movement->inventoryItem?->unit }}</div>
                            @if((float)$movement->quantity > (float)$movement->returned_quantity)
                                <form method="POST" action="{{ route('inventory.returns.store', [$movement->inventoryItem, $movement]) }}" class="mt-2 grid min-w-64 gap-2 rounded-lg border border-slate-200 bg-slate-50 p-3">@csrf
                                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                    <label class="text-xs font-medium text-slate-700">Actual quantity returned
                                        <input required type="number" min="0.01" max="{{ max(0, (float)$movement->quantity - (float)$movement->returned_quantity) }}" step="0.01" name="quantity" value="{{ old('quantity') }}" class="mt-1 block h-9 w-full rounded-md border-slate-300 text-sm">
                                    </label>
                                    <label class="text-xs font-medium text-slate-700">Item condition
                                        <select required name="condition" class="mt-1 block h-9 w-full rounded-md border-slate-300 bg-white text-sm">
                                            <option value="">Select condition</option>
                                            <option value="good" @selected(old('condition') === 'good')>Good</option>
                                            <option value="damaged" @selected(old('condition') === 'damaged')>Damaged</option>
                                            <option value="unusable" @selected(old('condition') === 'unusable')>Unusable</option>
                                        </select>
                                    </label>
                                    <p class="text-[11px] leading-4 text-slate-500">Good items return to available stock. Damaged or unusable items reduce total stock. Enter only the quantity physically returned; missing items remain outstanding.</p>
                                    <label class="text-xs font-medium text-slate-700">Return date
                                        <input required type="date" name="returned_at" value="{{ old('returned_at', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="mt-1 block h-9 w-full rounded-md border-slate-300 text-sm">
                                    </label>
                                    <label class="text-xs font-medium text-slate-700">Remarks <span class="font-normal text-slate-500">(condition or missing items)</span>
                                        <textarea name="remarks" rows="2" maxlength="2000" class="mt-1 block w-full rounded-md border-slate-300 text-sm" placeholder="Add details for damaged, unusable, or missing items">{{ old('remarks') }}</textarea>
                                    </label>
                                    <button class="inline-flex h-9 items-center justify-center rounded-lg bg-emerald-700 px-3 text-xs font-semibold text-white transition hover:bg-emerald-800">Record Return</button>
                                </form>
                            @endif
                        @else — @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">No inventory movements have been recorded yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $movements->links() }}
</div>
@endsection
