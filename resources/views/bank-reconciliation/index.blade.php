@extends('layouts.app')
@section('title', 'Bank Transactions | '.config('dashboard.barangay_name'))
@section('page-title', 'Bank Transactions')
@section('page-subtitle', 'Manage bank deposits, withdrawals, cheques, and statement reconciliation.')
@section('content')
<div class="space-y-5" data-bank-transactions-page>
    @include('bank-reconciliation.partials.import-results')
    <nav class="flex overflow-x-auto border-b border-slate-200" aria-label="Bank transaction sections">
        @foreach ([['deposits', 'Deposits & Withdrawals'], ['cheques', 'Cheque & PDC Tracker'], ['reconciliation', 'Bank Statement Reconciliation']] as [$key, $label])
            <button type="button" data-bank-tab="{{ $key }}" class="min-w-max border-b-2 border-transparent px-4 py-3 text-sm font-semibold text-slate-500 transition hover:text-blue-700" aria-selected="false">{{ $label }}</button>
        @endforeach
    </nav>
    <section data-bank-panel="deposits" class="space-y-5">
        <div class="grid gap-3 sm:grid-cols-3">
            @foreach ([['Total Deposits', $bankTransactionTotals['deposits'], 'text-emerald-700', 'deposits'], ['Total Withdrawals', $bankTransactionTotals['withdrawals'], 'text-rose-700', 'withdrawals'], ['Bank Book Balance', $bankTransactionTotals['balance'], 'text-blue-700', 'balance']] as [$label, $amount, $color, $key])
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"><p class="text-xs font-semibold text-slate-500">{{ $label }}</p><p class="mt-2 text-xl font-bold {{ $color }}" data-bank-kpi="{{ $key }}">₱{{ number_format($amount, 2) }}</p></div>
            @endforeach
        </div>
        <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-col gap-3 border-b border-slate-200 p-4 lg:flex-row lg:items-center lg:justify-between"><div class="flex min-w-0 flex-1 flex-wrap gap-2"><label class="sr-only" for="bank-transaction-search">Search transactions</label><input id="bank-transaction-search" data-bank-search type="search" placeholder="Search transactions..." class="h-10 min-w-56 flex-1 rounded-lg border border-slate-300 px-3 text-sm"><select data-bank-period class="h-10 rounded-lg border border-slate-300 px-3 text-sm"><option value="all">All periods</option><option value="this-month">This month</option><option value="last-month">Last month</option>@foreach($bankPeriodOptions as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select><select data-bank-type class="h-10 rounded-lg border border-slate-300 px-3 text-sm"><option value="">All types</option><option value="deposit">Deposits</option><option value="withdrawal">Withdrawals</option></select></div><div class="flex flex-wrap gap-2">@can('prepare', \App\Models\BankReconciliation::class)<a href="{{ route('cashbook.bank-deposits.create') }}" class="ui-button ui-button--secondary">+ Record Deposit</a>@endcan<a href="{{ route('disbursements.index') }}" class="ui-button ui-button--primary">+ Record Withdrawal</a></div></div>
            <div class="overflow-x-auto"><table class="min-w-[54rem] w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Date</th><th class="px-4 py-3">Type</th><th class="px-4 py-3">Reference Number</th><th class="px-4 py-3">Source / Purpose</th><th class="px-4 py-3">Linked Record</th><th class="px-4 py-3 text-right">Amount</th><th class="px-4 py-3">Status</th></tr></thead><tbody>
                @forelse($bankTransactions as $transaction)<tr data-bank-transaction data-kind="{{ strtolower($transaction['type']) === 'withdrawal' ? 'withdrawal' : 'deposit' }}" data-date="{{ $transaction['date'] }}" data-search="{{ $transaction['search'] }}" class="border-t border-slate-100"><td class="px-4 py-3 whitespace-nowrap">{{ $transaction['date'] ?: '—' }}</td><td class="px-4 py-3 font-semibold {{ strtolower($transaction['type']) === 'withdrawal' ? 'text-rose-600' : 'text-emerald-600' }}">{{ $transaction['type'] }}</td><td class="px-4 py-3">{{ $transaction['reference'] }}</td><td class="px-4 py-3">{{ $transaction['purpose'] }}</td><td class="px-4 py-3 text-slate-500">@if($transaction['linkedUrl'] ?? null)<a href="{{ $transaction['linkedUrl'] }}" class="font-semibold text-blue-700 hover:text-blue-900 hover:underline">{{ $transaction['linked'] }}</a>@else{{ $transaction['linked'] ?: '—' }}@endif</td><td class="px-4 py-3 text-right font-semibold whitespace-nowrap">{{ strtolower($transaction['type']) === 'withdrawal' ? '−' : '+' }}₱{{ number_format($transaction['amount'], 2) }}</td><td class="px-4 py-3"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ $transaction['status'] }}</span></td></tr>@empty<tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">No bank transactions recorded yet.</td></tr>@endforelse
            </tbody></table></div>
        </section>
    </section>
    <section data-bank-panel="cheques" class="hidden space-y-5"><div class="rounded-xl border border-blue-100 bg-blue-50/60 p-4 text-sm text-blue-900">Cheque records are sourced from verified incoming donations and released Fund Request payments. Status changes continue through their existing workflows; this tracker does not create Cashbook postings or recognize cash before clearance.</div><section class="rounded-xl border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-200 p-4"><h2 class="font-bold text-slate-950">Incoming and outgoing cheques</h2><p class="mt-1 text-xs text-slate-500">Existing cheque numbers, dates, linked records, and accounting state.</p></div><div class="overflow-x-auto"><table class="min-w-[48rem] w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Direction</th><th class="px-4 py-3">Cheque No.</th><th class="px-4 py-3">Date</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Linked Record</th><th class="px-4 py-3">Status</th></tr></thead><tbody>@forelse($chequeTransactions as $cheque)<tr class="border-t border-slate-100"><td class="px-4 py-3 font-semibold {{ $cheque['direction'] === 'Incoming' ? 'text-emerald-700' : 'text-rose-700' }}">{{ $cheque['direction'] }}</td><td class="px-4 py-3">{{ $cheque['number'] }}</td><td class="px-4 py-3">{{ $cheque['date'] ?: '—' }}</td><td class="px-4 py-3 font-semibold">₱{{ number_format($cheque['amount'], 2) }}</td><td class="px-4 py-3 text-slate-600">{{ $cheque['linked'] }}</td><td class="px-4 py-3"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ $cheque['status'] }}</span></td></tr>@empty<tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No cheque records found.</td></tr>@endforelse</tbody></table></div></section><p class="text-xs text-slate-500">Supported existing states: Received, Deposited, Pending Clearance, Cleared, Bounced, and Cancelled where the source record provides them. The current schema has no standalone PDC register or status-transition service, so no unsupported PDC lifecycle was added.</p></section>
        <section data-bank-panel="reconciliation" class="hidden space-y-5"><div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"><div><h2 class="text-lg font-bold text-slate-950">Bank Statement Reconciliation</h2><p class="mt-1 text-sm text-slate-500">Existing statement uploads, matching, discrepancies, approvals, and locked history.</p></div>@can('prepare', \App\Models\BankReconciliation::class)<button type="button" data-dialog-open="new-bank-period-modal" class="ui-button ui-button--primary">+ New Reconciliation</button>@endcan</div>@if(auth()->user()->hasRole('admin') && $pendingDiscrepancyReviewCount > 1)<div class="flex justify-end"><a href="{{ route('bank-reconciliation.discrepancies.pending') }}" class="text-sm font-semibold text-amber-700">View Pending Discrepancies ({{ number_format($pendingDiscrepancyReviewCount) }})</a></div>@endif<div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm"><table class="min-w-[58rem] w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Period</th><th class="px-4 py-3">Bank</th><th class="px-4 py-3 text-right">Reconciled Balance</th><th class="px-4 py-3">Discrepancies</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Action</th></tr></thead><tbody>@forelse($reconciliationPeriods as $period)<tr class="border-t border-slate-100"><td class="px-4 py-4 font-semibold">{{ $period->period_start?->format('M Y') ?? 'Period not set' }}</td><td class="px-4 py-4 text-slate-600">{{ $period->bank_account ?: config('bank_reconciliation.bank_accounts.0', 'Not set') }}</td><td class="px-4 py-4 text-right font-semibold">{{ $period->isApproved() && $period->adjusted_bank_balance !== null ? '₱'.number_format((float) $period->adjusted_bank_balance, 2) : '—' }}</td><td class="px-4 py-4"><span class="{{ (int) $period->unresolved_discrepancies_count > 0 ? 'text-amber-700' : 'text-emerald-700' }}">{{ (int) $period->unresolved_discrepancies_count }} unresolved</span></td><td class="px-4 py-4"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold">{{ $period->isApproved() ? 'Approved & Locked' : ($period->isReadyForReview() ? 'Pending Review' : 'Draft') }}</span></td><td class="px-4 py-4 text-right"><a href="{{ route('bank-reconciliation.periods.show', $period) }}" class="font-semibold text-blue-700">{{ auth()->user()->hasRole('admin') && $period->isReadyForReview() ? 'Review' : 'Open' }} →</a></td></tr>@empty<tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No reconciliation periods yet.</td></tr>@endforelse</tbody></table></div></section>
