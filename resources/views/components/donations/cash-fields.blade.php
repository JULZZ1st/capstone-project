@props(['active' => true, 'donors'])

<section
    class="space-y-4 border-t border-slate-100 pt-4"
    data-contribution-section="cash"
    data-cash-fields
    @hidden(! $active)
>
    <div class="flex items-center gap-2">
        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-50 text-blue-700"><x-icon name="banknotes" class="h-4 w-4" /></span>
        <div>
            <h3 class="text-sm font-semibold text-slate-950">Cash Donation Details</h3>
            <p class="text-xs text-slate-500">Enter the details of the cash contribution received.</p>
        </div>
    </div>
    <x-donations.donor-select
        id="cash_donor_id"
        :donors="$donors"
        :selected="old('donor_id')"
    />
    <div class="grid gap-4 md:grid-cols-2">
        <div>
            <x-form.label for="amount">Donation Amount</x-form.label>
            <div class="relative mt-1">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm font-medium text-slate-500">PHP</span>
                <input
                    id="amount"
                    name="amount"
                    type="number"
                    value="{{ old('amount') }}"
                    step="0.01"
                    min="0.01"
                    inputmode="decimal"
                    placeholder="0.00"
                    required
                    class="block w-full rounded-md border-slate-300 py-2 pl-12 pr-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
                    @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror
                >
            </div>
            <x-form.error name="amount" />
        </div>
        <div>
            <x-form.label for="payment_method">How was the donation received?</x-form.label>
            <x-form.custom-select id="payment_method" name="payment_method" placeholder="Select how it was received" data-payment-method aria-label="How was the donation received?">
                <option value="">Select method</option>
                @foreach (collect(config('donations.payment_methods'))->except('money_order')->all() as $value => $label)
                    <option value="{{ $value }}" @selected(old('payment_method') === $value)>{{ $label }}</option>
                @endforeach
            </x-form.custom-select>
            <x-form.error name="payment_method" />
        </div>
        <div>
            <x-form.label for="cash_received_at">Date Received</x-form.label>
            <input id="cash_received_at" name="received_at" type="date" value="{{ old('received_at', now()->toDateString()) }}" required class="mt-1 block w-full rounded-md border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            <x-form.error name="received_at" />
        </div>
        <div data-payment-method-field="check" hidden>
            <x-form.label for="check_number">Check Number</x-form.label>
            <input id="check_number" name="check_number" type="text" value="{{ old('check_number') }}" placeholder="Enter check number" disabled class="mt-1 block w-full rounded-md border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            <x-form.error name="check_number" />
        </div>
        <div data-payment-method-field="check" hidden>
            <x-form.label for="bank_name">Issuing Bank Name</x-form.label>
            <input id="bank_name" name="bank_name" type="text" value="{{ old('bank_name') }}" placeholder="Enter bank name" disabled class="mt-1 block w-full rounded-md border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            <x-form.error name="bank_name" />
        </div>
        <div data-payment-method-field="check" hidden>
            <x-form.label for="check_date">Check Date</x-form.label>
            <input id="check_date" name="check_date" type="date" value="{{ old('check_date') }}" disabled class="mt-1 block w-full rounded-md border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            <x-form.error name="check_date" />
        </div>
        <div data-payment-method-field="check" hidden class="md:col-span-2">
            <x-form.label for="instrument_type">Instrument Type</x-form.label>
            <select id="instrument_type" name="instrument_type" data-cheque-instrument class="mt-1 block h-10 w-full rounded-lg border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" disabled>
                <option value="">Select instrument type</option>
                <option value="regular_cheque" @selected(old('instrument_type') === 'regular_cheque')>Regular Cheque</option>
                <option value="pdc" @selected(old('instrument_type') === 'pdc')>Post-Dated Cheque (PDC)</option>
            </select>
            <x-form.error name="instrument_type" />
        </div>
        <div data-cheque-maturity-field hidden class="md:col-span-2">
            <x-form.label for="maturity_date">Maturity Date</x-form.label>
            <input id="maturity_date" name="maturity_date" data-cheque-maturity type="date" value="{{ old('maturity_date') }}" disabled class="mt-1 block w-full rounded-md border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            <p class="mt-1 text-xs text-slate-500">A PDC cannot be deposited or cleared before its maturity date.</p>
            <x-form.error name="maturity_date" />
        </div>
        <div data-payment-method-field="check" hidden>
            <x-form.label for="check_photo">Upload Check Photo <span class="font-normal text-slate-400">(optional)</span></x-form.label>
            <input id="check_photo" name="check_photo" type="file" accept="image/jpeg,image/png,image/webp" disabled class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-2.5 file:py-1.5 file:text-xs file:font-semibold file:text-blue-700">
            <p class="mt-1 text-xs text-slate-500">Optional. JPG, PNG, or WEBP up to 10 MB.</p>
            <x-form.error name="check_photo" />
        </div>
        <div data-payment-method-field="check" hidden>
            <x-form.label for="check_supporting_document">Cheque/PDC supporting document <span class="font-normal text-slate-400">(optional)</span></x-form.label>
            <input id="check_supporting_document" name="check_supporting_document" type="file" accept=".pdf,.jpg,.jpeg,.png" disabled class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-2.5 file:py-1.5 file:text-xs file:font-semibold file:text-blue-700">
            <p class="mt-1 text-xs text-slate-500">Optional supporting document. PDF, JPG, JPEG, or PNG up to 10 MB.</p>
            <x-form.error name="check_supporting_document" />
        </div>
        <div data-payment-method-field="bank_transfer" hidden data-reference-field class="md:col-span-2">
            <x-form.label for="reference_number" data-reference-label>Bank Reference / Trace Number</x-form.label>
            <input
                id="reference_number"
                name="reference_number"
                type="text"
                value="{{ old('reference_number') }}"
                data-reference-number
                placeholder="Enter bank reference number"
                disabled
                class="mt-1 block w-full rounded-md border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
                @error('reference_number') aria-invalid="true" aria-describedby="reference_number-error" @enderror
            >
            <x-form.error name="reference_number" />
        </div>
        <div data-payment-method-field="bank_transfer" hidden>
            <x-form.label for="registered_bank_account">Target Barangay Bank Account</x-form.label>
            <select id="registered_bank_account" name="registered_bank_account" disabled class="mt-1 block h-10 w-full rounded-lg border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                <option value="">Select bank account</option>
                @foreach (config('bank_reconciliation.bank_accounts', []) as $bankAccount)
                    <option value="{{ $bankAccount }}" @selected(old('registered_bank_account') === $bankAccount)>{{ $bankAccount }}</option>
                @endforeach
            </select>
            <x-form.error name="registered_bank_account" />
        </div>
        <div data-payment-method-field="bank_transfer" hidden>
            <x-form.label for="bank_deposit_date">Actual Bank Deposit Date</x-form.label>
            <input id="bank_deposit_date" name="bank_deposit_date" type="date" value="{{ old('bank_deposit_date') }}" disabled class="mt-1 block w-full rounded-md border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            <x-form.error name="bank_deposit_date" />
        </div>
    </div>
    <div>
        <x-form.label for="cash_notes">Notes <span class="font-normal text-slate-400">(optional)</span></x-form.label>
        <textarea id="cash_notes" name="notes" rows="2" class="mt-1 block w-full rounded-lg border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('notes') }}</textarea>
        <x-form.error name="notes" />
    </div>
    <x-donations.cash-documents />
</section>
