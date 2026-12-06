@extends('layouts.app')
@section('title', 'Inventory Movement History')
@section('page-title', 'Inventory Movement History')
@section('content')
<div class="space-y-5">
    <form method="GET" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 md:grid-cols-3 xl:grid-cols-7">
        <input name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Item, SKU, reference or purpose" class="rounded-lg border-slate-300 text-sm">
        <select name="type" class="rounded-lg border-slate-300 text-sm"><option value="">All movement types</option>@foreach(['stock_in'=>'Stock-In','stock_out'=>'Stock-Out','return'=>'Return','adjustment'=>'Adjustment'] as $key=>$label)<option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $label }}</option>@endforeach</select>
        <select name="category" class="rounded-lg border-slate-300 text-sm"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->key }}" @selected(($filters['category'] ?? '') === $category->key)>{{ $category->label }}</option>@endforeach</select>
        <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="rounded-lg border-slate-300 text-sm" aria-label="From date">
        <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="rounded-lg border-slate-300 text-sm" aria-label="To date">
        <button class="ui-button w-auto">Filter</button>
    </form>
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
                    <td class="px-4 py-3">{{ $movement->reason }}<div class="text-xs text-slate-500">{{ $movement->batch_number }}</div></td>
                    <td class="px-4 py-3">{{ ($movement->processed_at ?? $movement->created_at)?->format('M j, Y H:i') }}<div class="text-xs text-slate-500">{{ $movement->creator?->name ?? trim(($movement->creator?->first_name ?? '').' '.($movement->creator?->last_name ?? '')) }}</div></td>
                    <td class="px-4 py-3">
                        @if($movement->movement_type === 'stock_out' && $movement->expected_return_at)
                            <div>{{ $movement->responsible_party }}</div>
                            <div class="text-xs text-slate-500">Due {{ $movement->expected_return_at->format('M j, Y') }} · Returned {{ number_format((float)$movement->returned_quantity,2) }} · Outstanding {{ number_format((float)$movement->quantity - (float)$movement->returned_quantity,2) }}</div>
                            @if((float)$movement->quantity > (float)$movement->returned_quantity)
                                <form method="POST" action="{{ route('inventory.returns.store', [$movement->inventoryItem, $movement]) }}" class="mt-2 flex flex-wrap gap-1">@csrf
                                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                    <input required type="number" min="0.01" max="{{ (float)$movement->quantity - (float)$movement->returned_quantity }}" step="0.01" name="quantity" placeholder="Qty" class="w-20 rounded border-slate-300 text-xs">
                                    <input required type="date" name="returned_at" value="{{ today()->toDateString() }}" class="rounded border-slate-300 text-xs">
                                    <button class="rounded bg-emerald-700 px-2 py-1 text-xs font-semibold text-white">Record return</button>
                                </form>
                            @endif
                        @else — @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">No inventory movements match these filters.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $movements->links() }}
</div>
@endsection
