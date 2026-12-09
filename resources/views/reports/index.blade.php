@extends('layouts.app')

@section('title', 'Report Generator | '.config('dashboard.barangay_name'))
@section('page-title', 'Report Generator')
@section('page-subtitle', 'Compact operational reports built from current system records.')

@section('content')
    @php
        $tabs = [
            'financial' => 'Financial Report',
            'inventory' => 'Inventory Report',
            'audit' => 'Audit Trail Report',
            'reconciliation' => 'Reconciliation Report',
            'financial-ledgers' => 'Financial Ledgers',
            'in-kind-audits' => 'In-Kind Audits',
            'philanthropy-roster' => 'Philanthropy Roster',
        ];
        $tabs = array_intersect_key($tabs, array_flip(($allowedTabs ?? collect())->all()));
        $periodTabs = ['financial', 'inventory', 'financial-ledgers', 'in-kind-audits', 'philanthropy-roster'];
        $periodType = request('period_type', 'monthly');
        $date = request('date', now()->toDateString());
        $periodId = request('period_id', $reconciliationPeriods->first()?->id);
        $exportParams = ['year' => $year, 'month' => $month, 'period_type' => $periodType, 'date' => $date, 'search' => $search, 'sort' => $sort];
        if ($periodType === 'quarterly') $exportParams['quarter'] = $quarter;
        if ($tab === 'audit') $exportParams = ['from' => $from, 'to' => $to, 'search' => $search, 'sort' => $sort];
        if ($tab === 'reconciliation') $exportParams = ['period_id' => $periodId];
        $exportRoutes = [
            'financial' => ['reports.financial.pdf', 'reports.financial.csv'],
            'inventory' => ['reports.inventory.pdf', 'reports.inventory.csv'],
            'audit' => ['reports.audit.pdf', 'reports.audit.csv'],
            'reconciliation' => ['reports.reconciliation.pdf', 'reports.reconciliation.csv'],
            'financial-ledgers' => ['reports.financial-ledgers.pdf', 'reports.financial-ledgers.csv'],
            'in-kind-audits' => ['reports.in-kind-audits.pdf', 'reports.in-kind-audits.csv'],
            'philanthropy-roster' => ['reports.philanthropy-roster.pdf', 'reports.philanthropy-roster.csv'],
        ];
    @endphp
    <div class="report-page flex min-h-0 flex-col gap-4" data-report-shell>
        <div class="sr-only" data-report-loading role="status" aria-live="polite">Updating report…</div>
        <div class="report-toolbar flex shrink-0 flex-wrap items-end gap-2">
            <form method="GET" action="{{ route('reports.index') }}" class="flex min-w-0 flex-1 flex-wrap items-end gap-2" data-report-filter-form>
                <div class="min-w-48 flex-1 sm:max-w-64">
                    <label for="report-type" class="sr-only">Report Type</label>
                    <select id="report-type" name="tab" class="report-filter-select w-full" data-report-type data-default-year="{{ now()->year }}" data-default-month="{{ now()->month }}" data-default-quarter="{{ (int) ceil(now()->month / 3) }}" data-default-date="{{ now()->toDateString() }}">
                        @foreach ($tabs as $key => $label)<option value="{{ $key }}" @selected($tab === $key)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                @if (in_array($tab, $periodTabs, true))
                    <div><label for="report-period-type" class="sr-only">Report period</label><select id="report-period-type" name="period_type" class="report-filter-select" data-report-autosubmit><option value="monthly" @selected($periodType === 'monthly')>Monthly</option><option value="quarterly" @selected($periodType === 'quarterly')>Quarterly</option><option value="daily" @selected($periodType === 'daily')>Daily</option><option value="yearly" @selected($periodType === 'yearly')>Yearly</option></select></div>
                    @if ($periodType === 'daily')
                        <div><label for="report-date" class="sr-only">Report date</label><input id="report-date" name="date" type="date" value="{{ $date }}" class="report-filter-input" data-report-autosubmit></div>
                    @else
                        @if ($periodType === 'monthly')
                            <div><label for="report-month" class="sr-only">Month</label><select id="report-month" name="month" class="report-filter-select" data-report-autosubmit>@foreach(range(1, 12) as $monthOption)<option value="{{ $monthOption }}" @selected($month === $monthOption)>{{ date('F', mktime(0, 0, 0, $monthOption, 1)) }}</option>@endforeach</select></div>
                        @elseif ($periodType === 'quarterly')
                            <div><label for="report-quarter" class="sr-only">Quarter</label><select id="report-quarter" name="quarter" class="report-filter-select" data-report-autosubmit>@foreach(range(1, 4) as $quarterOption)<option value="{{ $quarterOption }}" @selected($quarter === $quarterOption)>Q{{ $quarterOption }}</option>@endforeach</select></div>
                        @endif
                        <div><label for="report-year" class="sr-only">Year</label><select id="report-year" name="year" class="report-filter-select" data-report-autosubmit>@foreach(range(now()->year - 10, now()->year) as $yearOption)<option value="{{ $yearOption }}" @selected($year === $yearOption)>{{ $yearOption }}</option>@endforeach</select></div>
                    @endif
                @elseif ($tab === 'audit')
                    <div><label for="audit-from" class="block text-xs font-semibold text-slate-600">From</label><input id="audit-from" name="from" type="date" value="{{ $from }}" class="report-filter-input mt-1" data-report-autosubmit></div>
                    <div><label for="audit-to" class="block text-xs font-semibold text-slate-600">To</label><input id="audit-to" name="to" type="date" value="{{ $to }}" class="report-filter-input mt-1" data-report-autosubmit></div>
                @elseif ($tab === 'reconciliation' && $reconciliationPeriods->isNotEmpty())
                    <div class="w-full shrink-0 sm:w-64"><label for="reconciliation-period" class="block text-xs font-semibold text-slate-600">Period</label><select id="reconciliation-period" name="period_id" class="report-filter-select mt-1 w-full px-4" data-report-autosubmit>@foreach($reconciliationPeriods as $periodOption)<option value="{{ $periodOption->id }}" @selected((int)$periodId === $periodOption->id)>{{ $periodOption->period_start?->format('Y-m-d') }} – {{ $periodOption->period_end?->format('Y-m-d') }}</option>@endforeach</select></div>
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
            @if ($tab !== 'reconciliation' || $reconciliationPeriods->isNotEmpty())
                <details class="relative shrink-0">
                    <summary class="ui-button ui-button--primary min-h-10 cursor-pointer list-none px-4">Export</summary>
                    <div class="absolute right-0 z-30 mt-2 w-36 rounded-lg border border-slate-200 bg-white p-1 shadow-lg">
                        <a href="{{ route($exportRoutes[$tab][0], $exportParams) }}" onclick="return confirm('Do you want to download this PDF report?');" class="block rounded-md px-3 py-2 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700">PDF</a>
                        <a href="{{ route($exportRoutes[$tab][1], $exportParams) }}" onclick="return confirm('Do you want to download this CSV report?');" class="block rounded-md px-3 py-2 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700">CSV</a>
                    </div>
                </details>
            @endif
        </div>
        @if ($tab === 'financial')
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
        @elseif ($tab === 'inventory')
            <section class="space-y-5 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 bg-gradient-to-r from-emerald-50 via-white to-white px-5 py-4">
                    <div class="flex items-center gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700" aria-hidden="true">
                            <x-icon name="archive" class="h-5 w-5" />
                        </span>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Inventory Report</p>
                            <h2 class="mt-0.5 text-lg font-bold text-slate-950">{{ $inventoryReport['period_label'] }}</h2>
                            <p class="mt-0.5 text-sm text-slate-500">Stock levels, movements, and item condition</p>
                        </div>
                    </div>
                    <span class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600">
                        {{ $inventoryReport['items']->count() }} {{ \Illuminate\Support\Str::plural('item', $inventoryReport['items']->count()) }}
                    </span>
                </div>
                <div class="grid gap-3 px-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ([['In-kind Received', $inventoryReport['movement_totals']['in_kind_received']], ['Stock-in', $inventoryReport['movement_totals']['stock_in']], ['Stock-out', $inventoryReport['movement_totals']['stock_out']], ['Current Stock', $inventoryReport['movement_totals']['current_stock']], ['Low Items', $inventoryReport['movement_totals']['low_stock']], ['Critical Items', $inventoryReport['movement_totals']['critical_stock']], ['Expired Items', $inventoryReport['movement_totals']['expired']]] as [$label, $value])
                        <div @class([
                            'rounded-lg border p-3',
                            'border-amber-200 bg-amber-50/70' => $label === 'Low Items',
                            'border-rose-200 bg-rose-50/70' => in_array($label, ['Critical Items', 'Expired Items'], true),
                            'border-slate-100 bg-slate-50' => !in_array($label, ['Low Items', 'Critical Items', 'Expired Items'], true),
                        ])>
                            <p class="text-xs font-semibold text-slate-500">{{ $label }}</p>
                            <p class="mt-2 text-xl font-bold text-slate-950">{{ is_float($value) ? number_format($value, 2) : number_format($value) }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="min-w-0 px-5 pb-5">
                    <x-data-table caption="Inventory report records" min-width="47rem" class="report-table" style="--report-table-offset: 27rem">
<x-slot:head><x-data-table.heading>Item</x-data-table.heading>
<x-data-table.heading>Category</x-data-table.heading>
<x-data-table.heading align="right">Current Stock</x-data-table.heading>
<x-data-table.heading align="right">Minimum Reserve</x-data-table.heading>
<x-data-table.heading>Status</x-data-table.heading>
<x-data-table.heading>Expires</x-data-table.heading>
</x-slot:head>

                            @forelse ($inventoryReport['items'] as $item)
                                <tr class="border-t border-slate-100 hover:bg-slate-50/70">
                                    <td class="p-3 font-medium text-slate-900">{{ $item->name }}</td>
                                    <td class="p-3 text-slate-600">{{ config('inventory.categories.'.$item->category, $item->category) }}</td>
                                    <td class="data-table__number font-semibold text-slate-900">{{ number_format((float) $item->current_quantity, 2) }} {{ $item->unit }}</td>
                                    <td class="data-table__number">{{ number_format((float) $item->minimum_reserve_quantity, 2) }}</td>
                                    <td class="p-3"><x-inventory.status-badge :status="$item->stockStatus()" /></td>
                                    <td class="p-3 text-slate-600">{{ $item->expires_at?->format('M d, Y') ?? '—' }}</td>
                                </tr>
                            @empty
                                <x-data-table.empty :columns="6" title="No inventory items found." />
                            @endforelse

</x-data-table>
                </div>
            </section>
        @elseif ($tab === 'audit')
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
        @elseif ($tab === 'reconciliation')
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
        @elseif ($tab === 'financial-ledgers')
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
        @elseif ($tab === 'philanthropy-roster')
            @include('reports.partials.donor-giving-summary', compact('donorSummary', 'year', 'month', 'search', 'sort', 'periodLabel'))
        @elseif ($tab === 'in-kind-audits')
            @include('reports.partials.in-kind-audit', ['report' => $inKindAudit])
        @endif
    </div>
@endsection
