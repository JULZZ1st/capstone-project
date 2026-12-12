@extends('layouts.app')

@section('title', 'Record Bank Deposit | '.config('dashboard.barangay_name'))
@section('page-title', 'Record Bank Deposit')

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        <a href="{{ route('cashbook.index', ['year' => $year, 'month' => $month]) }}" class="inline-flex h-10 items-center gap-2 rounded-md border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:border-slate-400 hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2">
            <span aria-hidden="true">←</span> Back to Cashbook
        </a>

        @if($errors->any())<x-alert type="error"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></x-alert>@endif

        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <header class="border-b border-slate-100 px-5 py-4 sm:px-6">
                <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Cashbook · {{ date('F Y', mktime(0, 0, 0, $month, 1, $year)) }}</p>
                <h2 class="mt-1 text-xl font-bold text-slate-950">Record Bank Deposit</h2>
                <p class="mt-1 text-sm text-slate-600">Transfer physical Local Treasury collections to LandBank without changing combined cash.</p>
            </header>
            <form method="POST" enctype="multipart/form-data" action="{{ route('cashbook.bank-deposits.store') }}" class="p-5 sm:p-6" data-bank-deposit-form data-available-cash="{{ $availableLocalCash }}">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}"><input type="hidden" name="month" value="{{ $month }}">
                <div class="rounded-lg border border-blue-100 bg-blue-50/60 px-3 py-2.5"><p class="text-xs font-semibold text-slate-700">Available Cash in Local Treasury</p><p class="mt-1 text-2xl font-bold text-blue-800" data-available-cash-display>₱{{ number_format($availableLocalCash, 2) }}</p><p class="mt-1 text-[11px] text-slate-600">Maximum available amount for this deposit</p></div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div><label for="deposit_date" class="block text-sm font-semibold text-slate-700">Deposit Date</label><input id="deposit_date" type="date" name="deposit_date" required value="{{ old('deposit_date', $depositDateDefault->toDateString()) }}" min="{{ $periodStart->toDateString() }}" max="{{ $depositDateMax->toDateString() }}" class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"><p class="mt-1 text-xs text-slate-500">Must fall within {{ $periodStart->format('F j') }}–{{ $periodEnd->format('F j, Y') }} and cannot be future-dated.</p></div>
                    <div><label for="deposit_amount" class="block text-sm font-semibold text-slate-700">Deposit Amount (₱)</label><input id="deposit_amount" type="number" step="0.01" min="0.01" name="amount" required value="{{ old('amount') }}" class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"></div>
                    <div class="md:col-span-2 rounded-lg border border-slate-200 bg-slate-50/60 p-3" data-deposit-effect-panel><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold text-slate-900">Effect on Cash Balances</p><span class="text-xs font-semibold text-slate-500">Internal transfer</span></div><div class="mt-2 space-y-1.5 text-xs"><div class="flex justify-between"><span class="text-slate-600">Cash in Local Treasury</span><strong class="text-rose-600" data-local-effect>−₱0.00</strong></div><div class="flex justify-between"><span class="text-slate-600">Cash in Bank — LandBank</span><strong class="text-emerald-600" data-bank-effect>+₱0.00</strong></div><div class="flex justify-between border-t border-slate-200 pt-1.5"><span class="text-slate-600">Remaining Local Treasury balance</span><strong class="text-blue-700" data-remaining-local>₱{{ number_format($availableLocalCash, 2) }}</strong></div></div><p class="mt-2 text-[11px] text-slate-500">Combined cash balance remains unchanged.</p></div>
                    <div><label for="deposit_reference_number" class="block text-sm font-semibold text-slate-700">Deposit Slip / Bank Reference Number</label><input id="deposit_reference_number" name="reference_number" required value="{{ old('reference_number') }}" class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"></div>
                    <div><label for="deposit_bank_account" class="block text-sm font-semibold text-slate-700">Bank Account</label><select id="deposit_bank_account" name="bank_account" required class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 pr-10 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">@foreach(config('bank_reconciliation.bank_accounts', []) as $account)<option value="{{ $account }}" @selected(old('bank_account', config('bank_reconciliation.bank_accounts.0')) === $account)>{{ $account }}</option>@endforeach</select></div>
                    <div class="md:col-span-2"><label for="source_contribution_id" class="block text-sm font-semibold text-slate-700">Source of Funds</label><select id="source_contribution_id" name="source_contribution_id" required class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 pr-10 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"><option value="">Select undeposited cash collections</option>@foreach($cashDonationSources as $source)<option value="{{ $source['id'] }}" data-source-remaining="{{ $source['remaining'] }}" @selected((string) old('source_contribution_id') === (string) $source['id'])>{{ $source['reference'] }} · {{ $source['donor'] }} · Remaining ₱{{ number_format($source['remaining'], 2) }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">Only verified physical cash donations with remaining undeposited balances are listed.</p></div>
                    <div class="md:col-span-2"><label for="remarks" class="block text-sm font-semibold text-slate-700">Remarks <span class="font-normal text-slate-500">(optional)</span></label><textarea id="remarks" name="remarks" class="mt-1.5 min-h-24 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('remarks') }}</textarea></div>
                    <div class="md:col-span-2"><label for="supporting_document" class="block text-sm font-semibold text-slate-700">Validated Deposit Slip (Required)</label><input id="supporting_document" type="file" name="supporting_document" accept=".pdf,.jpg,.jpeg,.png" required class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm"><p class="mt-1 text-xs text-slate-500">PDF, JPG, or PNG up to 10 MB.</p></div>
                </div>
                <div class="mt-6 flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-4"><a href="{{ route('cashbook.index', ['year' => $year, 'month' => $month]) }}" class="ui-button ui-button--secondary">Cancel</a><button class="ui-button ui-button--primary"><x-icon name="check-circle" class="h-4 w-4" />Record Bank Deposit</button></div>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const form = document.querySelector('[data-bank-deposit-form]');
            if (!form) return;

            const amount = form.querySelector('#deposit_amount');
            const source = form.querySelector('#source_contribution_id');
            const available = Number.parseFloat(form.dataset.availableCash) || 0;
            const localEffect = form.querySelector('[data-local-effect]');
            const bankEffect = form.querySelector('[data-bank-effect]');
            const remaining = form.querySelector('[data-remaining-local]');
            const formatter = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2 });

            const updatePreview = () => {
                const selected = source.options[source.selectedIndex];
                const sourceRemaining = selected?.dataset.remaining ? Number.parseFloat(selected.dataset.remaining) : available;
                const max = Math.min(available, sourceRemaining || available);
                amount.max = max.toFixed(2);
                const entered = Math.max(0, Number.parseFloat(amount.value) || 0);
                localEffect.textContent = `−${formatter.format(entered)}`;
                bankEffect.textContent = `+${formatter.format(entered)}`;
                remaining.textContent = formatter.format(Math.max(0, available - entered));
            };

            amount.addEventListener('input', updatePreview);
            source.addEventListener('change', updatePreview);
            updatePreview();
        })();
    </script>
@endpush
