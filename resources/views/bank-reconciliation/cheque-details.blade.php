@extends('layouts.app')

@section('title', 'Cheque Details | '.config('dashboard.barangay_name'))
@section('page-title', 'Cheque Details')
@section('page-subtitle', 'Read-only cheque and PDC source record with audited status history.')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        <a href="{{ route('bank-reconciliation.cheques') }}" class="inline-flex h-10 items-center gap-2 rounded-md border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:border-slate-400 hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2"><span aria-hidden="true">←</span> Back to Bank Transactions</a>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <header class="border-b border-slate-100 px-5 py-4 sm:px-6">
                <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">{{ $direction }} Cheque</p>
                <h2 class="mt-1 text-xl font-bold text-slate-950">{{ $chequeNumber }}</h2>
                <p class="mt-1 text-sm text-slate-600">Read-only source record and status evidence.</p>
            </header>
            <div class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
                <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Direction</p><p class="mt-1 text-sm font-semibold text-slate-950">{{ $direction }}</p></div>
                <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Cheque Number</p><p class="mt-1 text-sm font-semibold text-slate-950">{{ $chequeNumber }}</p></div>
                <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Amount</p><p class="mt-1 text-sm font-semibold text-slate-950">₱{{ number_format($amount, 2) }}</p></div>
                <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Date</p><p class="mt-1 text-sm font-semibold text-slate-950">{{ $date ?: '—' }}</p></div>
                <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Instrument Type</p><p class="mt-1 text-sm font-semibold text-slate-950">{{ $instrumentLabel }}</p></div>
                <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Maturity Date</p><p class="mt-1 text-sm font-semibold text-slate-950">{{ $maturityDate ?: 'Not recorded' }}</p></div>
                <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Current Status</p><p class="mt-1 inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-800">{{ $status }}</p></div>
                <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Linked Record</p><a href="{{ $linkedUrl }}" class="mt-1 inline-block text-sm font-semibold text-blue-700 hover:text-blue-900">{{ $linkedLabel }}</a></div>
                @if ($direction === 'Incoming')
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Cashbook Posting</p><p class="mt-1 text-sm font-semibold {{ $cashbookPostingStatus === 'Posted to Cashbook' ? 'text-emerald-700' : 'text-amber-700' }}">{{ $cashbookPostingStatus }}</p></div>
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Financial Reference</p><p class="mt-1 text-sm font-semibold text-slate-950">{{ $cashbookReference ?: 'Not posted' }}</p>@if($cashbookAccount)<p class="mt-0.5 text-xs text-slate-500">{{ $cashbookAccount }}</p>@endif</div>
                @endif
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <header class="border-b border-slate-100 px-5 py-4 sm:px-6"><h2 class="text-lg font-bold text-slate-950">Supporting Document</h2><p class="mt-1 text-sm text-slate-600">Status evidence retained with the source record.</p></header>
            <div class="p-5 sm:p-6">@if($document)<div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3"><div><p class="text-sm font-semibold text-slate-900">{{ $document['name'] }}</p><p class="mt-1 text-xs text-slate-500">{{ $document['mime'] ?: 'Document' }}</p></div><div class="flex gap-2"><a href="{{ $document['preview'] }}" target="_blank" rel="noopener" class="ui-button ui-button--secondary">Preview</a><a href="{{ $document['download'] }}" class="ui-button ui-button--primary">Download</a></div></div>@else<p class="text-sm text-slate-500">No cheque status supporting document is attached to this source record.</p>@endif</div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <header class="border-b border-slate-100 px-5 py-4 sm:px-6"><h2 class="text-lg font-bold text-slate-950">Status Transition History</h2><p class="mt-1 text-sm text-slate-600">Recorded changes from the existing security audit trail.</p></header>
            <div class="overflow-x-auto"><table class="min-w-[56rem] w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Previous</th><th class="px-4 py-3">New</th><th class="px-4 py-3">Updated By</th><th class="px-4 py-3">Status Date</th><th class="px-4 py-3">Supporting Reference</th><th class="px-4 py-3">Explanation</th></tr></thead><tbody>@forelse($events as $event)<tr class="border-t border-slate-100 align-top"><td class="px-4 py-3">{{ data_get($event->metadata, 'from', '—') }}</td><td class="px-4 py-3 font-semibold">{{ data_get($event->metadata, 'to', '—') }}</td><td class="px-4 py-3">{{ $event->actor?->name ?: '—' }}<span class="block text-xs text-slate-500">{{ $event->occurred_at?->format('Y-m-d H:i') }}</span></td><td class="px-4 py-3">{{ data_get($event->metadata, 'status_date', 'Not recorded') }}</td><td class="px-4 py-3">{{ data_get($event->metadata, 'reference', '—') }}</td><td class="max-w-sm whitespace-normal px-4 py-3 text-slate-600">{{ data_get($event->metadata, 'explanation', '—') }}</td></tr>@empty<tr><td colspan="6" class="px-4 py-8 text-center text-sm text-slate-500">No recorded status transitions are available for this cheque.</td></tr>@endforelse</tbody></table></div>
        </section>
    </div>
@endsection
