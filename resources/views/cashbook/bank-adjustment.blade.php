@extends('layouts.app')

@section('title', 'Bank Adjustment | '.config('dashboard.barangay_name'))
@section('page-title', 'Bank Adjustment')

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        <a href="{{ route('cashbook.index', ['year' => $year, 'month' => $month]) }}" class="inline-flex h-10 items-center gap-2 rounded-md border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:border-slate-400 hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2">
            <span aria-hidden="true">←</span> Back to Cashbook
        </a>

        @if($errors->any())<x-alert type="error"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></x-alert>@endif

        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <header class="border-b border-slate-100 px-5 py-4 sm:px-6">
                <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Cashbook · {{ date('F Y', mktime(0, 0, 0, $month, 1, $year)) }}</p>
                <h2 class="mt-1 text-xl font-bold text-slate-950">Add Bank Adjustment</h2>
                <p class="mt-1 text-sm text-slate-600">Record LandBank interest, service charges, or withholding tax with its supporting reference.</p>
            </header>
            <form method="POST" enctype="multipart/form-data" action="{{ route('cashbook.adjusting-entries.store') }}" class="p-5 sm:p-6" data-bank-adjustment-form>
                @csrf
                <input type="hidden" name="year" value="{{ $year }}"><input type="hidden" name="month" value="{{ $month }}">
                <div class="grid gap-4 md:grid-cols-2">
                    <div><label for="transaction_date" class="block text-sm font-semibold text-slate-700">Transaction Date</label><input id="transaction_date" type="date" name="transaction_date" value="{{ old('transaction_date', $transactionDateDefault->toDateString()) }}" min="{{ $periodStart->toDateString() }}" max="{{ $transactionDateMax->toDateString() }}" required class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"><p class="mt-1 text-xs text-slate-500">Must fall within {{ $periodStart->format('F j') }}–{{ $periodEnd->format('F j, Y') }} and cannot be future-dated.</p></div>
                    <div><label for="adjustment_type" class="block text-sm font-semibold text-slate-700">Adjustment Type</label><select id="adjustment_type" name="adjustment_type" required class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 pr-10 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"><option value="bank_interest" @selected(old('adjustment_type', 'bank_interest') === 'bank_interest')>Bank Interest Earned (+)</option><option value="bank_charge" @selected(old('adjustment_type') === 'bank_charge')>Bank Service Charge (-)</option><option value="bank_tax" @selected(old('adjustment_type') === 'bank_tax')>Withholding Tax (-)</option></select></div>
                    <div><label for="reference_number" class="block text-sm font-semibold text-slate-700">Bank Reference Number</label><input id="reference_number" name="reference_number" value="{{ old('reference_number') }}" required class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"></div>
                    <div><label for="amount" class="block text-sm font-semibold text-slate-700">Amount (₱)</label><input id="amount" name="amount" value="{{ old('amount') }}" inputmode="decimal" min="0.01" step="0.01" required class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"></div>
                    <div><label for="description" class="block text-sm font-semibold text-slate-700">Particulars</label><input id="description" name="description" value="{{ old('description') }}" required class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"></div>
                    <div><label for="bank_account" class="block text-sm font-semibold text-slate-700">Bank Account</label><input id="bank_account" name="bank_account" value="{{ old('bank_account', config('bank_reconciliation.bank_accounts.0')) }}" readonly class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 bg-slate-50 px-3 text-sm text-slate-600 shadow-sm"></div>
                    <div class="md:col-span-2 rounded-lg border border-emerald-200 bg-emerald-50/70 p-3" data-adjustment-effect-panel><div class="flex items-center justify-between gap-3"><div><p class="text-sm font-semibold text-slate-900">Effect on Cash in Bank</p><p class="text-xs text-slate-600" data-adjustment-effect-description>Increases the bank book balance</p></div><strong class="text-sm font-bold text-emerald-600" data-adjustment-effect-value aria-live="polite">+₱0.00</strong></div></div>
                    <div class="md:col-span-2"><label for="explanation" class="block text-sm font-semibold text-slate-700">Explanation</label><textarea id="explanation" name="explanation" required class="mt-1.5 min-h-28 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('explanation') }}</textarea></div>
                    <div class="md:col-span-2"><label for="supporting_evidence" class="block text-sm font-semibold text-slate-700">Supporting Evidence <span class="font-normal text-slate-500">(optional)</span></label><input id="supporting_evidence" type="file" name="supporting_evidence" accept=".pdf,.jpg,.jpeg,.png" class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm"></div>
                </div>
                <input type="hidden" name="direction" value="inflow">
                <div class="mt-6 flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-4"><a href="{{ route('cashbook.index', ['year' => $year, 'month' => $month]) }}" class="ui-button ui-button--secondary">Cancel</a><button class="ui-button ui-button--primary"><x-icon name="check-circle" class="h-4 w-4" />Save Bank Adjustment</button></div>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const form = document.querySelector('[data-bank-adjustment-form]');
            if (!form) return;

            const type = form.querySelector('#adjustment_type');
            const amount = form.querySelector('#amount');
            const panel = form.querySelector('[data-adjustment-effect-panel]');
            const description = form.querySelector('[data-adjustment-effect-description]');
            const value = form.querySelector('[data-adjustment-effect-value]');
            const formatter = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2 });

            const updateEffect = () => {
                const increase = type.value === 'bank_interest';
                const numericAmount = Number.parseFloat(amount.value) || 0;
                const color = increase ? 'emerald' : 'rose';
                const otherColor = increase ? 'rose' : 'emerald';
                panel.classList.remove('border-emerald-200', 'bg-emerald-50/70', 'border-rose-200', 'bg-rose-50/70');
                panel.classList.add(increase ? 'border-emerald-200' : 'border-rose-200', increase ? 'bg-emerald-50/70' : 'bg-rose-50/70');
                description.textContent = increase ? 'Increases the bank book balance' : 'Deducts from the bank book balance';
                value.classList.remove(`text-${otherColor}-600`);
                value.classList.add(`text-${color}-600`);
                value.textContent = `${increase ? '+' : '-'}${formatter.format(numericAmount)}`;
            };

            type.addEventListener('change', updateEffect);
            amount.addEventListener('input', updateEffect);
            updateEffect();
        })();
    </script>
@endpush
