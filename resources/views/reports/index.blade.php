@extends('layouts.app')

@section('title', 'Report Generator | '.config('dashboard.barangay_name'))
@section('page-title', 'Report Generator')

@section('content')
    @php
        $reportTypes = [
            'cashbook' => 'Cashbook Ledger (COA Annex 8)',
            'bank-transactions' => 'Bank Transactions (Deposits & Withdrawals)',
            'cheque-pdc' => 'Cheque & PDC Report',
            'bank-reconciliation' => 'Bank Reconciliation (COA Annex 11)',
            'fund-requests' => 'Fund Requests Report',
            'donations' => 'Donations Report',
            'inventory' => 'Inventory Report',
            'in-kind-audits' => 'In-Kind Audits',
            'donor-report' => 'Donor Report',
            'financial' => 'Financial Report',
            'financial-ledgers' => 'Financial Ledgers',
            'audit' => 'Audit Trail Report',
            'reconciliation' => 'Reconciliation Report',
        ];
        $tabs = [
            'financial' => 'Financial Report', 'inventory' => 'Inventory Report', 'audit' => 'Audit Trail Report',
            'reconciliation' => 'Reconciliation Report', 'financial-ledgers' => 'Financial Ledgers',
            'in-kind-audits' => 'In-Kind Audits', 'philanthropy-roster' => 'Philanthropy Roster',
        ];
        $tabs = array_intersect_key($tabs, array_flip(($allowedTabs ?? collect())->all()));
        $periodTabs = ['financial', 'inventory', 'financial-ledgers', 'in-kind-audits', 'philanthropy-roster'];
        $reportTypeAccess = [
            'cashbook' => 'financial-ledgers', 'bank-transactions' => 'reconciliation', 'cheque-pdc' => 'reconciliation',
            'bank-reconciliation' => 'reconciliation', 'fund-requests' => 'financial-ledgers', 'donations' => 'financial-ledgers',
            'inventory' => 'inventory', 'in-kind-audits' => 'in-kind-audits', 'donor-report' => 'philanthropy-roster',
            'financial' => 'financial', 'financial-ledgers' => 'financial-ledgers', 'audit' => 'audit', 'reconciliation' => 'reconciliation',
        ];
        $reportTypes = array_filter($reportTypes, fn ($label, $key) => in_array($reportTypeAccess[$key] ?? $key, ($allowedTabs ?? collect())->all(), true), ARRAY_FILTER_USE_BOTH);
        $reportType = $reportType ?? array_key_first($reportTypes);
        $monthTabs = $periodTabs;
        $periodType = request('period_type', 'monthly');
        $date = request('date', now()->toDateString());
        $periodId = request('period_id', $reconciliationPeriods->first()?->id);
        $exportParams = ['year' => $year, 'month' => $month, 'period_type' => $periodType, 'date' => $date, 'search' => $search, 'sort' => $sort];
        if ($periodType === 'quarterly') $exportParams['quarter'] = $quarter;
        if ($reportType === 'inventory' && $periodType === 'custom_range') {
            $exportParams['from'] = request('from');
            $exportParams['to'] = request('to');
        }
        if (filled($bankAccount)) $exportParams['bank_account'] = $bankAccount;
        if (filled($status)) $exportParams['status'] = $status;
        if (filled($transactionType)) $exportParams['transaction_type'] = $transactionType;
        if (filled(request('instrument'))) $exportParams['instrument'] = request('instrument');
        if (filled(request('direction'))) $exportParams['direction'] = request('direction');
        if ($tab === 'audit') $exportParams = ['from' => $from, 'to' => $to, 'search' => $search, 'sort' => $sort];
        if ($tab === 'reconciliation' || $reportType === 'bank-reconciliation') $exportParams = ['period_id' => $periodId];
        if ($tab === 'philanthropy-roster') $exportParams += ['search' => $search, 'sort' => $sort];
        $exportRoutes = [
            'financial' => ['reports.financial.pdf', 'reports.financial.csv'],
            'inventory' => ['reports.inventory.pdf', 'reports.inventory.csv'],
            'audit' => ['reports.audit.pdf', 'reports.audit.csv'],
            'reconciliation' => ['reports.reconciliation.pdf', 'reports.reconciliation.csv'],
            'financial-ledgers' => ['reports.financial-ledgers.pdf', 'reports.financial-ledgers.csv'],
            'in-kind-audits' => ['reports.in-kind-audits.pdf', 'reports.in-kind-audits.csv'],
            'philanthropy-roster' => ['reports.philanthropy-roster.pdf', 'reports.philanthropy-roster.csv'],
        ];
        $reportExportRoutes = [
            'cashbook' => $periodType === 'monthly' ? ['cashbook.export.pdf', 'cashbook.export.csv'] : ['reports.cashbook.summary.pdf', 'reports.cashbook.summary.csv'],
            'bank-transactions' => ['reports.operational.pdf', 'reports.operational.csv'],
            'cheque-pdc' => ['reports.operational.pdf', 'reports.operational.csv'],
            'fund-requests' => ['reports.operational.pdf', 'reports.operational.csv'],
            'donations' => ['reports.operational.pdf', 'reports.operational.csv'],
        ];
        $activeExportRoutes = $reportExportRoutes[$reportType] ?? $exportRoutes[$tab] ?? null;
        if (isset($reportExportRoutes[$reportType]) && $reportType !== 'cashbook') $exportParams['type'] = $reportType;
        $cashbookExportLabel = match ($periodType) {
            'daily' => 'Export Daily Summary',
            'yearly' => 'Export Annual Summary',
            default => 'Export Annex 8',
        };
    @endphp
    <div class="report-page flex h-full min-h-0 flex-col gap-4" data-report-shell>
        <div class="sr-only" data-report-loading role="status" aria-live="polite">Updating report…</div>
        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif
        <p class="sr-only">Legacy report routes remain available: Financial Ledgers, Reconciliation Report, Philanthropy Roster
            @if(auth()->user()->hasRole('admin'))
                , Financial Report, and Audit Trail Report
            @endif
        .</p>
        <div class="report-toolbar relative z-30 flex shrink-0 flex-wrap items-center gap-2">
            <form id="report-filter-form" method="GET" action="{{ route('reports.index') }}" class="flex min-w-0 flex-1 flex-wrap items-center gap-2 @if($reportType === 'cheque-pdc') w-full flex-none report-filter-form--cheque @endif" data-report-filter-form>
                <div class="relative z-50 w-[20rem] min-w-[20rem] max-w-[20rem] flex-none" data-report-type-menu>
                    <label id="report-type-label" class="sr-only">Report Type</label>
                    <input type="hidden" name="tab" value="{{ $reportType }}" data-report-type data-report-type-input data-default-year="{{ now()->year }}" data-default-month="{{ now()->month }}" data-default-quarter="{{ (int) ceil(now()->month / 3) }}" data-default-date="{{ now()->toDateString() }}">
                    <button type="button" id="report-type" class="report-filter-select flex h-10 w-full items-center justify-between gap-3 text-left" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="report-type-label report-type-value" data-report-type-trigger>
                        <span id="report-type-value" class="truncate">{{ $reportTypes[$reportType] ?? 'Select report type' }}</span>
                        <x-icon name="chevron-down" class="h-4 w-4 shrink-0 text-slate-500 transition-transform" data-report-type-chevron />
                    </button>
                    <div class="absolute left-0 top-full z-[60] mt-2 hidden w-[20rem] min-w-[20rem] max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-slate-200 bg-white p-2 shadow-xl ring-1 ring-slate-950/5" role="listbox" aria-label="Report types" data-report-type-list>
                        @foreach ([
                            'ACCOUNTING & AUDIT' => ['cashbook', 'bank-transactions', 'cheque-pdc', 'bank-reconciliation', 'financial', 'financial-ledgers', 'reconciliation', 'audit'],
                            'DAILY OPERATIONS' => ['fund-requests', 'donations', 'inventory', 'in-kind-audits', 'donor-report'],
                        ] as $groupLabel => $groupKeys)
                            @php
                                $availableGroupKeys = array_values(array_intersect($groupKeys, array_keys($reportTypes)));
                            @endphp
                            @if ($availableGroupKeys)
                                @if ($loop->first)
                                    <div class="px-3 pb-1 pt-2 text-[10px] font-bold uppercase tracking-[0.12em] text-slate-500">{{ $groupLabel }}</div>
                                @else
                                    <div class="my-2 border-t border-slate-200"></div>
                                    <div class="px-3 pb-1 pt-1 text-[10px] font-bold uppercase tracking-[0.12em] text-slate-500">{{ $groupLabel }}</div>
                                @endif
                                @foreach ($availableGroupKeys as $key)
                                    <button type="button" role="option" aria-selected="{{ $reportType === $key ? 'true' : 'false' }}" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-xs font-medium text-slate-700 transition hover:bg-blue-50 hover:text-blue-700 aria-selected:bg-blue-50 aria-selected:text-blue-700" data-report-type-option data-value="{{ $key }}" data-label="{{ $reportTypes[$key] }}">
                                        <x-icon name="document" class="h-3.5 w-3.5 shrink-0 text-slate-400" />
                                        <span class="whitespace-nowrap">{{ $reportTypes[$key] }}</span>
                                    </button>
                                @endforeach
                            @endif
                        @endforeach
                    </div>
                </div>
                @if (in_array($tab, $monthTabs, true) || in_array($reportType, ['cashbook', 'bank-transactions', 'cheque-pdc', 'fund-requests', 'donations'], true))
                    <div><label for="report-period-type" class="sr-only">Report period</label><select id="report-period-type" name="period_type" @class(['report-filter-select', 'report-filter-select--cheque-control', 'report-filter-select--cheque-period' => $reportType === 'cheque-pdc']) @if($reportType === 'inventory') data-report-inventory-period @else data-report-autosubmit @endif><option value="monthly" @selected($periodType === 'monthly')>Monthly</option><option value="quarterly" @selected($periodType === 'quarterly')>Quarterly</option><option value="daily" @selected($periodType === 'daily')>Daily</option><option value="yearly" @selected($periodType === 'yearly')>Yearly</option>@if($reportType === 'inventory')<option value="custom_range" @selected($periodType === 'custom_range')>Custom Date Range</option>@endif</select></div>
                    @if ($reportType === 'inventory')
                        <div class="flex flex-wrap items-center gap-2 @if($periodType !== 'custom_range') hidden @endif" data-report-inventory-custom-fields>
                            <div><label for="inventory-from" class="sr-only">Start date</label><input id="inventory-from" name="from" type="date" value="{{ request('from') }}" class="report-filter-input" data-report-inventory-date></div>
                            <div><label for="inventory-to" class="sr-only">End date</label><input id="inventory-to" name="to" type="date" value="{{ request('to') }}" class="report-filter-input" data-report-inventory-date></div>
                        </div>
                    @endif
                    @if ($periodType !== 'custom_range' || $reportType !== 'inventory')
                        @if ($periodType === 'daily')
                            <div><label for="report-date" class="sr-only">Report date</label><input id="report-date" name="date" type="date" value="{{ $date }}" class="report-filter-input" data-report-autosubmit></div>
                        @else
                            @if ($periodType === 'monthly')
                                <div><label for="report-month" class="sr-only">Month</label><select id="report-month" name="month" @class(['report-filter-select', 'report-filter-select--cheque-control', 'report-filter-select--cheque-month' => $reportType === 'cheque-pdc']) data-report-autosubmit>@foreach(range(1, 12) as $monthOption)<option value="{{ $monthOption }}" @selected($month === $monthOption)>{{ date('F', mktime(0, 0, 0, $monthOption, 1)) }}</option>@endforeach</select></div>
                            @elseif ($periodType === 'quarterly')
                                <div><label for="report-quarter" class="sr-only">Quarter</label><select id="report-quarter" name="quarter" class="report-filter-select" data-report-autosubmit>@foreach(range(1, 4) as $quarterOption)<option value="{{ $quarterOption }}" @selected($quarter === $quarterOption)>Q{{ $quarterOption }}</option>@endforeach</select></div>
                            @endif
                            <div><label for="report-year" class="sr-only">Year</label><select id="report-year" name="year" @class(['report-filter-select', 'report-filter-select--cheque-control', 'report-filter-select--cheque-year' => $reportType === 'cheque-pdc']) data-report-autosubmit>@foreach(range(now()->year - 10, now()->year) as $yearOption)<option value="{{ $yearOption }}" @selected($year === $yearOption)>{{ $yearOption }}</option>@endforeach</select></div>
                        @endif
                    @endif
                    @if ($reportType === 'cashbook' && count(config('bank_reconciliation.bank_accounts', [])) > 1)
                        <div><label for="report-bank-account" class="sr-only">Bank account</label><select id="report-bank-account" name="bank_account" class="report-filter-select" data-report-autosubmit><option value="">All bank accounts</option>@foreach(config('bank_reconciliation.bank_accounts', []) as $account)<option value="{{ $account }}" @selected($bankAccount === $account)>{{ $account }}</option>@endforeach</select></div>
                    @endif
                @elseif ($tab === 'audit')
                    <div><label for="audit-from" class="block text-xs font-semibold text-slate-600">From</label><input id="audit-from" name="from" type="date" value="{{ $from }}" class="report-filter-input mt-1" data-report-autosubmit></div>
                    <div><label for="audit-to" class="block text-xs font-semibold text-slate-600">To</label><input id="audit-to" name="to" type="date" value="{{ $to }}" class="report-filter-input mt-1" data-report-autosubmit></div>
                @elseif ($tab === 'reconciliation' && $reconciliationPeriods->isNotEmpty() && in_array($reportType, ['bank-reconciliation'], true))
                    <div class="shrink-0 sm:w-64"><label for="reconciliation-period" class="sr-only">Period</label><select id="reconciliation-period" name="period_id" class="report-filter-select w-full" data-report-autosubmit>@foreach($reconciliationPeriods as $periodOption)<option value="{{ $periodOption->id }}" @selected((int)$periodId === $periodOption->id)>{{ $periodOption->period_start?->format('Y-m-d') }} – {{ $periodOption->period_end?->format('Y-m-d') }}</option>@endforeach</select></div>
                @endif
                @if (in_array($reportType, ['bank-transactions', 'cheque-pdc', 'fund-requests', 'donations'], true))
                    @php
                        $statusOptions = $reportType === 'bank-transactions'
                            ? ['verified' => 'Verified', 'deposited' => 'Deposited', 'released' => 'Released', 'posted' => 'Posted']
                            : ($reportType === 'cheque-pdc'
                                ? ['Received' => 'Received', 'Deposited' => 'Deposited', 'Pending Clearance' => 'Pending Clearance', 'Issued' => 'Issued', 'Cleared' => 'Cleared', 'Bounced' => 'Bounced', 'Cancelled' => 'Cancelled']
                            : ['verified' => 'Verified', 'received' => 'Received', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'reconciled' => 'Reconciled', 'unmatched' => 'Unmatched', 'unreconciled' => 'Unreconciled', 'issued' => 'Issued', 'cleared' => 'Cleared', 'returned' => 'Returned', 'cancelled' => 'Cancelled']);
                    @endphp
                    <div><label for="report-status" class="sr-only">Status</label><select id="report-status" name="status" @class(['report-filter-select', 'report-filter-select--cheque-control', 'report-filter-select--cheque-status' => $reportType === 'cheque-pdc']) data-report-autosubmit><option value="all">All statuses</option>@foreach($statusOptions as $statusValue => $statusLabel)<option value="{{ $statusValue }}" @selected($status === $statusValue)>{{ $statusLabel }}</option>@endforeach</select></div>
                @endif
                @if ($reportType === 'bank-transactions')
                    <div><label for="report-transaction-type" class="sr-only">Transaction type</label><select id="report-transaction-type" name="transaction_type" class="report-filter-select report-filter-select--transaction-type" data-report-autosubmit><option value="all">All transaction types</option><option value="deposit" @selected($transactionType === 'deposit')>Deposits</option><option value="withdrawal" @selected($transactionType === 'withdrawal')>Withdrawals</option></select></div>
                @endif
                @if ($reportType === 'cheque-pdc')
                    <div><label for="report-instrument" class="sr-only">Instrument</label><select id="report-instrument" name="instrument" class="report-filter-select report-filter-select--cheque-control report-filter-select--cheque-instrument" data-report-autosubmit><option value="all">All instruments</option><option value="regular_cheque" @selected(request('instrument') === 'regular_cheque')>Regular cheque</option><option value="pdc" @selected(request('instrument') === 'pdc')>Post-dated cheque (PDC)</option></select></div>
                    <div><label for="report-direction" class="sr-only">Direction</label><select id="report-direction" name="direction" class="report-filter-select report-filter-select--cheque-control report-filter-select--cheque-direction" data-report-autosubmit><option value="all">All directions</option><option value="incoming" @selected(request('direction') === 'incoming')>Incoming</option><option value="outgoing" @selected(request('direction') === 'outgoing')>Outgoing</option></select></div>
                @endif
                @if ($tab !== 'reconciliation')
                    <div class="min-w-48 flex-1"><label for="report-search" class="block text-xs font-semibold text-slate-600">Search</label><input id="report-search" name="search" type="search" value="{{ $search }}" class="report-filter-input mt-1 w-full" placeholder="Search this report" data-report-search></div>
                    <div><label for="report-sort" class="block text-xs font-semibold text-slate-600">Sort</label><select id="report-sort" name="sort" class="report-filter-select mt-1" data-report-autosubmit>
                        @if ($tab === 'philanthropy-roster')
                            <option value="highest" @selected(!$sort || $sort === 'highest')>Highest Giving</option><option value="lowest" @selected($sort === 'lowest')>Lowest Giving</option><option value="most_contributions" @selected($sort === 'most_contributions')>Most Contributions</option><option value="latest" @selected($sort === 'latest')>Latest Donors</option>
                        @elseif ($tab === 'inventory')
                            <option value="name_asc" @selected(!$sort || $sort === 'name_asc')>Name A–Z</option><option value="name_desc" @selected($sort === 'name_desc')>Name Z–A</option><option value="highest" @selected($sort === 'highest')>Highest Stock</option><option value="lowest" @selected($sort === 'lowest')>Lowest Stock</option>
                        @else
                            <option value="latest" @selected(!$sort || $sort === 'latest')>Newest first</option><option value="oldest" @selected($sort === 'oldest')>Oldest first</option><option value="highest" @selected($sort === 'highest')>Highest amount</option><option value="lowest" @selected($sort === 'lowest')>Lowest amount</option>
                        @endif
                    </select></div>
                @endif
            </form>
            @if ($reportType === 'cheque-pdc')
                <div class="min-w-0 flex-1">
                    <label for="cheque-search" class="sr-only">Search cheques</label>
                    <input id="cheque-search" form="report-filter-form" name="search" type="search" value="{{ $search }}" class="report-filter-input w-full" placeholder="Search cheques..." data-report-search>
                </div>
            @endif
            @if ($activeExportRoutes && ($reportType !== 'bank-reconciliation' || $reconciliationPeriods->isNotEmpty()))
                <details class="relative shrink-0 @if($reportType === 'cheque-pdc') self-start @endif" data-report-export-menu>
                    <summary class="ui-button ui-button--primary h-10 min-h-10 cursor-pointer list-none px-4" data-report-export-trigger>{{ $reportType === 'bank-reconciliation' ? 'Export Annex 11' : ($reportType === 'cashbook' ? $cashbookExportLabel : 'Export') }} <x-icon name="chevron-down" class="ml-1 inline h-4 w-4" /></summary>
                    <div class="absolute right-0 z-30 mt-2 w-72 rounded-lg border border-slate-200 bg-white p-1 shadow-lg">
                        @if($reportType === 'bank-reconciliation' && ($annex11ExportState['is_final'] ?? false) && !($annex11ExportState['final_eligible'] ?? false))
                            <p class="px-3 py-2 text-xs font-semibold text-amber-700">{{ $annex11ExportState['warning'] ?: 'The adjusted variance must be ₱0.00 before exporting the final report.' }}</p>
                            <span class="block cursor-not-allowed rounded-md px-3 py-2 text-sm font-semibold text-slate-400">PDF · unavailable</span>
                            <span class="block cursor-not-allowed rounded-md px-3 py-2 text-sm font-semibold text-slate-400">CSV · unavailable</span>
                            <span class="block cursor-not-allowed rounded-md px-3 py-2 text-sm font-semibold text-slate-400">Print · unavailable</span>
                        @else
                            @if($reportType === 'bank-reconciliation' && !($annex11ExportState['is_final'] ?? false))
                                <p class="px-3 py-2 text-xs font-semibold text-amber-700">DRAFT — NOT FOR OFFICIAL SUBMISSION</p>
                                @if($annex11ExportState['warning'] ?? null)<p class="px-3 pb-2 text-xs text-amber-700">{{ $annex11ExportState['warning'] }}</p>@endif
                                <a href="{{ route('reports.reconciliation.annex11', $exportParams) }}" class="block rounded-md px-3 py-2 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700">PDF</a>
                                <a href="{{ route('reports.reconciliation.annex11.csv', $exportParams) }}" class="block rounded-md px-3 py-2 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700">CSV</a>
                                <button type="button" onclick="window.print()" class="block w-full rounded-md px-3 py-2 text-left text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700">Print</button>
                            @else
                                <a href="{{ route($activeExportRoutes[0], $exportParams) }}" onclick="return confirm('Do you want to download this PDF report?');" class="block rounded-md px-3 py-2 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700">PDF</a>
                                <a href="{{ route($activeExportRoutes[1], $exportParams) }}" onclick="return confirm('Do you want to download this CSV report?');" class="block rounded-md px-3 py-2 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700">CSV</a>
                                @if($reportType === 'cashbook')
                                    <button type="button" onclick="window.print()" class="block w-full rounded-md px-3 py-2 text-left text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700">Print</button>
                                @endif
                            @endif
                        @endif
                    </div>
                </details>
            @endif
        </div>
        <?php if ($cashbookReport): ?>
            @if ($periodType === 'yearly')
                @include('reports.partials.cashbook-yearly-summary', ['report' => $cashbookReport])
            @elseif ($periodType === 'daily')
                @include('reports.partials.cashbook-daily-summary', ['report' => $cashbookReport])
            @else
                @include('reports.partials.cashbook-annex-8', ['report' => $cashbookReport])
            @endif
        <?php elseif ($operationalReport && $reportType === 'bank-transactions'): ?>
                @php
                    $bankPage = max(1, (int) request('page', 1));
                    $bankPerPage = 5;
                    $bankRows = $operationalReport['rows'];
                    $bankPageRows = $bankRows->forPage($bankPage, $bankPerPage);
                    $bankPageCount = max(1, (int) ceil($bankRows->count() / $bankPerPage));
                @endphp
                <section class="space-y-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" data-bank-transactions-report>
                    <div class="flex flex-wrap items-center justify-between gap-2"><div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Bank Transactions Report</p><h2 class="text-lg font-bold text-slate-950">{{ $operationalReport['period_label'] }}</h2><p class="mt-0.5 text-sm text-slate-500">{{ config('dashboard.barangay_name') }}</p></div><p class="text-xs text-slate-500">{{ $operationalReport['count'] }} records</p></div>
                    <div class="grid gap-3 md:grid-cols-3">
                        @foreach ([['Total Deposits', $operationalReport['summary']['deposits'], 'text-emerald-600'], ['Total Withdrawals', $operationalReport['summary']['withdrawals'], 'text-rose-600'], ['Net Bank Movement', $operationalReport['summary']['net'], 'text-slate-900']] as [$label, $amount, $color])
                            <div class="rounded-lg border border-slate-200 bg-white p-3"><p class="text-xs font-semibold text-slate-500">{{ $label }}</p><p class="mt-2 text-lg font-bold tabular-nums {{ $color }}">₱{{ number_format($amount, 2) }}</p><p class="mt-1 text-[11px] text-slate-400">{{ $label === 'Net Bank Movement' ? 'Deposits less withdrawals' : 'Selected period' }}</p></div>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="text-sm font-bold text-slate-900">Transaction Details</h3><span class="text-xs text-slate-500">{{ $operationalReport['count'] }} records</span></div>
                    <div class="overflow-x-auto rounded-lg border border-slate-200"><table class="min-w-[62rem] w-full text-left text-xs"><caption class="sr-only">Bank transaction details</caption><thead class="bg-slate-50 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-[28%] px-3 py-2.5">Date / Description</th><th class="w-[24%] px-3 py-2.5">Linked Record</th><th class="w-[12%] px-3 py-2.5">Type</th><th class="w-[14%] px-3 py-2.5 text-right">Amount</th><th class="w-[12%] px-3 py-2.5">Status</th><th class="w-[10%] px-3 py-2.5">Reconciliation</th></tr></thead><tbody>
                        @forelse($bankPageRows as $row)
                            @php
                                $isDeposit = $row['type'] === 'deposit';
                            @endphp
                            <tr class="border-t border-slate-100 align-top hover:bg-slate-50/70"><td class="px-3 py-2.5"><p class="font-semibold text-slate-900">{{ $row['description'] }}</p><p class="mt-0.5 text-[11px] text-slate-500">{{ optional($row['date'])->format('M d, Y') }}{{ $row['reference'] ? ' · '.$row['reference'] : '' }}</p></td><td class="px-3 py-2.5 text-slate-600">@if($row['linked_url'])<a href="{{ $row['linked_url'] }}" class="font-semibold text-blue-700 hover:underline">{{ $row['linked_record'] ?: 'View linked record' }}</a>@else{{ $row['linked_record'] ?: '—' }}@endif</td><td class="px-3 py-2.5"><span class="rounded-full px-2 py-1 text-[10px] font-bold {{ $isDeposit ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">{{ $isDeposit ? 'Deposit' : 'Withdrawal' }}</span></td><td class="px-3 py-2.5 text-right font-semibold tabular-nums whitespace-nowrap {{ $isDeposit ? 'text-emerald-700' : 'text-rose-700' }}">{{ $isDeposit ? '+' : '−' }}₱{{ number_format($row['amount'], 2) }}</td><td class="px-3 py-2.5"><span class="rounded-full bg-slate-100 px-2 py-1 text-[10px] font-semibold text-slate-700">{{ $row['status'] }}</span></td><td class="px-3 py-2.5 text-[11px] capitalize text-slate-500">{{ $row['reconciliation_status'] }}</td></tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-10 text-center text-slate-500">No bank transactions found for the selected filters.</td></tr>
                        @endforelse
                    </tbody></table></div>
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500"><span>Showing {{ $bankRows->count() ? (($bankPage - 1) * $bankPerPage) + 1 : 0 }}–{{ min($bankPage * $bankPerPage, $bankRows->count()) }} of {{ $bankRows->count() }} records</span><nav class="flex items-center gap-1" aria-label="Bank transaction pages">@if($bankPage > 1)<a class="rounded border border-slate-300 px-2 py-1 hover:bg-slate-50" href="{{ request()->fullUrlWithQuery(['page' => $bankPage - 1]) }}">Previous</a>@endif @for($page = 1; $page <= $bankPageCount; $page++)<a @class(['rounded border px-2 py-1', 'border-blue-600 bg-blue-600 text-white' => $page === $bankPage, 'border-slate-300 hover:bg-slate-50' => $page !== $bankPage]) href="{{ request()->fullUrlWithQuery(['page' => $page]) }}">{{ $page }}</a>@endfor @if($bankPage < $bankPageCount)<a class="rounded border border-slate-300 px-2 py-1 hover:bg-slate-50" href="{{ request()->fullUrlWithQuery(['page' => $bankPage + 1]) }}">Next</a>@endif</nav></div>
                </section>
        <?php elseif ($operationalReport && $reportType === 'cheque-pdc'): ?>
                @php
                    $chequePage = max(1, (int) request('page', 1));
                    $chequeRows = $operationalReport['rows'];
                    $chequePageRows = $chequeRows->forPage($chequePage, 5);
                    $chequePageCount = max(1, (int) ceil($chequeRows->count() / 5));
                    $chequeStatusClass = fn (string $status) => match (strtolower($status)) {
                        'cleared' => 'bg-emerald-50 text-emerald-700',
                        'bounced', 'cancelled' => 'bg-rose-50 text-rose-700',
                        default => 'bg-amber-50 text-amber-700',
                    };
                @endphp
                <section class="space-y-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" data-cheque-pdc-report>
                    <div class="flex flex-wrap items-center justify-between gap-2"><div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Cheque &amp; PDC Report</p><h2 class="text-lg font-bold text-slate-950">{{ $operationalReport['period_label'] }}</h2><p class="mt-0.5 text-sm text-slate-500">{{ config('dashboard.barangay_name') }}</p></div><p class="text-xs text-slate-500">{{ $operationalReport['count'] }} records</p></div>
                    <div class="grid gap-3 md:grid-cols-3">
                        @foreach ([['Total Cleared Cheques', $operationalReport['summary']['cleared'], 'text-emerald-600'], ['Total Pending / Uncleared Cheques & PDCs', $operationalReport['summary']['pending'], 'text-amber-600'], ['Total Bounced / Cancelled Cheques', $operationalReport['summary']['unsuccessful'], 'text-rose-600']] as [$label, $summary, $color])
                            <div class="rounded-lg border border-slate-200 bg-white p-3"><p class="text-xs font-semibold text-slate-500">{{ $label }}</p><p class="mt-2 text-lg font-bold tabular-nums {{ $color }}">₱{{ number_format($summary['amount'], 2) }}</p><p class="mt-1 text-[11px] text-slate-400">{{ $summary['count'] }} {{ \Illuminate\Support\Str::plural('cheque', $summary['count']) }}</p></div>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="text-sm font-bold text-slate-900">Cheque Details</h3><span class="text-xs text-slate-500">{{ $operationalReport['count'] }} records</span></div>
                    <div class="overflow-x-auto rounded-lg border border-slate-200"><table class="min-w-[78rem] w-full text-left text-xs"><caption class="sr-only">Cheque and PDC details</caption><thead class="bg-slate-50 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-[16%] px-3 py-2.5">Date / Reference</th><th class="w-[18%] px-3 py-2.5">Payee / Donor</th><th class="w-[14%] px-3 py-2.5">Instrument</th><th class="w-[12%] px-3 py-2.5">Maturity Date</th><th class="w-[10%] px-3 py-2.5">Direction</th><th class="w-[10%] px-3 py-2.5 text-right">Amount</th><th class="w-[10%] px-3 py-2.5">Status</th><th class="w-[10%] px-3 py-2.5">Clearing Date</th></tr></thead><tbody>
                        @forelse($chequePageRows as $row)
                            <tr class="border-t border-slate-100 align-top hover:bg-slate-50/70"><td class="px-3 py-2.5"><p class="font-semibold text-slate-900">{{ $row['reference'] ?: '—' }}</p><p class="mt-0.5 text-[11px] text-slate-500">{{ optional($row['cheque_date'])->format('M d, Y') }}</p></td><td class="px-3 py-2.5 text-slate-600">@if($row['linked_url'])<a href="{{ $row['linked_url'] }}" class="font-semibold text-blue-700 hover:underline">{{ $row['description'] }}</a>@else{{ $row['description'] }}@endif<p class="mt-0.5 text-[11px] text-slate-500">{{ $row['linked_record'] ?: '—' }}</p></td><td class="px-3 py-2.5 text-slate-600">{{ $row['instrument_label'] }}</td><td class="px-3 py-2.5 text-slate-600">{{ optional($row['maturity_date'])->format('M d, Y') ?: '—' }}</td><td class="px-3 py-2.5 {{ $row['direction'] === 'incoming' ? 'text-emerald-700' : 'text-rose-700' }}">{{ $row['type'] }}</td><td class="px-3 py-2.5 text-right font-semibold tabular-nums whitespace-nowrap">₱{{ number_format($row['amount'], 2) }}</td><td class="px-3 py-2.5"><span class="rounded-full px-2 py-1 text-[10px] font-semibold {{ $chequeStatusClass($row['status']) }}">{{ $row['status'] }}</span></td><td class="px-3 py-2.5 text-slate-600">{{ optional($row['clearing_date'])->format('M d, Y') ?: '—' }}</td></tr>
                        @empty
                            <tr><td colspan="8" class="px-3 py-10 text-center text-slate-500">No cheques or PDCs found for the selected filters.</td></tr>
                        @endforelse
                    </tbody></table></div>
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500"><span>Showing {{ $chequeRows->count() ? (($chequePage - 1) * 5) + 1 : 0 }}–{{ min($chequePage * 5, $chequeRows->count()) }} of {{ $chequeRows->count() }} records</span><nav class="flex items-center gap-1" aria-label="Cheque pages">@if($chequePage > 1)<a class="rounded border border-slate-300 px-2 py-1 hover:bg-slate-50" href="{{ request()->fullUrlWithQuery(['page' => $chequePage - 1]) }}">Previous</a>@endif @for($page = 1; $page <= $chequePageCount; $page++)<a @class(['rounded border px-2 py-1', 'border-blue-600 bg-blue-600 text-white' => $page === $chequePage, 'border-slate-300 hover:bg-slate-50' => $page !== $chequePage]) href="{{ request()->fullUrlWithQuery(['page' => $page]) }}">{{ $page }}</a>@endfor @if($chequePage < $chequePageCount)<a class="rounded border border-slate-300 px-2 py-1 hover:bg-slate-50" href="{{ request()->fullUrlWithQuery(['page' => $chequePage + 1]) }}">Next</a>@endif</nav></div>
                    <p class="border-t border-slate-100 pt-3 text-xs text-slate-500">ⓘ Uncleared incoming cheques and PDCs are excluded from available cash. Issued outgoing cheques remain outstanding until cleared.</p>
                </section>
        <?php elseif ($operationalReport): ?>
                <section class="space-y-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2"><div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ $reportTypes[$reportType] ?? 'Operational Report' }}</p><h2 class="text-lg font-bold text-slate-950">{{ $operationalReport['period_label'] }}</h2></div><div class="text-right"><p class="text-xs text-slate-500">{{ $operationalReport['count'] }} records</p><p class="text-lg font-bold text-slate-950">₱{{ number_format($operationalReport['total'], 2) }}</p></div></div>
                    <x-data-table caption="Report records" min-width="55rem" class="report-table">
                        <x-slot:head><x-data-table.heading>Date</x-data-table.heading><x-data-table.heading>Reference</x-data-table.heading><x-data-table.heading>Description</x-data-table.heading><x-data-table.heading>Type</x-data-table.heading><x-data-table.heading align="right">Amount</x-data-table.heading><x-data-table.heading>Status</x-data-table.heading></x-slot:head>
                        @forelse($operationalReport['rows'] as $row)
                            <tr class="border-t border-slate-100"><td class="p-3 whitespace-nowrap">{{ optional($row['date'])->format('Y-m-d') }}</td><td class="p-3">{{ $row['reference'] }}</td><td class="p-3">{{ $row['description'] }}</td><td class="p-3">{{ ucfirst($row['type']) }}</td><td class="data-table__number">₱{{ number_format($row['amount'], 2) }}</td><td class="p-3"><span class="rounded-full bg-slate-100 px-2 py-1 text-xs font-semibold">{{ ucfirst(str_replace('_', ' ', $row['status'])) }}</span></td></tr>
                        @empty
                            <x-data-table.empty :columns="6" title="No records found for the selected filters." />
                        @endforelse
                    </x-data-table>
                </section>
        <?php elseif ($tab === 'financial'): ?>
            <section class="space-y-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Financial Report</p>
                        <h2 class="text-lg font-bold text-slate-950">{{ $report['period_label'] }}</h2>
                    </div>
                    <span class="text-xs text-slate-500">Incoming, outgoing, and reconciliation activity</span>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                    @foreach ([['Verified Funds Recorded', $report['summary']['verified_total']], ['Approved Unpaid Commitments', $report['summary']['unpaid_commitment_total']], ['Actual Payments Released', $report['summary']['actual_payment_total']], ['Reconciled Incoming Funds', $report['summary']['reconciled_total']], ['Pending Reconciliation', $report['summary']['pending_clearing_total']], ['Net After Actual Payments', $report['summary']['net_total']]] as [$label, $value])
                        <div class="rounded-lg border border-slate-100 bg-slate-50 p-3">
                            <p class="text-xs font-semibold text-slate-500">{{ $label }}</p>
                            <p class="mt-2 text-lg font-bold text-slate-950">₱{{ number_format($value, 2) }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="min-w-0">
                    <x-data-table caption="Detailed transaction table" min-width="55rem" class="report-table" style="--report-table-offset: 27rem">
<x-slot:head><x-data-table.heading>Type</x-data-table.heading>
<x-data-table.heading>Donor / Requester</x-data-table.heading>
<x-data-table.heading>Purpose</x-data-table.heading>
<x-data-table.heading>Method</x-data-table.heading>
<x-data-table.heading align="right">Amount</x-data-table.heading>
<x-data-table.heading>Date</x-data-table.heading>
<x-data-table.heading>Status</x-data-table.heading>
</x-slot:head>

                            @forelse ($report['ledger'] as $row)
                                <tr class="border-t border-slate-100"><td class="p-3">{{ $row['entry_type'] }}</td><td class="p-3">{{ $row['donor_name'] }}</td><td class="p-3">{{ $row['purpose'] }}</td><td class="p-3">{{ $row['payment_method_label'] }}</td><td class="data-table__number">₱{{ number_format($row['amount'], 2) }}</td><td class="p-3">{{ $row['received_at']->format('M d, Y') }}</td><td class="p-3">{{ $row['status_label'] }}</td></tr>
                            @empty
                                <x-data-table.empty :columns="7" title="No financial transactions found for this period." />
                            @endforelse

</x-data-table>
                </div>
            </section>
        <?php elseif ($tab === 'inventory'): ?>
            <section class="space-y-5 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                <header class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ config('dashboard.barangay_name') }}</p>
                        <h2 class="mt-1 text-xl font-bold text-slate-950">Inventory Report</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $inventoryReport['period_label'] }}</p>
                        <p class="mt-1 text-xs text-slate-400">Generated {{ $inventoryReport['generated_at']->format('M j, Y H:i') }}</p>
                    </div>
                    <span class="rounded-full border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-600">{{ $inventoryReport['items']->count() }} tracked items</span>
                </header>

                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Inventory movement summary">
                    @foreach ([['Total Items Received', $inventoryReport['movement_totals']['in_kind_received'], 'text-emerald-700'], ['Total Items Released', $inventoryReport['movement_totals']['stock_out'], 'text-amber-700'], ['Total Items Returned', $inventoryReport['movement_totals']['returned'], 'text-blue-700'], ['Current Available Stock', $inventoryReport['movement_totals']['current_available_stock'], 'text-violet-700']] as [$label, $value, $tone])
                        <article class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                            <p class="text-xs font-semibold text-slate-500">{{ $label }}</p>
                            <p class="mt-2 text-base font-bold {{ $tone }}">{{ $value }}</p>
                            <p class="mt-1 text-[11px] text-slate-400">Amounts stay separated by unit.</p>
                        </article>
                    @endforeach
                </div>

                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Current inventory stock health">
                    @foreach ([['Current Stock', number_format($inventoryReport['movement_totals']['current_stock'], 2), 'text-slate-800'], ['Low Items', $inventoryReport['movement_totals']['low_stock'], 'text-amber-700'], ['Critical Items', $inventoryReport['movement_totals']['critical_stock'], 'text-rose-700'], ['Expired Items', $inventoryReport['movement_totals']['expired'], 'text-red-700']] as [$label, $value, $tone])
                        <article class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                            <p class="text-xs font-semibold text-slate-500">{{ $label }}</p>
                            <p class="mt-2 text-base font-bold {{ $tone }}">{{ $value }}</p>
                        </article>
                    @endforeach
                </div>

                <section class="space-y-3">
                    <div><h3 class="text-base font-bold text-slate-900">Category Summary Comparison</h3><p class="text-xs text-slate-500">Received, released, and returned quantities are grouped by category, subcategory, item, and unit.</p></div>
                    @forelse ($inventoryReport['category_summary'] as $category)
                        <div class="overflow-hidden rounded-lg border border-slate-200">
                            <h4 class="bg-emerald-50 px-3 py-2 text-sm font-bold text-emerald-900">{{ $category['label'] }}</h4>
                            <div class="overflow-x-auto">
                                <table class="min-w-full text-left text-xs">
                                    <thead class="bg-slate-50 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="px-3 py-2">Subcategory / Item</th><th class="px-3 py-2">SKU</th><th class="px-3 py-2 text-right">Received</th><th class="px-3 py-2 text-right">Released</th><th class="px-3 py-2 text-right">Returned</th><th class="px-3 py-2">Unit</th></tr></thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($category['subcategories'] as $subcategory)
                                            <tr class="bg-slate-50/70"><th colspan="6" class="px-3 py-2 text-left font-semibold text-slate-700">{{ $subcategory['label'] }}</th></tr>
                                            @foreach ($subcategory['items'] as $summaryItem)
                                                <tr><td class="px-3 py-2 pl-6">{{ $summaryItem['item'] }}</td><td class="px-3 py-2 text-slate-500">{{ $summaryItem['sku'] ?: '—' }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($summaryItem['received'], 2) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($summaryItem['released'], 2) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($summaryItem['returned'], 2) }}</td><td class="px-3 py-2">{{ $summaryItem['unit'] }}</td></tr>
                                            @endforeach
                                            @foreach ($subcategory['totals'] as $unit => $totals)
                                                <tr class="bg-slate-50 font-semibold"><td colspan="2" class="px-3 py-2">Subtotal · {{ $subcategory['label'] }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['received'], 2) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['released'], 2) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['returned'], 2) }}</td><td class="px-3 py-2">{{ $unit }}</td></tr>
                                            @endforeach
                                        @endforeach
                                        @foreach ($category['totals'] as $unit => $totals)
                                            <tr class="bg-emerald-50/60 font-bold text-emerald-950"><td colspan="2" class="px-3 py-2">Category Total · {{ $category['label'] }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['received'], 2) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['released'], 2) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['returned'], 2) }}</td><td class="px-3 py-2">{{ $unit }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @empty
                        <p class="rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-500">No category activity was recorded during this period.</p>
                    @endforelse
                </section>

                <section class="space-y-3">
                    <div><h3 class="text-base font-bold text-slate-900">Opening and Closing Available Balances</h3><p class="text-xs text-slate-500">Closing is calculated at the end of the selected period; current stock above reflects the latest recorded balance.</p></div>
                    <div class="overflow-x-auto rounded-lg border border-slate-200">
                        <table class="min-w-full text-left text-xs"><thead class="bg-slate-50 uppercase text-[10px] tracking-wide text-slate-500"><tr><th class="px-3 py-2">Item / SKU</th><th class="px-3 py-2">Category / Subcategory</th><th class="px-3 py-2">Unit</th><th class="px-3 py-2 text-right">Opening</th><th class="px-3 py-2 text-right">Closing</th><th class="px-3 py-2 text-right">Current</th></tr></thead><tbody class="divide-y divide-slate-100">
                            @forelse ($inventoryReport['balances'] as $balance)
                                <tr><td class="px-3 py-2 font-medium">{{ $balance['item'] }} <span class="text-slate-400">{{ $balance['sku'] }}</span></td><td class="px-3 py-2">{{ $balance['category'] }} / {{ $balance['subcategory'] }}</td><td class="px-3 py-2">{{ $balance['unit'] }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($balance['opening'], 2) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($balance['closing'], 2) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($balance['current_available'], 2) }}</td></tr>
                            @empty<tr><td colspan="6" class="px-3 py-4 text-center text-slate-500">No balances found.</td>@endforelse
                        </tbody></table>
                    </div>
                </section>

                <section class="space-y-3">
                    <h3 class="text-base font-bold text-slate-900">Verified In-Kind Donations Received</h3>
                    <div class="overflow-x-auto rounded-lg border border-slate-200"><table class="min-w-full text-left text-xs"><thead class="bg-slate-50 uppercase text-[10px] tracking-wide text-slate-500"><tr><th class="px-3 py-2">Date / Reference</th><th class="px-3 py-2">Donor</th><th class="px-3 py-2">Item / SKU</th><th class="px-3 py-2">Category / Subcategory</th><th class="px-3 py-2 text-right">Quantity</th><th class="px-3 py-2">Unit</th><th class="px-3 py-2">Status / Recorded By</th></tr></thead><tbody class="divide-y divide-slate-100">
                        @forelse ($inventoryReport['received_donations'] as $row)
                            <tr><td class="px-3 py-2">{{ $row['date']?->format('M j, Y') }}<div class="text-slate-500">{{ $row['reference'] }}</div></td><td class="px-3 py-2">{{ $row['donor'] }}</td><td class="px-3 py-2">{{ $row['item'] }}<div class="text-slate-500">{{ $row['sku'] }}</div></td><td class="px-3 py-2">{{ $row['category'] }}<div class="text-slate-500">{{ $row['subcategory'] }}</div></td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($row['quantity'], 2) }}</td><td class="px-3 py-2">{{ $row['unit'] }}</td><td class="px-3 py-2">{{ $row['status'] }}<div class="text-slate-500">{{ $row['recorded_by'] }}</div></td></tr>
                        @empty<tr><td colspan="7" class="px-3 py-4 text-center text-slate-500">No verified in-kind donations were received in this period.</td>@endforelse
                    </tbody></table></div>
                </section>

                <section class="space-y-3">
                    <h3 class="text-base font-bold text-slate-900">Stock-Out / Released Items</h3>
                    <div class="overflow-x-auto rounded-lg border border-slate-200"><table class="min-w-full text-left text-xs"><thead class="bg-slate-50 uppercase text-[10px] tracking-wide text-slate-500"><tr><th class="px-3 py-2">Date / Reference</th><th class="px-3 py-2">Item / SKU</th><th class="px-3 py-2">Category / Subcategory</th><th class="px-3 py-2 text-right">Quantity</th><th class="px-3 py-2">Unit</th><th class="px-3 py-2">Purpose</th><th class="px-3 py-2">Responsible Staff</th></tr></thead><tbody class="divide-y divide-slate-100">
                        @forelse ($inventoryReport['released_items'] as $row)
                            <tr><td class="px-3 py-2">{{ $row['date']->format('M j, Y') }}<div class="text-slate-500">{{ $row['reference'] }}</div></td><td class="px-3 py-2">{{ $row['item'] }}<div class="text-slate-500">{{ $row['sku'] }}</div></td><td class="px-3 py-2">{{ $row['category'] }}<div class="text-slate-500">{{ $row['subcategory'] }}</div></td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($row['quantity'], 2) }}</td><td class="px-3 py-2">{{ $row['unit'] }}</td><td class="px-3 py-2">{{ $row['purpose_source'] }}</td><td class="px-3 py-2">{{ $row['recorded_by'] }}</td></tr>
                        @empty<tr><td colspan="7" class="px-3 py-4 text-center text-slate-500">No stock-out movements were recorded in this period.</td>@endforelse
                    </tbody></table></div>
                </section>

                <section class="space-y-3">
                    <h3 class="text-base font-bold text-slate-900">Returned Items</h3>
                    <div class="overflow-x-auto rounded-lg border border-slate-200"><table class="min-w-full text-left text-xs"><thead class="bg-slate-50 uppercase text-[10px] tracking-wide text-slate-500"><tr><th class="px-3 py-2">Return / Original Reference</th><th class="px-3 py-2">Date</th><th class="px-3 py-2">Item</th><th class="px-3 py-2">Category / Subcategory</th><th class="px-3 py-2 text-right">Issued</th><th class="px-3 py-2 text-right">Returned</th><th class="px-3 py-2 text-right">Outstanding</th><th class="px-3 py-2">Unit / Condition</th><th class="px-3 py-2">Recorded By / Remarks</th></tr></thead><tbody class="divide-y divide-slate-100">
                        @forelse ($inventoryReport['returned_items'] as $row)
                            <tr><td class="px-3 py-2">{{ $row['reference'] }}<div class="text-slate-500">Issue: {{ $row['original_reference'] }}</div></td><td class="px-3 py-2">{{ $row['date']->format('M j, Y') }}</td><td class="px-3 py-2">{{ $row['item'] }}<div class="text-slate-500">{{ $row['sku'] }}</div></td><td class="px-3 py-2">{{ $row['category'] }}<div class="text-slate-500">{{ $row['subcategory'] }}</div></td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($row['issued_quantity'], 2) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($row['quantity'], 2) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($row['outstanding_quantity'], 2) }}</td><td class="px-3 py-2">{{ $row['unit'] }}<div class="font-semibold">{{ $row['condition'] }}</div></td><td class="px-3 py-2">{{ $row['recorded_by'] }}<div class="max-w-xs whitespace-normal text-slate-500">{{ $row['remarks'] }}</div></td></tr>
                        @empty<tr><td colspan="9" class="px-3 py-4 text-center text-slate-500">No items were returned in this period.</td>@endforelse
                    </tbody></table></div>
                </section>

                <section class="space-y-3">
                    <h3 class="text-base font-bold text-slate-900">Detailed Inventory Movements</h3>
                    <div class="overflow-x-auto rounded-lg border border-slate-200"><table class="min-w-full text-left text-xs"><thead class="bg-slate-50 uppercase text-[10px] tracking-wide text-slate-500"><tr><th class="px-3 py-2">Date</th><th class="px-3 py-2">Reference</th><th class="px-3 py-2">Item / SKU</th><th class="px-3 py-2">Category / Subcategory</th><th class="px-3 py-2">Movement</th><th class="px-3 py-2 text-right">Quantity</th><th class="px-3 py-2">Unit</th><th class="px-3 py-2 text-right">Balance</th><th class="px-3 py-2">Purpose / Source</th><th class="px-3 py-2">Recorded By</th></tr></thead><tbody class="divide-y divide-slate-100">
                        @forelse ($inventoryReport['movements'] as $row)
                            <tr><td class="whitespace-nowrap px-3 py-2">{{ $row['date']->format('M j, Y') }}</td><td class="px-3 py-2">{{ $row['reference'] }}</td><td class="px-3 py-2">{{ $row['item'] }}<div class="text-slate-500">{{ $row['sku'] }}</div></td><td class="px-3 py-2">{{ $row['category'] }}<div class="text-slate-500">{{ $row['subcategory'] }}</div></td><td class="px-3 py-2">{{ $row['movement_type'] }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($row['quantity'], 2) }}</td><td class="px-3 py-2">{{ $row['unit'] }}</td><td class="px-3 py-2 text-right tabular-nums">{{ number_format($row['balance'], 2) }}</td><td class="px-3 py-2">{{ $row['purpose_source'] }}<div class="max-w-xs whitespace-normal text-slate-500">{{ $row['remarks'] }}</div></td><td class="px-3 py-2">{{ $row['recorded_by'] }}</td></tr>
                        @empty<tr><td colspan="10" class="px-3 py-4 text-center text-slate-500">No inventory movements were recorded in this period.</td>@endforelse
                    </tbody></table></div>
                </section>
            </section>
        <?php elseif ($tab === 'audit'): ?>
            <section class="space-y-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Audit Trail Report</p><h2 class="text-lg font-bold text-slate-950">Recorded security activity</h2></div>
                <div class="min-w-0">
                    <x-data-table caption="Audit activity records" min-width="48rem" class="report-table" style="--report-table-offset: 20rem">
