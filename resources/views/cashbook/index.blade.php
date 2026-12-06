@extends('layouts.app')

@section('title', 'Cashbook | '.config('dashboard.barangay_name'))
@section('page-title', 'Cashbook')

@section('content')
    <style>
        @media (min-width: 1280px) {
            .cashbook-kpi-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        }
        [data-cashbook-certification] .cashbook-certification-body { max-height: 2000px; opacity: 1; overflow: hidden; transition: max-height 300ms ease-in-out, opacity 200ms ease-in-out; }
        [data-cashbook-certification] details:not([open]) .cashbook-certification-body { max-height: 0; opacity: 0; }
        [data-cashbook-certification] details[open] summary > span:last-child > svg { transform: rotate(180deg); }
    </style>
    <div class="mx-auto max-w-[1440px] space-y-4">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">COA Annex 8 — Cashbook</p>
                <h2 class="mt-1 text-xl font-bold text-slate-950">{{ $barangay_name }}</h2>
                <p class="mt-1 text-sm text-slate-600">Reporting period: {{ $period_label }} <span class="mx-1 text-slate-300">·</span> Barangay Treasurer: {{ $treasurer_name }}</p>
            </div>
            <details class="relative shrink-0" data-report-export-menu>
                <summary class="flex h-10 min-w-[7rem] cursor-pointer list-none items-center justify-between gap-3 rounded-lg border border-slate-300 bg-white px-3 text-left text-sm text-slate-700 shadow-sm transition hover:border-slate-400 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-1" data-report-export-trigger>
                    <span>Export</span><x-icon name="chevron-down" class="h-4 w-4 shrink-0 text-slate-400 transition" />
                </summary>
                <div class="absolute right-0 z-30 mt-2 w-44 rounded-lg border border-slate-200 bg-white p-1 shadow-lg ring-1 ring-slate-950/5">
                    <a class="flex items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700" href="{{ route('cashbook.export.pdf', ['year' => $year, 'month' => $month]) }}" data-report-export-option><x-icon name="document" class="h-4 w-4 text-slate-500" />PDF</a>
                    <a class="flex items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700" href="{{ route('cashbook.export.csv', ['year' => $year, 'month' => $month]) }}" data-report-export-option><x-icon name="clipboard-list" class="h-4 w-4 text-slate-500" />CSV</a>
                    <button type="button" class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-blue-700" onclick="window.print()" data-report-export-option><x-icon name="document" class="h-4 w-4 text-slate-500" />Print</button>
                </div>
            </details>
        </header>

        @if(session('success'))<x-alert type="success">{{ session('success') }}</x-alert>@endif
        @if($errors->any())<x-alert type="error"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></x-alert>@endif

        <section class="cashbook-kpi-grid grid grid-cols-1 gap-3 sm:grid-cols-2" aria-label="Cashbook summary">
            @foreach([
                ['label' => 'Beginning Balance', 'value' => $beginning_balance, 'icon' => 'wallet', 'tone' => 'text-slate-500'],
                ['label' => 'Total Cash In', 'value' => $total_cash_in, 'icon' => 'arrow-trending-up', 'tone' => 'text-emerald-600'],
                ['label' => 'Total Cash Out', 'value' => $total_cash_out, 'icon' => 'arrow-trending-down', 'tone' => 'text-amber-600'],
                ['label' => 'Ending Balance', 'value' => $ending_balance, 'icon' => 'banknotes', 'tone' => 'text-blue-600'],
            ] as $kpi)
                <article class="min-w-0 rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-sm font-medium text-slate-600">{{ $kpi['label'] }}</p>
                        <x-icon :name="$kpi['icon']" class="h-4 w-4 {{ $kpi['tone'] }}" />
                    </div>
                    <p class="mt-2 text-xl font-bold tracking-tight text-slate-950">₱{{ number_format($kpi['value'], 2) }}</p>
                </article>
            @endforeach
        </section>

        <section class="grid grid-cols-1 gap-3 md:grid-cols-2" aria-label="Cash balances">
            <article class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">Cash in Local Treasury</p>
                <p class="mt-1 text-xl font-bold text-slate-950">₱{{ number_format($ending_local_balance, 2) }}</p>
                <p class="mt-1 text-xs text-slate-500">Collections: ₱{{ number_format($local_collections, 2) }} <span class="mx-1 text-slate-300">·</span> Deposits: ₱{{ number_format($local_deposits, 2) }}</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">Cash in Bank — LandBank</p>
                <p class="mt-1 text-xl font-bold text-slate-950">₱{{ number_format($ending_bank_balance, 2) }}</p>
                <p class="mt-1 text-xs text-slate-500">Deposits: ₱{{ number_format($bank_deposits, 2) }} <span class="mx-1 text-slate-300">·</span> Deductions: ₱{{ number_format($bank_outflows, 2) }}</p>
            </article>
        </section>

        <section aria-labelledby="cashbook-transactions-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 id="cashbook-transactions-heading" class="text-base font-bold text-slate-950">Cashbook Transactions</h3>
                <div class="flex flex-wrap items-center gap-2">
                    <form method="GET" action="{{ route('cashbook.index') }}" class="flex items-center gap-2">
                        <label class="sr-only" for="cashbook-period-month">Reporting month</label>
                        <select id="cashbook-period-month" name="month" class="report-filter-select" data-report-autosubmit>
                            @foreach(range(1, 12) as $option)<option value="{{ $option }}" @selected($month === $option)>{{ date('F', mktime(0, 0, 0, $option, 1)) }}</option>@endforeach
                        </select>
                        <label class="sr-only" for="cashbook-period-year">Reporting year</label>
                        <select id="cashbook-period-year" name="year" class="report-filter-select" data-report-autosubmit aria-label="Reporting year">
                            @foreach(range(now()->year - 10, now()->year) as $yearOption)<option value="{{ $yearOption }}" @selected($year === $yearOption)>{{ $yearOption }}</option>@endforeach
                        </select>
                        <button class="sr-only">View period</button>
                    </form>
                    @if(auth()->user()->hasRole('staff'))
                        <a class="ui-button ui-button--secondary h-10 px-4 text-sm" href="{{ route('cashbook.adjusting-entries.create', ['year' => $year, 'month' => $month]) }}"><x-icon name="plus" class="h-4 w-4" />Bank Adjustment</a>
                        <a class="ui-button ui-button--primary h-10 px-4 text-sm shadow-sm" href="{{ route('cashbook.bank-deposits.create', ['year' => $year, 'month' => $month]) }}"><x-icon name="plus" class="h-4 w-4" />Record Bank Deposit</a>
                    @endif
                </div>
            </div>
            <p class="mt-2 flex items-center gap-1.5 text-xs text-slate-500"><span aria-hidden="true" class="text-slate-400">ⓘ</span> Cash Advance and Petty Cash are outside the current system scope.</p>
            @unless($period_ended)
                <p class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">This reporting period is still open. It will remain in Draft until {{ $period_end->format('F j, Y') }}; submission is available after the period ends.</p>
            @endunless
        </section>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-label="COA Annex 8 ledger table">
            <div class="overflow-x-auto">
                <table class="min-w-[1180px] w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold text-slate-600">
                        <tr><th rowspan="2" class="border-b px-3 py-2">Date</th><th rowspan="2" class="border-b px-3 py-2">Particulars</th><th rowspan="2" class="border-b px-3 py-2">Reference No.</th><th colspan="3" class="border-b border-l px-3 py-2 text-center">Cash in Local Treasury</th><th colspan="3" class="border-b border-l px-3 py-2 text-center">Cash in Bank — LandBank</th><th colspan="2" class="border-b border-l px-3 py-2 text-center">Official Annex 8 sections</th></tr>
                        <tr><th class="border-l px-3 py-2 text-right">Collections</th><th class="px-3 py-2 text-right">Deposits</th><th class="px-3 py-2 text-right">Balance</th><th class="border-l px-3 py-2 text-right">Deposits</th><th class="px-3 py-2 text-right">Checks Issued / Bank Deductions</th><th class="px-3 py-2 text-right">Balance</th><th class="border-l px-3 py-2">Cash Advance</th><th class="px-3 py-2">Petty Cash</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr class="bg-slate-50 font-semibold"><td colspan="3" class="px-3 py-2.5">Beginning balance</td><td colspan="2"></td><td class="px-3 py-2.5 text-right">₱{{ number_format($beginning_local_balance, 2) }}</td><td></td><td></td><td class="px-3 py-2.5 text-right">₱{{ number_format($beginning_bank_balance, 2) }}</td><td class="px-3 py-2.5 text-xs text-slate-500">N/A</td><td class="px-3 py-2.5 text-xs text-slate-500">N/A</td></tr>
                        @forelse($rows as $row)
                            <tr class="align-top"><td class="whitespace-nowrap px-3 py-2.5">{{ $row['date']->format('Y-m-d') }}</td><td class="px-3 py-2.5">{{ $row['particulars'] }}<div class="text-xs text-slate-500">{{ $row['source'] }}</div></td><td class="whitespace-nowrap px-3 py-2.5 font-medium">{{ $row['reference'] }}</td><td class="px-3 py-2.5 text-right text-emerald-700">{{ $row['local_collection'] ? '₱'.number_format($row['local_collection'], 2) : '—' }}</td><td class="px-3 py-2.5 text-right text-rose-700">{{ $row['local_deposit'] ? '₱'.number_format($row['local_deposit'], 2) : '—' }}</td><td class="px-3 py-2.5 text-right font-semibold">₱{{ number_format($row['local_balance'], 2) }}</td><td class="px-3 py-2.5 text-right text-emerald-700">{{ $row['bank_deposit'] ? '₱'.number_format($row['bank_deposit'], 2) : '—' }}</td><td class="px-3 py-2.5 text-right text-rose-700">{{ ($row['local_outflow'] + $row['bank_outflow']) ? '₱'.number_format($row['local_outflow'] + $row['bank_outflow'], 2) : '—' }}</td><td class="px-3 py-2.5 text-right font-semibold">₱{{ number_format($row['bank_balance'], 2) }}</td><td class="px-3 py-2.5 text-xs text-slate-500">N/A</td><td class="px-3 py-2.5 text-xs text-slate-500">N/A</td></tr>
                        @empty
                            <tr><td colspan="11" class="px-3 py-8 text-center text-slate-500">No supported cash activity for this period.</td></tr>
                        @endforelse
                        <tr class="bg-slate-50 font-semibold"><td colspan="3" class="px-3 py-2.5">Ending balance</td><td class="px-3 py-2.5 text-right">₱{{ number_format($local_collections, 2) }}</td><td class="px-3 py-2.5 text-right">₱{{ number_format($local_deposits, 2) }}</td><td class="px-3 py-2.5 text-right">₱{{ number_format($ending_local_balance, 2) }}</td><td class="px-3 py-2.5 text-right">₱{{ number_format($bank_deposits, 2) }}</td><td class="px-3 py-2.5 text-right">₱{{ number_format($bank_outflows, 2) }}</td><td class="px-3 py-2.5 text-right">₱{{ number_format($ending_bank_balance, 2) }}</td><td class="px-3 py-2.5 text-xs text-slate-500">N/A</td><td class="px-3 py-2.5 text-xs text-slate-500">N/A</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section data-cashbook-certification class="rounded-xl border border-slate-200 bg-white shadow-sm">
            <details class="group">
                <summary class="flex cursor-pointer items-center justify-between gap-3 px-4 py-3 text-sm font-bold text-slate-950"> <span class="flex items-center gap-2"><x-icon name="clipboard-list" class="h-4 w-4 text-blue-700" />Monthly Certification &amp; Admin Verification</span><span class="flex items-center gap-2"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-slate-700">{{ $certification?->status ? str_replace('_', ' ', $certification->status) : 'draft' }}</span><x-icon name="chevron-down" class="h-4 w-4 text-slate-400 transition-transform duration-200 group-open:rotate-180" /></span></summary>
                <div class="cashbook-certification-body space-y-4 border-t border-slate-200 p-4 sm:p-5">
                    <div class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3">
                        <p class="flex items-center gap-2 text-xs font-bold text-slate-800"><x-icon name="document" class="h-4 w-4 text-slate-500" />Certification Statement</p>
                        <p class="mt-1 text-xs leading-4 text-slate-600">I hereby certify that the foregoing is a correct and complete record of all my collections, deposits/remittances and balances of my accounts in the Cash - In Local Treasury, Cash in Bank, Cash Advances, and Petty Cash as of {{ $period_end->format('F j, Y') }}.</p>
                    </div>
                    <div class="grid gap-2 md:grid-cols-3">
                        <div class="rounded-lg border border-slate-200 bg-white p-3"><x-icon name="users" class="h-4 w-4 text-slate-500" /><p class="mt-2 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Barangay Treasurer</p><p class="mt-1 text-xs font-semibold text-slate-900">{{ $certification?->treasurer_name ?: $treasurer_name }}</p><p class="mt-1 text-[10px] text-slate-500">Responsible official</p></div>
                        <div class="rounded-lg border border-slate-200 bg-white p-3"><x-icon name="document" class="h-4 w-4 text-slate-500" /><p class="mt-2 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Prepared by</p><p class="mt-1 text-xs font-semibold text-slate-900">{{ $certification?->preparer?->name ?: 'Not submitted' }}</p><p class="mt-1 text-[10px] text-slate-500">{{ $certification?->submitted_at?->timezone(config('cashbook.timezone', 'Asia/Manila'))?->format('M j, Y g:i A') ?: 'Awaiting preparation' }}</p></div>
                        <div class="rounded-lg border border-slate-200 bg-white p-3"><x-icon name="shield-check" class="h-4 w-4 text-slate-500" /><p class="mt-2 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Verified by</p><p class="mt-1 text-xs font-semibold text-slate-900">{{ $certification?->verifier?->name ?: 'Pending verification' }}</p><p class="mt-1 text-[10px] text-slate-500">{{ $certification?->verified_at?->timezone(config('cashbook.timezone', 'Asia/Manila'))?->format('M j, Y g:i A') ?: 'Awaiting Admin verification' }}</p></div>
                    </div>
                    @if(auth()->user()->hasRole('staff') && (!$certification || !$certification->isLocked()))
                        <form method="POST" action="{{ route('cashbook.certification.submit') }}" class="space-y-3">
                            @csrf<input type="hidden" name="year" value="{{ $year }}"><input type="hidden" name="month" value="{{ $month }}">
                            <div class="grid gap-3 md:grid-cols-2"><div><label class="block text-[10px] font-bold uppercase tracking-wide text-slate-600">Reporting Period End</label><div class="mt-1 flex h-10 items-center rounded-lg border border-slate-300 bg-slate-50 px-3 text-xs text-slate-700"><x-icon name="document" class="mr-2 h-4 w-4 text-slate-400" />{{ $period_end->format('F j, Y') }}</div></div><div><label for="certification-date" class="block text-[10px] font-bold uppercase tracking-wide text-slate-600">Certification Date</label><input id="certification-date" type="date" name="certification_date" value="{{ $certification?->certification_date?->format('Y-m-d') ?: now()->toDateString() }}" class="mt-1 block h-10 w-full rounded-lg border border-slate-300 px-3 text-xs shadow-sm focus:border-blue-500 focus:ring-blue-500"></div></div>
                            <div><label for="certification-remarks" class="block text-[10px] font-bold uppercase tracking-wide text-slate-600">Remarks (Optional)</label><textarea id="certification-remarks" name="remarks" rows="3" placeholder="Enter additional remarks here..." class="mt-1 block min-h-20 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('remarks') }}</textarea></div>
                            @unless($period_ended)<div class="flex items-start gap-2 rounded-lg border border-blue-100 bg-blue-50 px-3 py-2 text-xs text-blue-800"><x-icon name="alert-circle" class="mt-0.5 h-4 w-4 shrink-0" /> <span><strong>Reporting period is still open.</strong><br>Monthly certification will be available after {{ $period_end->format('F j, Y') }}.</span></div>@endunless
                            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3"><span class="text-xs text-slate-500">{{ $period_ended ? 'Ready for Staff submission' : 'Awaiting reporting period completion' }}</span><button class="ui-button ui-button--primary h-9 px-3 text-xs" @disabled(!$period_ended)><x-icon name="check-circle" class="h-4 w-4" />Submit for Admin verification</button></div>
                        </form>
                    @endif
                    @if(auth()->user()->hasRole('admin') && $certification?->status === 'pending_verification')<div class="flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-3"><form method="POST" action="{{ route('cashbook.certification.verify', $certification) }}">@csrf<input name="remarks" placeholder="Verification remarks" class="rounded-lg border-slate-300 text-sm"><button class="ui-button ui-button--primary">Verify and lock</button></form><form method="POST" action="{{ route('cashbook.certification.return', $certification) }}">@csrf<input name="remarks" placeholder="Correction reason" required class="rounded-lg border-slate-300 text-sm"><button class="ui-button ui-button--secondary">Return for correction</button></form></div>@endif
                </div>
            </details>
        </section>
    </div>

@endsection

@push('scripts')
<script>
(() => {
    const exportMenu = document.querySelector('[data-report-export-menu]');
    if (!exportMenu) return;
    const trigger = exportMenu.querySelector('[data-report-export-trigger]');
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
            trigger?.focus();
        }
    });
    exportMenu.querySelectorAll('[data-report-export-option]').forEach((option) => {
        option.addEventListener('click', closeExport, true);
        option.addEventListener('click', () => window.setTimeout(closeExport, 0));
    });
})();
</script>
@endpush
