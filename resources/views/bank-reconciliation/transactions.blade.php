@extends('layouts.app')

@section('title', 'Bank Transactions | '.config('dashboard.barangay_name'))
@section('page-title', 'Bank Transactions')
@section('page-subtitle', 'Manage bank deposits, withdrawals, cheques, and statement reconciliation.')

@php
    $isDeposits = $activeTab === 'deposits';
    $isWithdrawals = $activeTab === 'withdrawals';
    $tabLinks = [
        'deposits' => ['Deposits', route('bank-reconciliation.deposits')],
        'withdrawals' => ['Withdrawals', route('bank-reconciliation.withdrawals')],
        'cheques' => ['Cheque & PDC Tracker', route('bank-reconciliation.cheques')],
        'reconciliation' => ['Bank Statement Reconciliation', route('bank-reconciliation.reconciliation')],
    ];
@endphp

@section('content')
    <div class="space-y-5" data-bank-transactions-page>
        <nav class="flex overflow-x-auto border-b border-slate-200" aria-label="Bank transaction sections">
            @foreach ($tabLinks as $key => [$label, $url])
                <a href="{{ $url }}" class="min-w-max border-b-2 px-4 py-3 text-sm font-semibold transition {{ $activeTab === $key ? 'border-blue-600 text-blue-700' : 'border-transparent text-slate-500 hover:text-blue-700' }}" @if($activeTab === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        @if ($isDeposits || $isWithdrawals)
            <section class="grid gap-3 sm:grid-cols-2">
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"><p class="text-xs font-semibold text-slate-500">{{ $isDeposits ? 'Total Deposits' : 'Total Withdrawals' }}</p><p class="mt-2 text-xl font-bold {{ $isDeposits ? 'text-emerald-600' : 'text-rose-600' }}">₱{{ number_format($filteredTotal, 2) }}</p></div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"><p class="text-xs font-semibold text-slate-500">Transaction Count</p><p class="mt-2 text-xl font-bold text-slate-900">{{ number_format($filteredCount) }}</p></div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <form method="GET" action="{{ $isDeposits ? route('bank-reconciliation.deposits') : route('bank-reconciliation.withdrawals') }}" data-bank-auto-filter class="bank-list-filter-toolbar border-b border-slate-200 p-4">
                    <div class="min-w-0 flex-1 lg:min-w-48"><label for="bank-search" class="sr-only">Search {{ $isDeposits ? 'deposits' : 'withdrawals' }}</label><input id="bank-search" name="search" value="{{ request('search') }}" placeholder="Search {{ $isDeposits ? 'deposits' : 'withdrawals' }}..." autocomplete="off" class="h-10 w-full rounded-lg border border-slate-300 px-3 text-sm"></div>
                    <select id="bank-period" name="period" aria-label="Filter by period" class="h-10 w-full shrink-0 rounded-lg border border-slate-300 px-3 pr-10 text-sm lg:w-36"><option value="">All periods</option>@foreach($periodOptions as $option)<option value="{{ $option['value'] }}" @selected(request('period') === $option['value'])>{{ $option['label'] }}</option>@endforeach</select>
                    <select id="bank-status" name="status" aria-label="Filter by status" class="h-10 w-full shrink-0 rounded-lg border border-slate-300 px-3 pr-10 text-sm lg:w-36"><option value="">All statuses</option>@foreach($statusOptions as $option)<option value="{{ $option }}" @selected(request('status') === $option)>{{ $option }}</option>@endforeach</select>
                    <input id="bank-date-from" type="date" name="date_from" value="{{ request('date_from') }}" aria-label="Filter from date" class="h-10 w-full shrink-0 rounded-lg border border-slate-300 px-3 text-sm lg:w-36">
                    <input id="bank-date-to" type="date" name="date_to" value="{{ request('date_to') }}" aria-label="Filter to date" class="h-10 w-full shrink-0 rounded-lg border border-slate-300 px-3 text-sm lg:w-36">
                    @if($isDeposits)<a href="{{ route('cashbook.bank-deposits.create') }}" class="ui-button ui-button--primary h-10 shrink-0 whitespace-nowrap lg:ml-auto">+ Record Deposit</a>@else<a href="{{ route('disbursements.index') }}" class="ui-button ui-button--primary h-10 shrink-0 whitespace-nowrap lg:ml-auto">+ Record Withdrawal</a>@endif
                </form>
                <div class="overflow-x-auto"><table class="min-w-[64rem] w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">{{ $isDeposits ? 'Deposit Date' : 'Withdrawal Date' }}</th><th class="px-4 py-3">Reference Number</th><th class="px-4 py-3">{{ $isDeposits ? 'Source of Funds' : 'Purpose' }}</th><th class="px-4 py-3">{{ $isDeposits ? 'Linked Donation' : 'Linked Fund Request' }}</th><th class="px-4 py-3">Supporting Document</th><th class="px-4 py-3 text-right">Amount</th><th class="px-4 py-3">Status</th></tr></thead><tbody>
                    @forelse($rows as $row)
                        <tr class="border-t border-slate-100 align-top"><td class="whitespace-nowrap px-4 py-3">{{ $row['date'] ?: '—' }}</td><td class="px-4 py-3 font-semibold text-slate-900">@if($row['detailsUrl'] ?? null)<a href="{{ $row['detailsUrl'] }}" class="text-blue-700 hover:underline">{{ $row['reference'] ?: '—' }}</a>@else{{ $row['reference'] ?: '—' }}@endif</td><td class="px-4 py-3 text-slate-600">{{ $row['purpose'] ?: '—' }}</td><td class="px-4 py-3 text-slate-600">@if($row['linkedUrl'] ?? null)<a href="{{ $row['linkedUrl'] }}" class="font-semibold text-blue-700 hover:underline">{{ $row['linked'] }}</a>@else{{ $row['linked'] ?: '—' }}@endif</td><td class="px-4 py-3 text-slate-600">@if($row['supportingDocumentUrl'] ?? null)<a href="{{ $row['supportingDocumentUrl'] }}" target="_blank" rel="noopener" class="font-semibold text-blue-700 hover:underline">{{ $row['supportingDocument'] }}</a>@else—@endif</td><td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums">₱{{ number_format($row['amount'], 2) }}</td><td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ in_array(strtolower($row['status']), ['verified', 'deposited', 'released', 'posted', 'reconciled', 'cleared'], true) ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">{{ $row['status'] }}</span></td></tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500"><p>No {{ $isDeposits ? 'deposits' : 'withdrawals' }} match the selected filters.</p><p class="mt-1 text-xs">Authoritative {{ $isDeposits ? 'Cashbook and bank-ledger deposits' : 'released payments and bank withdrawals' }} will appear here.</p></td></tr>
                    @endforelse
                </tbody></table></div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 text-sm text-slate-600"><span>Showing {{ $rows->firstItem() ?: 0 }}–{{ $rows->lastItem() ?: 0 }} of {{ number_format($rows->total()) }} records</span>{{ $rows->onEachSide(1)->links() }}</div>
            </section>
        @elseif ($activeTab === 'cheques')
            @include('bank-reconciliation.partials.cheque-tracker', ['chequeTransactions' => $chequeTransactions ?? collect(), 'bankPeriodOptions' => $periodOptions->mapWithKeys(fn ($item) => [$item['value'] => $item['label']])->all(), 'standalone' => true])
        @else
            <section class="flex flex-wrap items-start justify-between gap-3"><div><h2 class="text-lg font-bold text-slate-950">Bank Statement Reconciliation</h2><p class="mt-1 text-sm text-slate-500">Existing statement uploads, matching, discrepancies, approvals, and locked history.</p></div>@can('prepare', \App\Models\BankReconciliation::class)<a href="{{ route('bank-reconciliation.periods.create') }}" class="ui-button ui-button--primary">+ New Reconciliation</a>@endcan</section>
            <section class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm"><table class="min-w-[58rem] w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Period</th><th class="px-4 py-3">Bank</th><th class="px-4 py-3 text-right">Reconciled Balance</th><th class="px-4 py-3">Discrepancies</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Action</th></tr></thead><tbody>@forelse($reconciliationPeriods as $period)<tr class="border-t border-slate-100"><td class="px-4 py-4 font-semibold">{{ $period->period_start?->format('M Y') ?? 'Period not set' }}</td><td class="px-4 py-4 text-slate-600">{{ $period->bank_account ?: config('bank_reconciliation.bank_accounts.0', 'Not set') }}</td><td class="px-4 py-4 text-right font-semibold">{{ $period->isApproved() && $period->adjusted_bank_balance !== null ? '₱'.number_format((float) $period->adjusted_bank_balance, 2) : '—' }}</td><td class="px-4 py-4">{{ (int) $period->unresolved_discrepancies_count }} unresolved</td><td class="px-4 py-4">{{ $period->isApproved() ? 'Approved & Locked' : ($period->isReadyForReview() ? 'Pending Review' : 'Draft') }}</td><td class="px-4 py-4 text-right"><a href="{{ route('bank-reconciliation.periods.show', $period) }}" class="font-semibold text-blue-700">Open →</a></td></tr>@empty<tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No reconciliation periods yet.</td></tr>@endforelse</tbody></table></section>
        @endif
    </div>
@endsection

@push('scripts')
    <style>
        .bank-list-filter-toolbar { display: flex; flex-wrap: nowrap; align-items: center; gap: .75rem; }
        .bank-list-filter-toolbar > :first-child { min-width: 0; flex: 1 1 14rem; }
        .bank-list-filter-toolbar > select,
        .bank-list-filter-toolbar > input[type="date"] { width: 9rem; min-width: 9rem; flex: 0 0 9rem; }
        .bank-list-filter-toolbar > a { margin-left: auto; }
        @media (max-width: 1023px) {
            .bank-list-filter-toolbar { flex-wrap: wrap; }
            .bank-list-filter-toolbar > :first-child,
            .bank-list-filter-toolbar > select,
            .bank-list-filter-toolbar > input[type="date"] { width: 100%; min-width: 0; flex-basis: 100%; }
            .bank-list-filter-toolbar > a { margin-left: 0; }
        }
    </style>
    <script>
        document.querySelectorAll('[data-bank-auto-filter]').forEach((form) => {
            let searchTimer;
            const resetPagination = () => form.querySelector('[name="page"]')?.remove();
            const submitFilters = () => {
                resetPagination();
                form.requestSubmit();
            };

            form.querySelectorAll('select, input[type="date"]').forEach((control) => {
                control.addEventListener('change', submitFilters);
            });

            form.querySelector('input[name="search"]')?.addEventListener('input', () => {
                window.clearTimeout(searchTimer);
                searchTimer = window.setTimeout(submitFilters, 350);
            });
        });
    </script>
@endpush
