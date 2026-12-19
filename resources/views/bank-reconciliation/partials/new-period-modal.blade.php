@if($dedicatedPage ?? false)
<div class="mx-auto max-w-3xl space-y-4">
    <a href="{{ route('bank-reconciliation.reconciliation') }}" class="inline-flex h-10 items-center gap-2 rounded-md border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:border-slate-400 hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2"><span aria-hidden="true">←</span> Back to Bank Transactions</a>
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <form method="POST" action="{{ route('bank-reconciliation.periods.store') }}" enctype="multipart/form-data" data-new-period-form class="bg-white">
@else
<dialog id="new-bank-period-modal" class="m-auto w-[min(44rem,calc(100vw-1.5rem))] rounded-2xl border-0 p-0 shadow-2xl backdrop:bg-slate-950/60" aria-labelledby="new-bank-period-title">
    <form method="POST" action="{{ route('bank-reconciliation.periods.store') }}" enctype="multipart/form-data" data-new-period-form class="flex max-h-[90vh] flex-col overflow-hidden bg-white">
@endif
        @csrf
        <header class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-200 px-5 py-4 sm:px-6">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Reconciliation period</p>
                <h2 id="new-bank-period-title" class="mt-1 text-lg font-bold text-slate-950">Next Reconciliation Period</h2>
                <p class="mt-1 text-sm text-slate-500">Choose the statement month, bank account, and starting balance.</p>
            </div>
            @if(!($dedicatedPage ?? false))<button type="button" data-dialog-close="new-bank-period-modal" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100" aria-label="Close new reconciliation dialog"><x-icon name="x-circle" class="h-5 w-5" /></button>@endif
        </header>

        <div class="min-h-0 flex-1 space-y-5 px-5 py-5 sm:px-6">
            @if($errors->any())
                <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">Please review the highlighted reconciliation details.</div>
            @endif
            <div data-period-state-message hidden class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900" role="status"></div>

            <fieldset class="rounded-xl border border-slate-200 p-4">
                <legend class="px-1 text-sm font-semibold text-slate-900">Statement source</legend>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <label class="flex gap-2 rounded-lg border border-slate-200 p-3 text-sm"><input type="radio" name="statement_source" value="digital" @checked(old('statement_source', 'digital') === 'digital')> <span><strong>Digital Bank Statement</strong><span class="block text-xs font-normal text-slate-500">CSV or XLSX — automatic parsing and suggested matching.</span></span></label>
                    <label class="flex gap-2 rounded-lg border border-slate-200 p-3 text-sm"><input type="radio" name="statement_source" value="scanned" @checked(old('statement_source') === 'scanned')> <span><strong>Scanned Bank Statement</strong><span class="block text-xs font-normal text-slate-500">Scanned PDF copy — local text extraction when available; manual encoding fallback.</span></span></label>
                </div>
                <label class="mt-3 block text-sm font-semibold text-slate-800">Bank statement file (required)
                    <input name="statement" type="file" accept=".csv,.xlsx,.pdf" data-statement-file required class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                </label>
                <p data-statement-file-error hidden class="mt-1 text-xs font-semibold text-rose-700"></p>
                <p class="mt-1 text-xs text-slate-500">Digital: CSV or XLSX only. Scanned: PDF only. Text-based PDFs are parsed locally into transaction rows; image-only PDFs are kept as supporting evidence and require + Add Statement Transaction. No OCR is used. Legacy XLS files are not supported; convert them to XLSX or CSV. Maximum 10 MB.</p>
                <x-form.error name="statement" />
            </fieldset>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-form.label for="reconciliation-month">Month</x-form.label>
                    <select id="reconciliation-month" name="period_month" required data-period-month class="mt-1.5 block h-11 w-full rounded-lg border-slate-300 px-3 text-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="">Select month</option>
                        @for($month = 1; $month <= 12; $month++)
                            <option value="{{ $month }}" data-month-option data-base-label="{{ now()->setMonth($month)->format('F') }}" @selected((int) old('period_month', now()->month) === $month)>{{ now()->setMonth($month)->format('F') }}</option>
                        @endfor
                    </select>
                    <x-form.error name="period_month" />
                </div>
                <div>
                    <x-form.label for="reconciliation-year">Year</x-form.label>
                    <select id="reconciliation-year" name="period_year" required data-period-year class="mt-1.5 block h-11 w-full rounded-lg border-slate-300 px-3 text-sm focus:border-blue-500 focus:ring-blue-500">
                        @for($year = now()->year - 1; $year <= now()->year + 1; $year++)
                            <option value="{{ $year }}" @selected((int) old('period_year', now()->year) === $year)>{{ $year }}</option>
                        @endfor
                    </select>
                    <x-form.error name="period_year" />
                </div>
            </div>

            <div>
                <x-form.label for="reconciliation-bank-account">Bank account</x-form.label>
                <select id="reconciliation-bank-account" name="bank_account" required class="mt-1.5 block h-11 w-full rounded-lg border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    @foreach($bankAccounts as $account)
                        <option value="{{ $account }}" @selected(old('bank_account') === $account)>{{ $account }}</option>
                    @endforeach
                </select>
                <x-form.error name="bank_account" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-form.label for="reconciliation-opening-balance">Starting bank balance</x-form.label>
                    <div class="relative mt-1.5"><span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm font-semibold text-slate-500">₱</span><input id="reconciliation-opening-balance" name="opening_balance" type="number" min="0" step="0.01" required value="{{ old('opening_balance') }}" data-opening-balance class="block h-11 w-full rounded-lg border-slate-300 pl-8 pr-3 text-sm focus:border-blue-500 focus:ring-blue-500"></div>
                    <p data-opening-help class="mt-1 text-xs text-slate-500">Use the actual bank statement or verified bank records for this amount.</p>
                    <x-form.error name="opening_balance" />
                </div>
                <div>
                    <x-form.label for="reconciliation-ending-balance">Ending bank balance</x-form.label>
                    <div class="relative mt-1.5"><span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm font-semibold text-slate-500">₱</span><input id="reconciliation-ending-balance" name="bank_ending_balance" type="number" min="0" step="0.01" value="{{ old('bank_ending_balance') }}" class="block h-11 w-full rounded-lg border-slate-300 pl-8 pr-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"></div>
                    <x-form.error name="bank_ending_balance" />
                </div>
            </div>

            <div data-opening-explanation-wrap>
                <x-form.label for="reconciliation-opening-explanation">Starting balance source</x-form.label>
                <textarea id="reconciliation-opening-explanation" name="opening_balance_explanation" rows="3" class="mt-1.5 block w-full rounded-lg border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" placeholder="Explain where the starting balance was verified when this is the first confirmed period.">{{ old('opening_balance_explanation') }}</textarea>
                <p class="mt-1 text-xs text-slate-500">Required when this account has no previously confirmed reconciliation period.</p>
                <x-form.error name="opening_balance_explanation" />
                <x-form.error name="period_start" />
            </div>
        </div>

        <footer class="flex shrink-0 justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3 sm:px-6">
            @if(!($dedicatedPage ?? false))<button type="button" data-dialog-close="new-bank-period-modal" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>@endif
            <button type="submit" class="rounded-lg bg-slate-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">Create Reconciliation</button>
        </footer>
    </form>
