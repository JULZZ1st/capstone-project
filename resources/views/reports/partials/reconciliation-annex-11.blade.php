@php
    $period = $report['period'];
    $money = fn ($value) => $value === null ? '—' : '₱'.number_format((float) $value, 2);
    $statusLabel = $period->isApproved() ? 'Approved & Locked' : ($period->isReadyForReview() ? 'Pending Review' : 'Draft');
    $statusClass = $period->isApproved() ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700';
    $scheduleRows = collect($report['schedule'] ?? []);
    $page = max(1, (int) request('page', 1));
    $perPage = 5;
    $pageCount = max(1, (int) ceil($scheduleRows->count() / $perPage));
    $pageRows = $scheduleRows->forPage($page, $perPage);
    $statusBadge = fn (string $status) => match ($status) {
        'Resolved' => 'bg-emerald-50 text-emerald-700',
        'Accepted' => 'bg-blue-50 text-blue-700',
        'Correction Required' => 'bg-rose-50 text-rose-700',
        default => 'bg-amber-50 text-amber-700',
    };
@endphp
<section class="space-y-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" data-annex11-report>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">COA Annex 11</p>
            <h2 class="text-lg font-bold text-slate-950">Bank Reconciliation Statement</h2>
            <p class="text-sm text-slate-500">{{ $report['barangay']['name'] ?: config('dashboard.barangay_name') }} · {{ $period->period_start?->format('F Y') }}</p>
            <p class="text-xs text-slate-500">{{ $period->bank_account ?: config('bank_reconciliation.bank_accounts.0', 'Bank account not specified') }}</p>
        </div>
        <span class="rounded-full px-3 py-1.5 text-xs font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
    </div>

    <div class="grid gap-3 md:grid-cols-4">
        @foreach ([['Unadjusted Bank Balance', $report['bank_unadjusted']], ['Unadjusted Book Balance', $report['book_unadjusted']], ['Reconciled Balance', $report['bank_adjusted'] ?? $report['book_adjusted']], ['Reconciliation Variance', ($report['bank_adjusted'] !== null && $report['book_adjusted'] !== null) ? $report['bank_adjusted'] - $report['book_adjusted'] : null]] as [$label, $value])
            <div class="rounded-lg border border-slate-200 bg-white p-3">
                <p class="text-xs font-semibold text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-lg font-bold tabular-nums {{ $label === 'Reconciliation Variance' && $value == 0 ? 'text-emerald-600' : 'text-slate-950' }}">{{ $money($value) }}</p>
            </div>
        @endforeach
    </div>

    <div>
        <h3 class="mb-2 text-sm font-bold text-slate-900">Adjusted Balance Breakdown</h3>
        <div class="grid gap-3 lg:grid-cols-2">
            @foreach ([['Bank Balance', $report['breakdown']['bank'], [['Bank Balance', 'unadjusted'], ['Add: Deposits in Transit', 'deposits_in_transit'], ['Less: Outstanding Checks', 'outstanding_checks'], ['Adjusted Bank Balance', 'adjusted']]], ['Book Balance', $report['breakdown']['book'], [['Book Balance', 'unadjusted'], ['Add: Credit Memos', 'credit_memos'], ['Less: Debit Memos', 'debit_memos'], ['Adjusted Book Balance', 'adjusted']]]] as [$title, $values, $lines])
                <div class="rounded-lg border border-slate-200 p-3">
                    <h4 class="text-sm font-semibold text-slate-900">{{ $title }}</h4>
                    <dl class="mt-2 space-y-1 text-xs">
                        @foreach ($lines as [$lineLabel, $key])
                            <div class="flex justify-between gap-3 {{ str_contains($lineLabel, 'Adjusted') ? 'border-t border-slate-100 pt-2 font-bold' : '' }}"><dt class="text-slate-600">{{ $lineLabel }}</dt><dd class="tabular-nums {{ str_contains($lineLabel, 'Less') ? 'text-rose-600' : 'text-slate-900' }}">{{ $key === 'outstanding_checks' || $key === 'debit_memos' ? '−' : '' }}{{ $money($values[$key]) }}</dd></div>
                        @endforeach
                    </dl>
                </div>
            @endforeach
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
        <div><p class="text-sm font-semibold text-slate-900">Reconciliation Variance</p><p class="text-xs text-slate-500">Adjusted Bank Balance minus Adjusted Book Balance</p></div>
        <div class="text-right"><p class="font-bold tabular-nums {{ ($report['bank_adjusted'] !== null && $report['book_adjusted'] !== null && abs($report['bank_adjusted'] - $report['book_adjusted']) < 0.005) ? 'text-emerald-600' : 'text-amber-600' }}">{{ $money(($report['bank_adjusted'] !== null && $report['book_adjusted'] !== null) ? $report['bank_adjusted'] - $report['book_adjusted'] : null) }}</p><p class="text-xs text-slate-500">{{ $report['blocking_discrepancy_count'] }} blocking {{ \Illuminate\Support\Str::plural('item', $report['blocking_discrepancy_count']) }}</p></div>
    </div>

    <div>
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2"><h3 class="text-sm font-bold text-slate-900">Reconciling Items Schedule</h3><span class="text-xs text-slate-500">{{ $scheduleRows->count() }} items</span></div>
        <div class="overflow-x-auto rounded-lg border border-slate-200">
            <table class="min-w-[68rem] w-full text-left text-xs">
                <caption class="sr-only">Annex 11 reconciling items</caption>
                <thead class="bg-slate-50 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="px-3 py-2.5">Date</th><th class="px-3 py-2.5">Reference / Check Number</th><th class="px-3 py-2.5">Reconciling Item Type</th><th class="px-3 py-2.5">Donor / Payee</th><th class="px-3 py-2.5">Explanation</th><th class="px-3 py-2.5 text-right">Amount</th><th class="px-3 py-2.5">Resolution Status</th></tr></thead>
                <tbody>
                    @forelse ($pageRows as $item)
                        <tr class="border-t border-slate-100 align-top hover:bg-slate-50/70"><td class="whitespace-nowrap px-3 py-2.5">{{ optional($item['date'])->format('M d, Y') ?: '—' }}</td><td class="px-3 py-2.5 font-semibold text-slate-900">{{ $item['reference'] ?: '—' }}</td><td class="px-3 py-2.5">{{ $item['type'] }}</td><td class="px-3 py-2.5">{{ $item['party'] ?: '—' }}</td><td class="max-w-[20rem] px-3 py-2.5 text-slate-600">{{ $item['explanation'] ?: '—' }}</td><td class="px-3 py-2.5 text-right font-semibold tabular-nums whitespace-nowrap">{{ $money($item['amount']) }}</td><td class="px-3 py-2.5"><span class="rounded-full px-2 py-1 text-[10px] font-semibold {{ $statusBadge($item['status']) }}">{{ $item['status'] }}</span></td></tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-10 text-center text-slate-500">No reconciling items recorded for this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500"><span>Showing {{ $scheduleRows->count() ? (($page - 1) * $perPage) + 1 : 0 }}–{{ min($page * $perPage, $scheduleRows->count()) }} of {{ $scheduleRows->count() }} items</span><nav class="flex items-center gap-1" aria-label="Reconciling item pages">@if($page > 1)<a class="rounded border border-slate-300 px-2 py-1 hover:bg-slate-50" href="{{ request()->fullUrlWithQuery(['page' => $page - 1]) }}">Previous</a>@endif @for($itemPage = 1; $itemPage <= $pageCount; $itemPage++)<a @class(['rounded border px-2 py-1', 'border-blue-600 bg-blue-600 text-white' => $itemPage === $page, 'border-slate-300 hover:bg-slate-50' => $itemPage !== $page]) href="{{ request()->fullUrlWithQuery(['page' => $itemPage]) }}">{{ $itemPage }}</a>@endfor @if($page < $pageCount)<a class="rounded border border-slate-300 px-2 py-1 hover:bg-slate-50" href="{{ request()->fullUrlWithQuery(['page' => $page + 1]) }}">Next</a>@endif</nav></div>
    </div>

    <div class="border-t border-slate-100 pt-3 text-xs text-slate-500"><span>Prepared By: {{ $report['prepared_by_user'] ?: ($report['prepared_by'] ?: 'Not recorded') }}</span><span class="mx-2">·</span><span>Approved By: {{ $report['approved_by'] ?: 'Not approved' }}{{ $report['approved_at'] ? ' · '.$report['approved_at']->format('M d, Y') : '' }}</span><p class="mt-1">Read-only Annex 11 report preview. Manage reconciliation activities in Bank Transactions.</p></div>
</section>