<x-slot:head><x-data-table.heading>User</x-data-table.heading>
<x-data-table.heading>Action</x-data-table.heading>
<x-data-table.heading>Module</x-data-table.heading>
<x-data-table.heading>Date / Time</x-data-table.heading>
<x-data-table.heading>Details</x-data-table.heading>
</x-slot:head>

                            @forelse ($auditReport['events'] as $event)
                                <tr class="border-t border-slate-100"><td class="p-3">{{ $event['user'] }}</td><td class="p-3">{{ $event['action'] }}</td><td class="p-3">{{ $event['module'] }}</td><td class="p-3">{{ $event['occurred_at']?->format('M d, Y H:i') }}</td><td class="p-3">{{ $event['summary'] }}</td></tr>
                            @empty
                                <x-data-table.empty :columns="5" title="No audit activity found for this date range." />
                            @endforelse

</x-data-table>
                </div>
            </section>
        <?php elseif ($tab === 'reconciliation'): ?>
            @if ($reconciliationReport)
                @include('reports.partials.reconciliation-annex-11', ['report' => $reconciliationReport])
            @else
                <section class="rounded-lg border border-slate-200 bg-white p-8 text-center shadow-sm"><h2 class="text-base font-semibold text-slate-900">No reconciliation periods yet</h2><p class="mt-1 text-sm text-slate-600">Create a bank reconciliation period to view its Annex 11 summary and export the report.</p></section>
            @endif
            @if (false)
            @if ($reconciliationReport)
                @php($reconciliationPeriod = $reconciliationReport['period'])
                <section class="space-y-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Bank Reconciliation</p>
                            <h2 class="mt-1 text-lg font-bold text-slate-950">{{ $reconciliationPeriod->period_start?->format('F j, Y') }} – {{ $reconciliationPeriod->period_end?->format('F j, Y') }}</h2>
                            <p class="mt-1 text-sm text-slate-500">{{ $reconciliationPeriod->bank_account ?: 'Bank account not specified' }}</p>
                        </div>
                        <span @class(['rounded-full px-3 py-1.5 text-xs font-semibold capitalize', 'bg-emerald-50 text-emerald-700' => $reconciliationPeriod->isApproved(), 'bg-amber-50 text-amber-700' => !$reconciliationPeriod->isApproved()])>
                            {{ str_replace('_', ' ', $reconciliationPeriod->status) }}
                        </span>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        @foreach ([
                            ['Beginning balance', $reconciliationPeriod->opening_balance],
                            ['Deposits', $reconciliationPeriod->calculated_bank_cash_in],
                            ['Withdrawals', $reconciliationPeriod->calculated_bank_cash_out],
                            ['Bank ending balance', $reconciliationPeriod->bank_ending_balance],
                            ['Ledger ending balance', $reconciliationPeriod->financial_ledger_ending_balance],
                            ['Difference', $reconciliationPeriod->reconciliation_difference],
                            ['Transactions', $reconciliationReport['entries']->count()],
                            ['Unresolved items', $reconciliationReport['outstanding']->count()],
                        ] as [$label, $value])
                            <div class="rounded-lg border border-slate-100 bg-slate-50 p-3">
                                <p class="text-xs font-semibold text-slate-500">{{ $label }}</p>
                                <p class="mt-2 text-lg font-bold text-slate-950">{{ is_numeric($value) && !in_array($label, ['Transactions', 'Unresolved items'], true) ? '₱'.number_format((float) $value, 2) : number_format((int) $value) }}</p>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-4 text-sm text-slate-500">
                        <span>Prepared {{ $reconciliationPeriod->preparer?->name ? 'by '.$reconciliationPeriod->preparer->name : '—' }}{{ $reconciliationPeriod->approver?->name ? ' · Approved by '.$reconciliationPeriod->approver->name : '' }}</span>
                        <span>Choose PDF or CSV from Export to download the full report.</span>
                    </div>
                </section>
                @else
                <section class="rounded-lg border border-slate-200 bg-white p-8 text-center shadow-sm">
                    <h2 class="text-base font-semibold text-slate-900">No reconciliation periods yet</h2>
                    <p class="mt-1 text-sm text-slate-600">Create a bank reconciliation period to view its summary and export the report.</p>
                </section>
            @endif
            @endif
        <?php elseif ($tab === 'financial-ledgers' && $reportType !== 'cashbook' && request('tab') !== 'cashbook'): ?>
            <section class="rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col gap-1 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Report Status: Final Auditable Ledger</p><h2 class="text-sm font-bold uppercase text-slate-950">Barangay Financial Audit Summary</h2></div>
                    <p class="text-xs text-slate-400">{{ ucfirst($periodType) }} Cycle: {{ $periodLabel }}</p>
                </div>
                <div class="grid gap-4 border-b border-slate-100 p-5 sm:grid-cols-3">
                    <x-dashboard.summary-card tone="positive" label="Total Reconciled Funds" value="₱{{ number_format($report['summary']['reconciled_total'], 0) }}" description="Cleared in Bank Statement" />
                    <x-dashboard.summary-card tone="warning" label="Total Pending Clearing" value="₱{{ number_format($report['summary']['pending_clearing_total'], 0) }}" description="Direct receipts awaiting audit" />
                    <x-dashboard.summary-card label="Total Verified Receipts" value="₱{{ number_format($report['summary']['verified_total'], 0) }}" description="Verified cash donations in the selected period" />
                </div>
                <div class="border-b border-slate-100 p-5">
                    <h3 class="mb-4 text-xs font-semibold uppercase tracking-wide text-slate-500">Cash Intake Breakdown by Wire Source</h3>
                    @forelse ($report['wire_sources'] as $source)
                        <x-reports.wire-source-bar :source="$source" />
                    @empty
                        <x-dashboard.empty-state message="No cash receipts recorded for this period." />
                    @endforelse
                </div>
                <div class="p-5">
                    <h3 class="mb-4 text-xs font-semibold uppercase tracking-wide text-slate-500">Settled Cash Receipts Ledger</h3>
                    @if ($report['ledger']->isEmpty())
                        <x-dashboard.empty-state message="No cash receipts recorded for this period." />
                    @else
                        <div class="report-scroll-area">
                            @foreach ($report['ledger'] as $row)
                                <x-reports.ledger-row :row="$row" />
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>
        <?php elseif ($tab === 'philanthropy-roster'): ?>
            @include('reports.partials.donor-giving-summary', compact('donorSummary', 'year', 'month', 'search', 'sort', 'periodLabel'))
        <?php elseif ($tab === 'in-kind-audits'): ?>
            @include('reports.partials.in-kind-audit', ['report' => $inKindAudit])
        <?php endif; ?>
    </div>
    <script>
        (() => {
            const menu = document.querySelector('[data-report-type-menu]');
            if (!menu) return;
            const trigger = menu.querySelector('[data-report-type-trigger]');
            const list = menu.querySelector('[data-report-type-list]');
            const input = menu.querySelector('[data-report-type-input]');
            const value = menu.querySelector('#report-type-value');
            const chevron = menu.querySelector('[data-report-type-chevron]');
            const close = () => {
                list.classList.add('hidden');
                trigger.setAttribute('aria-expanded', 'false');
                chevron.classList.remove('rotate-180');
            };
            const open = () => {
                list.classList.remove('hidden');
                trigger.setAttribute('aria-expanded', 'true');
                chevron.classList.add('rotate-180');
            };
            trigger.addEventListener('click', () => trigger.getAttribute('aria-expanded') === 'true' ? close() : open());
            menu.querySelectorAll('[data-report-type-option]').forEach((option) => option.addEventListener('click', () => {
                input.value = option.dataset.value;
                value.textContent = option.dataset.label;
                menu.querySelectorAll('[data-report-type-option]').forEach((item) => item.setAttribute('aria-selected', item === option ? 'true' : 'false'));
                close();
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }));
            document.addEventListener('click', (event) => { if (!menu.contains(event.target)) close(); });
            document.addEventListener('keydown', (event) => { if (event.key === 'Escape') { close(); trigger.focus(); } });
        })();
        (() => {
            const exportMenu = document.querySelector('[data-report-export-menu]');
            if (!exportMenu) return;
            const closeExport = () => {
                exportMenu.removeAttribute('open');
                exportMenu.open = false;
            };
            const closeWhenOutside = (event) => {
                if (!exportMenu.contains(event.target)) closeExport();
            };
            ['pointerdown', 'mousedown', 'focusin', 'change', 'click'].forEach((eventName) => {
                document.addEventListener(eventName, closeWhenOutside, true);
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    closeExport();
                    exportMenu.querySelector('[data-report-export-trigger]')?.focus();
                }
            });
            exportMenu.querySelectorAll('a, button').forEach((option) => {
                if (!option.matches('[data-report-export-trigger]')) {
                    option.addEventListener('click', closeExport, true);
                    option.addEventListener('click', () => window.setTimeout(closeExport, 0));
                }
            });
        })();
    </script>
@endsection
