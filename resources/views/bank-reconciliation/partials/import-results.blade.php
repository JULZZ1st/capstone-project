@php($importResults = session('bank_import_results'))
@if(is_array($importResults) && ! empty($importResults['duplicates']))
    <section class="rounded-xl border border-amber-200 bg-white p-4 shadow-sm" aria-labelledby="bank-import-results-heading" data-bank-import-results>
        <div class="flex items-start gap-3">
            <span class="mt-0.5 text-amber-600" aria-hidden="true">⚠</span>
            <div>
                <h2 id="bank-import-results-heading" class="font-bold text-slate-950">Bank Statement Import Results</h2>
                <p class="mt-1 text-sm font-semibold text-rose-700">Import rejected</p>
                <p class="text-sm text-slate-600">Duplicate transactions detected. No financial records were created.</p>
            </div>
        </div>
        <div class="mt-4 grid gap-3 sm:grid-cols-3">
            <div class="rounded-lg border border-slate-200 p-3"><p class="text-xs font-semibold text-slate-500">Rows Submitted</p><p class="mt-1 text-xl font-bold text-slate-900">{{ number_format((int) $importResults['rows_submitted']) }}</p></div>
            <div class="rounded-lg border border-slate-200 p-3"><p class="text-xs font-semibold text-slate-500">Duplicates Detected</p><p class="mt-1 text-xl font-bold text-rose-600">{{ number_format((int) $importResults['duplicates_detected']) }}</p></div>
            <div class="rounded-lg border border-slate-200 p-3"><p class="text-xs font-semibold text-slate-500">Records Imported</p><p class="mt-1 text-xl font-bold text-slate-900">{{ number_format((int) $importResults['records_imported']) }}</p></div>
        </div>
        <div class="mt-4 flex items-center justify-between gap-3">
            <h3 class="font-bold text-slate-900">Duplicate Transactions</h3>
            <span class="text-xs text-slate-500" data-duplicate-summary>Showing {{ min(5, count($importResults['duplicates'])) }} of {{ count($importResults['duplicates']) }}</span>
        </div>
        <div class="mt-2 overflow-x-auto rounded-lg border border-slate-200">
            <table class="min-w-[58rem] w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-3 py-2">Transaction Date</th><th class="px-3 py-2">Reference</th><th class="px-3 py-2">Type</th><th class="px-3 py-2 text-right">Amount</th><th class="px-3 py-2">Duplicate Reason</th><th class="px-3 py-2">Existing Matching Record</th><th class="px-3 py-2">Status</th></tr></thead>
                <tbody>
                    @foreach(collect($importResults['duplicates']) as $duplicate)
                        <tr data-duplicate-row class="border-t border-slate-100 align-top">
                            <td class="whitespace-nowrap px-3 py-3">{{ IlluminateSupportCarbon::parse($duplicate['transaction_date'])->format('M d, Y') }}</td>
                            <td class="px-3 py-3 font-semibold">{{ $duplicate['reference_number'] ?: '—' }}</td>
                            <td class="px-3 py-3 capitalize">{{ $duplicate['transaction_type'] }}</td>
                            <td class="whitespace-nowrap px-3 py-3 text-right font-semibold">₱{{ number_format((float) $duplicate['amount'], 2) }}</td>
                            <td class="min-w-64 px-3 py-3 text-slate-600">{{ $duplicate['reason'] }}</td>
                            <td class="min-w-56 px-3 py-3 text-slate-600">@if($duplicate['existing_record']){{ $duplicate['existing_record']['reference_number'] ?: $duplicate['existing_record']['statement_id'] }} · {{ $duplicate['existing_record']['description'] }}@else Not available; uploaded row reference retained @endif</td>
                            <td class="px-3 py-3"><span class="rounded-full bg-rose-100 px-2.5 py-1 text-xs font-semibold text-rose-700">Duplicate</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if(count($importResults['duplicates']) > 5)
            <div class="mt-3 flex items-center justify-end gap-2 text-xs text-slate-600" data-duplicate-pagination>
                <button type="button" data-duplicate-prev class="rounded border border-slate-300 px-2 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Previous</button>
                <span data-duplicate-pages class="px-2"></span>
                <button type="button" data-duplicate-next class="rounded border border-slate-300 px-2 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Next</button>
            </div>
        @endif
        <p class="mt-3 text-xs text-slate-500">ⓘ Correct the duplicate entries before importing the statement again. Rejected rows remain traceable in the import validation result and audit trail; they do not affect Cashbook balances or report totals.</p>
    </section>
@endif
@push('scripts')
<script>
(() => {
    const panel = document.querySelector('[data-bank-import-results]');
    const pagination = panel?.querySelector('[data-duplicate-pagination]');
    if (!panel || !pagination) return;
    const rows = [...panel.querySelectorAll('[data-duplicate-row]')];
    const pageSize = 5;
    let page = 1;
    const pageCount = Math.max(1, Math.ceil(rows.length / pageSize));
    const render = () => {
        rows.forEach((row, index) => row.classList.toggle('hidden', Math.floor(index / pageSize) + 1 !== page));
        panel.querySelector('[data-duplicate-summary]').textContent = `Showing ${Math.min((page - 1) * pageSize + 1, rows.length)}–${Math.min(page * pageSize, rows.length)} of ${rows.length}`;
        pagination.querySelector('[data-duplicate-pages]').textContent = `${page} / ${pageCount}`;
        pagination.querySelector('[data-duplicate-prev]').disabled = page === 1;
        pagination.querySelector('[data-duplicate-next]').disabled = page === pageCount;
    };
    pagination.querySelector('[data-duplicate-prev]').addEventListener('click', () => { page = Math.max(1, page - 1); render(); });
    pagination.querySelector('[data-duplicate-next]').addEventListener('click', () => { page = Math.min(pageCount, page + 1); render(); });
    render();
})();
</script>
@endpush
