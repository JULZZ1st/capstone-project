@extends('layouts.app')

@section('title', 'Update Cheque Status | '.config('dashboard.barangay_name'))
@section('page-title', 'Update Cheque Status')
@section('page-subtitle', 'Record bank evidence for an eligible cheque status transition.')

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        <a href="{{ route('bank-reconciliation.cheques') }}" class="inline-flex h-10 items-center gap-2 rounded-md border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:border-slate-400 hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2"><span aria-hidden="true">←</span> Back to Bank Transactions</a>

        @if($errors->any())<x-alert type="error"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></x-alert>@endif

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <header class="border-b border-slate-100 px-5 py-4 sm:px-6">
                <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">{{ $direction }} · {{ $chequeNumber }}</p>
                <h2 class="mt-1 text-xl font-bold text-slate-950">Update Cheque Status</h2>
                <p class="mt-1 text-sm text-slate-600">Current status: <span class="font-semibold">{{ $currentStatus }}</span>. Select only the next status supported by the existing cheque workflow.</p>
            </header>
            <form method="POST" enctype="multipart/form-data" action="{{ $formAction }}" class="p-5 sm:p-6" data-cheque-status-form data-cheque-direction="{{ $direction }}">
                @csrf
                <div class="mb-5 grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm sm:grid-cols-3">
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Instrument Type</p><p class="mt-1 font-semibold text-slate-900">{{ $instrumentLabel }}</p></div>
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Amount</p><p class="mt-1 font-semibold tabular-nums text-slate-900">₱{{ number_format($amount, 2) }}</p></div>
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Maturity Date</p><p class="mt-1 font-semibold text-slate-900">{{ $maturityDate ? \Carbon\Carbon::parse($maturityDate)->format('M d, Y') : 'Not recorded' }}</p></div>
                </div>
                @if ($maturityDate)
                    <p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">Post-dated cheques cannot be deposited or cleared before their recorded maturity date.</p>
                @endif
                <div class="space-y-4">
                    <div>
                        <label for="cheque_status" class="block text-sm font-semibold text-slate-700">New Status</label>
                        <select id="cheque_status" name="status" required data-cheque-status-select class="mt-1.5 block h-11 w-full rounded-lg border-slate-300 px-3 pr-10 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            @foreach($availableStatuses as $status)
                                <option value="{{ $status }}" @selected(old('status', $availableStatuses[0] ?? '') === $status)>{{ $status }}</option>
                            @endforeach
                        </select>
                        <p data-cheque-impact class="mt-1 text-xs font-medium text-emerald-700"></p>
                        <x-form.error name="status" />
                    </div>
                    <div>
                        <label for="cheque_status_date" class="block text-sm font-semibold text-slate-700">Status Date</label>
                        <input id="cheque_status_date" name="status_date" type="date" required value="{{ old('status_date', $statusDate) }}" class="mt-1.5 block h-11 w-full rounded-lg border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <x-form.error name="status_date" />
                    </div>
                    <div>
                        <label for="cheque_status_reference" class="block text-sm font-semibold text-slate-700">Supporting Reference</label>
                        <input id="cheque_status_reference" name="status_reference" required value="{{ old('status_reference') }}" class="mt-1.5 block h-11 w-full rounded-lg border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" placeholder="Bank advice, deposit slip, or correction reference">
                        <x-form.error name="status_reference" />
                    </div>
                    <div>
                        <label for="cheque_status_explanation" class="block text-sm font-semibold text-slate-700">Explanation</label>
                        <textarea id="cheque_status_explanation" name="explanation" required rows="4" class="mt-1.5 block min-h-24 w-full rounded-lg border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" placeholder="Explain the status evidence and next action.">{{ old('explanation') }}</textarea>
                        <x-form.error name="explanation" />
                    </div>
                    <div>
                        <label for="cheque_status_document" class="block text-sm font-semibold text-slate-700">Supporting Document <span class="font-normal text-slate-500">(Optional)</span></label>
                        <input id="cheque_status_document" name="supporting_document" type="file" accept=".pdf,.jpg,.jpeg,.png" class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-2.5 file:py-1.5 file:text-xs file:font-semibold file:text-blue-700">
                        <p class="mt-1 text-xs text-slate-500">PDF, JPG, JPEG, or PNG up to 10 MB.</p>
                        <x-form.error name="supporting_document" />
                    </div>
                </div>
                <div class="mt-6 flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-4">
                    <a href="{{ route('bank-reconciliation.cheques') }}" class="ui-button ui-button--secondary">Cancel</a>
                    <button class="ui-button ui-button--primary"><x-icon name="check-circle" class="h-4 w-4" />Save Status</button>
                </div>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const form = document.querySelector('[data-cheque-status-form]');
            if (!form) return;
            const select = form.querySelector('[data-cheque-status-select]');
            const helper = form.querySelector('[data-cheque-impact]');
            const incoming = form.dataset.chequeDirection === 'Incoming';
            const messages = {
                Received: 'No Cashbook posting; incoming funds remain excluded from available cash until cleared.',
                Issued: 'The released payment remains the single Cashbook deduction; clearance will not deduct it again.',
                Deposited: 'No second deposit is posted; incoming funds remain unavailable until clearance is confirmed.',
                'Pending Clearance': incoming ? 'Incoming funds remain excluded from available cash while bank clearance is pending.' : 'The released outgoing payment remains deducted once while the cheque is outstanding.',
                Cleared: incoming ? 'Confirms bank clearance without creating another Cashbook deposit.' : 'Confirms bank clearance without creating another Cashbook deduction.',
                Bounced: 'No automatic Cashbook reversal is posted; use the controlled correction workflow if needed.',
                Cancelled: 'No automatic Cashbook posting or reversal is made; use the controlled correction workflow if needed.'
            };
            const updateImpact = () => { helper.textContent = messages[select.value] || ''; };
            select.addEventListener('change', updateImpact);
            updateImpact();
        })();
    </script>
@endpush