@include('bank-reconciliation.partials.cheque-tracker')
</div>
@endsection
@push('scripts')
<script>
(() => {
    const legacyRoutes = {
        deposits: @json(route('bank-reconciliation.deposits')),
        outgoing: @json(route('bank-reconciliation.withdrawals')),
        withdrawals: @json(route('bank-reconciliation.withdrawals')),
        cheques: @json(route('bank-reconciliation.cheques')),
        reconciliation: @json(route('bank-reconciliation.reconciliation')),
    };
    const route = legacyRoutes[window.location.hash.slice(1)];
    if (route) window.location.replace(route);
})();
</script>
<script>
document.querySelector('[data-dialog-open="new-bank-period-modal"]')?.addEventListener('click', () => {
    window.location.href = @json(route('bank-reconciliation.periods.create'));
});
</script>
<script>
(() => {
    const root = document.querySelector('[data-bank-transactions-page]');
    if (!root) return;
    const metrics = @json($bankPeriodMetrics);
    const tabs = [...root.querySelectorAll('[data-bank-tab]')];
    const panels = [...root.querySelectorAll('[data-bank-panel]')];
    const periodSelect = root.querySelector('[data-bank-period]');
    const formatMoney = value => `₱${Number(value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    const monthKey = (offset = 0) => { const date = new Date(); date.setMonth(date.getMonth() + offset); return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`; };
    const selectedPeriodKey = () => { const value = periodSelect?.value || 'all'; return value === 'this-month' ? monthKey() : (value === 'last-month' ? monthKey(-1) : value); };
    const activate = key => { tabs.forEach(tab => { const active = tab.dataset.bankTab === key; tab.setAttribute('aria-selected', active); tab.classList.toggle('border-blue-600', active); tab.classList.toggle('text-blue-700', active); tab.classList.toggle('border-transparent', !active); tab.classList.toggle('text-slate-500', !active); }); panels.forEach(panel => panel.classList.toggle('hidden', panel.dataset.bankPanel !== key)); history.replaceState(null, '', '#'+key); };
    const filterTransactions = () => { const query = (root.querySelector('[data-bank-search]')?.value || '').toLowerCase(); const type = root.querySelector('[data-bank-type]')?.value || ''; const selected = periodSelect?.value || 'all'; const period = selectedPeriodKey(); const current = metrics[period] || metrics.all; ['deposits', 'withdrawals', 'balance'].forEach(key => { const target = root.querySelector(`[data-bank-kpi="${key}"]`); if (target) target.textContent = formatMoney(current[key]); }); root.querySelectorAll('[data-bank-transaction]').forEach(row => { const rowPeriod = row.dataset.date ? row.dataset.date.slice(0, 7) : ''; const periodOk = selected === 'all' || rowPeriod === period; const typeOk = !type || row.dataset.kind === type; const searchOk = !query || row.dataset.search.includes(query); row.classList.toggle('hidden', !periodOk || !typeOk || !searchOk); }); };
    tabs.forEach(tab => tab.addEventListener('click', () => activate(tab.dataset.bankTab)));
    periodSelect?.addEventListener('change', filterTransactions);
    root.querySelector('[data-bank-search]')?.addEventListener('input', filterTransactions);
    root.querySelector('[data-bank-type]')?.addEventListener('change', filterTransactions);
    activate(location.hash.slice(1) || 'deposits');
    filterTransactions();
})();
</script>
@endpush
