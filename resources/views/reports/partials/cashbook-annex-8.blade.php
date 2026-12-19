@php
    $certification = $report['certification'];
    $statusLabel = $certification?->status ? str_replace('_', ' ', $certification->status) : 'draft';
    $money = fn ($value) => '₱'.number_format((float) $value, 2);
@endphp

<style>
    @media (min-width: 1280px) { .report-cashbook-kpi-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
</style>

<section class="space-y-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" data-report-cashbook-annex8>
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">COA Annex 8 — Cashbook</p>
            <h2 class="mt-1 text-xl font-bold text-slate-950">{{ $report['barangay_name'] }}</h2>
            <p class="mt-1 text-sm text-slate-600">Reporting period: {{ $report['period_label'] }} · Barangay Treasurer: {{ $report['treasurer_name'] }}</p>
        </div>
        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-slate-700">{{ ucfirst($statusLabel) }}</span>
    </header>

    <section class="report-cashbook-kpi-grid grid grid-cols-1 gap-3 sm:grid-cols-2" aria-label="Cashbook summary">
        @foreach ([['Beginning Balance', $report['beginning_balance'], 'wallet', 'text-slate-500'], ['Total Cash In', $report['total_cash_in'], 'arrow-trending-up', 'text-emerald-600'], ['Total Cash Out', $report['total_cash_out'], 'arrow-trending-down', 'text-amber-600'], ['Ending Cash Balance', $report['ending_balance'], 'banknotes', 'text-blue-600']] as [$label, $value, $icon, $tone])
            <article class="min-w-0 rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex items-center justify-between gap-2"><p class="text-sm font-medium text-slate-600">{{ $label }}</p><x-icon :name="$icon" class="h-4 w-4 {{ $tone }}" /></div>
                <p class="mt-2 text-xl font-bold tracking-tight text-slate-950">{{ $money($value) }}</p>
            </article>
        @endforeach
    </section>

    <section class="overflow-hidden rounded-xl border border-slate-200" aria-label="COA Annex 8 ledger table">
        <div class="border-b border-slate-200 px-4 py-3"><h3 class="text-base font-bold text-slate-950">Cashbook Ledger</h3><p class="mt-1 text-xs text-slate-500">Cash Advance and Petty Cash are outside the current system scope.</p></div>
        <div class="overflow-x-auto">
            <table class="min-w-[1180px] w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold text-slate-600">
                    <tr><th rowspan="2" class="border-b px-3 py-2">Date</th><th rowspan="2" class="border-b px-3 py-2">Particulars</th><th rowspan="2" class="border-b px-3 py-2">Reference No.</th><th colspan="3" class="border-b border-l px-3 py-2 text-center">Cash in Local Treasury</th><th colspan="3" class="border-b border-l px-3 py-2 text-center">Cash in Bank — LandBank</th><th colspan="2" class="border-b border-l px-3 py-2 text-center">Official Annex 8 sections</th></tr>
                    <tr><th class="border-l px-3 py-2 text-right">Collections</th><th class="px-3 py-2 text-right">Deposits</th><th class="px-3 py-2 text-right">Balance</th><th class="border-l px-3 py-2 text-right">Deposits</th><th class="px-3 py-2 text-right">Checks Issued / Bank Deductions</th><th class="px-3 py-2 text-right">Balance</th><th class="border-l px-3 py-2">Cash Advance</th><th class="px-3 py-2">Petty Cash</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr class="bg-slate-50 font-semibold"><td colspan="3" class="px-3 py-2.5">Beginning balance</td><td colspan="2"></td><td class="px-3 py-2.5 text-right">{{ $money($report['beginning_local_balance']) }}</td><td></td><td></td><td class="px-3 py-2.5 text-right">{{ $money($report['beginning_bank_balance']) }}</td><td class="px-3 py-2.5 text-xs text-slate-500">N/A</td><td class="px-3 py-2.5 text-xs text-slate-500">N/A</td></tr>
                    @forelse ($report['rows'] as $row)
                        <tr class="align-top"><td class="whitespace-nowrap px-3 py-2.5">{{ $row['date']->format('Y-m-d') }}</td><td class="px-3 py-2.5">{{ $row['particulars'] }}<div class="text-xs text-slate-500">{{ $row['source'] }}</div></td><td class="whitespace-nowrap px-3 py-2.5 font-medium">{{ $row['reference'] }}</td><td class="px-3 py-2.5 text-right text-emerald-700">{{ $row['local_collection'] ? $money($row['local_collection']) : '—' }}</td><td class="px-3 py-2.5 text-right text-rose-700">{{ $row['local_deposit'] ? $money($row['local_deposit']) : '—' }}</td><td class="px-3 py-2.5 text-right font-semibold">{{ $money($row['local_balance']) }}</td><td class="px-3 py-2.5 text-right text-emerald-700">{{ $row['bank_deposit'] ? $money($row['bank_deposit']) : '—' }}</td><td class="px-3 py-2.5 text-right text-rose-700">{{ $row['bank_outflow'] ? $money($row['bank_outflow']) : '—' }}</td><td class="px-3 py-2.5 text-right font-semibold">{{ $money($row['bank_balance']) }}</td><td class="px-3 py-2.5 text-xs text-slate-500">N/A</td><td class="px-3 py-2.5 text-xs text-slate-500">N/A</td></tr>
                    @empty
                        <tr><td colspan="11" class="px-3 py-8 text-center text-slate-500">No supported cash activity for this period.</td></tr>
                    @endforelse
                    <tr class="bg-slate-50 font-semibold"><td colspan="3" class="px-3 py-2.5">Ending balance</td><td class="px-3 py-2.5 text-right">{{ $money($report['local_collections']) }}</td><td class="px-3 py-2.5 text-right">{{ $money($report['local_deposits']) }}</td><td class="px-3 py-2.5 text-right">{{ $money($report['ending_local_balance']) }}</td><td class="px-3 py-2.5 text-right">{{ $money($report['bank_deposits']) }}</td><td class="px-3 py-2.5 text-right">{{ $money($report['bank_outflows']) }}</td><td class="px-3 py-2.5 text-right">{{ $money($report['ending_bank_balance']) }}</td><td class="px-3 py-2.5 text-xs text-slate-500">N/A</td><td class="px-3 py-2.5 text-xs text-slate-500">N/A</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <p class="text-xs text-slate-500">Official monthly COA Annex 8 preview. Manage period certifications in the Cashbook module.</p>
</section>