@if($dedicatedPage ?? false)
    </section>
</div>
@else
</dialog>
@endif

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-new-period-form]') || document.querySelector('#new-bank-period-modal form');
    if (!form || form.dataset.startingBalanceInitialized === 'true') return;
    form.dataset.startingBalanceInitialized = 'true';
    const month = form.querySelector('[name="period_month"]');
    const year = form.querySelector('[name="period_year"]');
    const account = form.querySelector('[name="bank_account"]');
    const opening = form.querySelector('[data-opening-balance]');
    const help = form.querySelector('[data-opening-help]');
    const source = form.querySelector('[data-opening-explanation-wrap]');
    const explanation = form.querySelector('[name="opening_balance_explanation"]');
    const options = [...form.querySelectorAll('[data-month-option]')];
    const defaultAccount = @json(config('bank_reconciliation.bank_accounts.0'));
    const asDate = (value) => value ? String(value).slice(0, 10) : null;
    const confirmed = @json($confirmedPeriods ?? []).map((item) => ({
        ...item,
        bank_account: item.bank_account || defaultAccount,
        period_end: asDate(item.period_end),
        ending_balance: item.bank_ending_balance === null ? null : Number(item.bank_ending_balance),
    }));
    const periods = @json($periodRows ?? []).map((item) => ({
        ...item,
        bank_account: item.bank_account || defaultAccount,
        period_start: asDate(item.period_start),
        period_end: asDate(item.period_end),
    }));
    const stateMessage = form.querySelector('[data-period-state-message]');
    const createButton = form.querySelector('button[type="submit"]');
    const statementFile = form.querySelector('[data-statement-file]');
    const statementFileError = form.querySelector('[data-statement-file-error]');
    const currencyInputs = [...form.querySelectorAll('[data-opening-balance], [name="bank_ending_balance"]')];
    const formatCurrencyInput = (input) => {
        const raw = input.value.replace(/[^\d.]/g, '');
        if (raw === '') return;
        input.value = Number(raw).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };
    const normalizeCurrencyInputs = () => currencyInputs.forEach((input) => { input.value = input.value.replace(/,/g, ''); });
    currencyInputs.forEach((input) => {
        input.type = 'text';
        input.inputMode = 'decimal';
        input.dataset.currencyInput = 'true';
        input.addEventListener('blur', () => formatCurrencyInput(input));
        formatCurrencyInput(input);
    });
    const endingBalance = form.querySelector('[name="bank_ending_balance"]');
    if (endingBalance) endingBalance.required = true;
    form.addEventListener('submit', normalizeCurrencyInputs);
    const validateStatementFile = () => {
        if (!statementFile || !statementFile.files[0]) return true;
        const file = statementFile.files[0];
        const extension = file.name.split('.').pop().toLowerCase();
        const valid = ['csv', 'xlsx', 'pdf'].includes(extension);
        if (!valid) {
            statementFile.value = '';
            statementFileError.hidden = false;
            statementFileError.textContent = 'Legacy .xls files are not supported. Convert the statement to .xlsx or .csv before uploading.';
            return false;
        }
        statementFileError.hidden = true;
        statementFileError.textContent = '';
        return true;
    };
    const populateCsvEndingBalance = async () => {
        if (!statementFile?.files[0] || statementFile.files[0].name.toLowerCase().endsWith('.csv') === false) return;
        const text = await statementFile.files[0].text();
        const rows = text.split(/\r?\n/).filter(Boolean).map((row) => row.split(','));
        const headers = rows.shift()?.map((header) => header.trim().toLowerCase()) || [];
        const endingIndex = ['ending_balance', 'bank_ending_balance', 'closing_balance', 'ending bank balance'].map((key) => headers.indexOf(key)).find((index) => index >= 0);
        if (endingIndex === undefined) return;
        const values = rows.map((row) => (row[endingIndex] || '').replace(/,/g, '').trim()).filter(Boolean);
        if (values.length && values.every((value) => value === values[0]) && Number.isFinite(Number(values[0]))) {
            endingBalance.value = Number(values[0]).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            endingBalance.dispatchEvent(new Event('input', { bubbles: true }));
        }
    };
    statementFile?.addEventListener('change', () => { validateStatementFile(); populateCsvEndingBalance(); });
    form.addEventListener('submit', (event) => { if (!validateStatementFile()) event.preventDefault(); });
    const monthLabel = (key) => {
        const [selectedYear, selectedMonth] = key.split('-').map(Number);
        return new Date(Date.UTC(selectedYear, selectedMonth - 1, 1)).toLocaleString('en-US', { month: 'long', year: 'numeric', timeZone: 'UTC' });
    };
    const setHiddenValue = (name, value, disabled) => {
        let hidden = form.querySelector(`[data-period-value="${name}"]`);
        if (disabled) {
            if (!hidden) {
                hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = name;
                hidden.dataset.periodValue = name;
                form.append(hidden);
            }
            hidden.value = value;
        } else {
            hidden?.remove();
        }
    };
    const setPeriodReadOnly = (readOnly) => {
        [month, year].forEach((field) => {
            field.disabled = readOnly;
            field.setAttribute('aria-readonly', readOnly ? 'true' : 'false');
            field.classList.toggle('bg-slate-100', readOnly);
            field.classList.toggle('text-slate-600', readOnly);
            setHiddenValue(field.name, field.value, readOnly);
        });
    };
    const showState = (message, linkPeriodId = null) => {
        if (!stateMessage) return;
        stateMessage.hidden = !message;
        stateMessage.replaceChildren();
        if (!message) return;
        stateMessage.append(document.createTextNode(`${message} `));
        if (linkPeriodId) {
            const link = document.createElement('a');
            link.href = @json(route('bank-reconciliation.periods.show', ['period' => '__PERIOD__']));
            link.href = link.href.replace('__PERIOD__', String(linkPeriodId));
            link.textContent = 'Open existing period';
            link.className = 'font-semibold underline';
            stateMessage.append(link);
        }
    };
    const syncOptions = () => {
        const selectedAccount = account?.value;
        const accountPeriods = periods.filter((item) => item.bank_account === selectedAccount && item.period_start);
        const accountConfirmed = confirmed.filter((item) => item.bank_account === selectedAccount && item.period_end);
        const created = new Map(accountPeriods.map((item) => [item.period_start.slice(0, 7), item]));
        const latestLocked = accountConfirmed.sort((a, b) => b.period_end.localeCompare(a.period_end))[0];
        const expectedNext = latestLocked
            ? new Date(`${latestLocked.period_end}T00:00:00Z`)
            : null;
        if (expectedNext) {
            expectedNext.setUTCDate(1);
            expectedNext.setUTCMonth(expectedNext.getUTCMonth() + 1);
        }
        const expectedKey = expectedNext ? expectedNext.toISOString().slice(0, 7) : null;

        if (expectedKey) {
            const [expectedYear, expectedMonth] = expectedKey.split('-');
            year.value = expectedYear;
            month.value = String(Number(expectedMonth));
            setPeriodReadOnly(true);
        } else {
            setPeriodReadOnly(false);
        }

        options.forEach((option) => {
            const key = `${year.value}-${String(option.value).padStart(2, '0')}`;
            const existing = created.get(key);
            let reason = '';
            if (existing) {
                reason = 'Already Created';
            } else if (expectedKey && key !== expectedKey) {
                reason = key < expectedKey
                    ? `Next required period is ${monthLabel(expectedKey)}`
                    : `Next period is ${monthLabel(expectedKey)}`;
            } else {
                const priorUnfinished = accountPeriods
                    .filter((item) => item.status !== 'locked' && item.status !== 'approved_locked' && item.period_start.slice(0, 7) < key)
                    .sort((a, b) => b.period_start.localeCompare(a.period_start))[0];
                if (priorUnfinished) reason = `Complete the previous period ending ${priorUnfinished.period_end}`;
            }
            option.disabled = Boolean(reason);
            option.textContent = reason ? `${option.dataset.baseLabel} — ${reason}` : option.dataset.baseLabel;
        });
        const expectedRecord = expectedKey ? created.get(expectedKey) : null;
        if (expectedRecord) {
            const statusLabel = expectedRecord.status === 'draft' ? 'Draft' : 'Pending Review';
            showState(`The next reconciliation period is already ${statusLabel}. Resume it instead of creating another period.`, expectedRecord.id);
            if (createButton) createButton.disabled = true;
        } else if (!expectedKey && month?.selectedOptions[0]?.disabled) {
            const firstAvailable = options.find((option) => !option.disabled);
            if (firstAvailable) month.value = firstAvailable.value;
            if (createButton) createButton.disabled = false;
            showState('This is the first reconciliation period for this account. Enter a manually verified opening balance and its source.');
        } else {
            if (createButton) createButton.disabled = false;
            showState('');
        }
    };
    const sync = () => {
        syncOptions();
        const start = month?.value && year?.value ? `${year.value}-${String(month.value).padStart(2, '0')}-01` : null;
        const previousDraft = periods.filter((item) => item.status !== 'locked' && item.status !== 'approved_locked' && item.bank_account === account?.value && item.period_end && start && item.period_end < start).sort((a, b) => b.period_end.localeCompare(a.period_end))[0];
        const previous = confirmed.filter((item) => item.bank_account === account?.value && item.period_end && start && item.period_end < start).sort((a, b) => b.period_end.localeCompare(a.period_end))[0];
        if (previousDraft) {
            opening.readOnly = false;
            opening.classList.remove('bg-slate-100', 'text-slate-600');
            help.textContent = `Complete the previous Draft period ending ${previousDraft.period_end} before creating this period.`;
            source.hidden = false;
            if (explanation) explanation.required = false;
            return;
        }
        if (previous && previous.ending_balance !== null) {
            opening.value = Number(previous.ending_balance).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            opening.readOnly = true;
            opening.setAttribute('aria-readonly', 'true');
            opening.classList.add('bg-slate-100', 'text-slate-600');
            help.textContent = `Automatically carried forward from the locked period ending ${previous.period_end}.`;
            source.hidden = true;
            if (explanation) {
                explanation.required = false;
                explanation.value = '';
            }
            return;
        }
        opening.readOnly = false;
        opening.removeAttribute('aria-readonly');
        opening.classList.remove('bg-slate-100', 'text-slate-600');
        help.textContent = 'Use the actual bank statement or verified bank records for this amount.';
        source.hidden = false;
        if (explanation) explanation.required = true;
    };
    [month, year, account].forEach((field) => field?.addEventListener('change', sync));
    sync();
});
</script>

@if($errors->any() && !($dedicatedPage ?? false))
    <script>document.addEventListener('DOMContentLoaded', () => document.getElementById('new-bank-period-modal')?.showModal());</script>
@endif
