@extends('layouts.app')

@section('title', 'Fund Request Details')
@section('page-title', 'Fund Requests')
@section('page-subtitle', 'Track the request from submission through payment.')

@section('content')
    <div class="mx-auto w-full max-w-4xl space-y-4">
        <div>
            <a href="{{ route('disbursements.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700">Back to Fund Requests</a>
        </div>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:flex-row sm:items-start sm:justify-between sm:px-6">
                <div>
                    <h2 class="text-base font-semibold text-slate-950">Fund Request Details #{{ $disbursement->id }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $disbursement->purpose }}</p>
                </div>
                @php($statusLabel = $disbursement->isVoided()
                    ? 'Cancelled'
                    : ($disbursement->status === 'pending'
                        ? ($review ? 'Pending Approval' : 'Pending Admin Review')
                        : ($disbursement->status === 'approved' ? 'Approved Fund Request' : ucfirst($disbursement->status))))
                <span class="w-fit rounded-full px-3 py-1 text-xs font-semibold {{ $disbursement->status === 'rejected' ? 'bg-red-100 text-red-800' : 'bg-slate-100 text-slate-700' }}">{{ $statusLabel }}</span>
                <span class="sr-only">{{ $disbursement->status }}</span>
            </div>

            <section class="mt-4 rounded-lg border border-slate-200 bg-slate-50 p-3 sm:p-4" aria-labelledby="fund-request-progress-heading" data-testid="fund-request-progress">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 id="fund-request-progress-heading" class="text-sm font-semibold text-slate-950">Request progress</h3>
                        @if ($workflowProgress['outcome'] === 'rejected')
                            <p class="mt-0.5 text-xs text-slate-500">This request was rejected.</p>
                        @elseif ($workflowProgress['outcome'] === 'cancelled')
                            <p class="mt-0.5 text-xs text-slate-500">This request was cancelled.</p>
                        @elseif ($workflowProgress['current_index'] < count($workflowProgress['steps']))
                            <p class="mt-0.5 text-xs text-slate-500">Next step is {{ $workflowProgress['steps'][$workflowProgress['current_index']]['label'] }}.</p>
                        @else
                            <p class="mt-0.5 text-xs text-slate-500">Payment has been recorded.</p>
                        @endif
                    </div>
                    @if ($workflowProgress['outcome'])
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $workflowProgress['outcome'] === 'rejected' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800' }}">{{ ucfirst($workflowProgress['outcome']) }}</span>
                    @endif
                </div>
                <ol class="mt-3 grid grid-cols-2 gap-1.5 sm:grid-cols-5" aria-label="Fund request workflow steps">
                    @foreach ($workflowProgress['steps'] as $index => $step)
                        @php($isCurrent = $workflowProgress['outcome'] === null && ! $step['done'] && $index === $workflowProgress['current_index'])
                        @php($isRejected = $workflowProgress['outcome'] === 'rejected' && $step['key'] === 'decision')
                        @php($isCompleted = $step['done'] && ! $isRejected)
                        @php($stepClasses = $isRejected ? 'border-red-200 bg-red-50 text-red-800' : ($isCompleted ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : ($isCurrent ? 'border-blue-200 bg-blue-50 text-blue-800' : 'border-slate-200 bg-white text-slate-500')))
                        <li class="min-w-0 rounded-md border px-2 py-1.5 {{ $stepClasses }}" data-progress-step="{{ $step['key'] }}" data-progress-state="{{ $isRejected ? 'rejected' : ($isCompleted ? 'completed' : ($isCurrent ? 'current' : 'upcoming')) }}" @if ($isCurrent) aria-current="step" @endif>
                            <div class="flex min-w-0 items-start gap-1.5">
                                <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full {{ $isRejected ? 'bg-red-600 text-white' : ($isCompleted ? 'bg-emerald-600 text-white' : ($isCurrent ? 'bg-blue-600 text-white' : 'bg-slate-200 text-slate-500')) }}" aria-hidden="true">
                                    @if ($isCompleted)
                                        <svg viewBox="0 0 20 20" class="h-3 w-3" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m5 10 3 3 7-7" /></svg>
                                    @else
                                        <span class="text-[9px] font-bold">{{ $index + 1 }}</span>
                                    @endif
                                </span>
                                <span class="min-w-0 break-words text-[11px] font-semibold leading-4">{{ $isRejected ? 'Rejected' : $step['label'] }}</span>
                            </div>
                            @if ($step['at'])
                                <time class="mt-1 block pl-[1.375rem] text-[9px] leading-3 opacity-75" datetime="{{ $step['at']->toIso8601String() }}">{{ $step['at']->format('M d, Y h:i A') }}</time>
                            @elseif ($isCurrent)
                                <span class="mt-1 block pl-[1.375rem] text-[9px] font-medium leading-3">Action needed</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>

            <div class="space-y-5 px-4 py-5 sm:px-6">
            @can('update', $disbursement)
                <div class="flex justify-end">
                    <button type="button" data-open-edit-fund-request class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Edit Fund Request</button>
                </div>
            @endcan

            @canany(['generateVoucher', 'viewVoucher'], $disbursement)
                <div class="mt-4 flex flex-col gap-2 rounded-lg border border-blue-100 bg-blue-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-sm font-semibold text-blue-950">Annex 12 Disbursement Voucher</p>
                        <p class="mt-1 text-xs text-blue-800">Staff generates and prints the Annex 12 voucher for signing. Admin reviews the signed DV after upload.</p>
                    </div>
                    <a href="{{ route('disbursements.voucher', $disbursement) }}" data-confirm-message="Are you sure you want to generate and download the Annex 12 Disbursement Voucher?" data-confirm-title="Generate Disbursement Voucher?" data-confirm-ok-label="Confirm &amp; Download" class="inline-flex w-fit shrink-0 items-center justify-center rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-200" data-testid="generate-disbursement-voucher">{{ filled($disbursement->dv_number) ? 'Print Annex 12 DV' : 'Generate and Print Annex 12 DV' }}</a>
                </div>
            @endcanany

            @if ($disbursement->latestVoucher || $disbursement->status === 'pending')
            <section class="mt-5 border-t border-slate-100 pt-5" aria-labelledby="signed-voucher-heading">
                @if (auth()->user()->hasRole('admin') && ($disbursement->isPending() || $review))
                    <h3 id="signed-voucher-heading" class="mb-3 text-base font-semibold text-slate-950">Admin Review</h3>
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Signed DV and Physical Certification</p>
                @else
                    <h3 id="signed-voucher-heading" class="text-xs font-semibold uppercase tracking-wide text-slate-500">Signed DV and Physical Certification</h3>
                @endif
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        @if ($disbursement->latestVoucher)
                            <p class="mt-1 text-sm font-medium text-slate-900">{{ $disbursement->latestVoucher->original_name }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ strtoupper(pathinfo($disbursement->latestVoucher->original_name, PATHINFO_EXTENSION)) }} · {{ $disbursement->latestVoucher->review_status === 'pending_review' ? 'Pending Admin review' : ucfirst(str_replace('_', ' ', $disbursement->latestVoucher->review_status)) }}</p>
                        @else
                            <p class="mt-1 text-sm text-slate-600">No signed DV has been uploaded.</p>
                        @endif
                    </div>
                    @if ($disbursement->latestVoucher && Storage::disk($disbursement->latestVoucher->disk)->exists($disbursement->latestVoucher->path) && in_array($disbursement->latestVoucher->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true) && auth()->user()->can('viewVoucher', $disbursement))
                        <button type="button" data-signed-voucher-preview data-preview-url="{{ route('disbursements.signed-voucher.preview', $disbursement) }}" data-preview-mime="{{ $disbursement->latestVoucher->mime_type }}" class="inline-flex w-fit items-center justify-center rounded-lg border border-blue-200 bg-white px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50" data-testid="view-signed-voucher">Preview Signed DV <span class="sr-only">View Signed Voucher</span></button>
                    @elseif ($disbursement->latestVoucher)
                        <span class="inline-flex w-fit items-center rounded-lg border border-slate-200 bg-slate-50 px-4 py-2 text-sm font-semibold text-slate-500">Preview unavailable: signed DV file is missing or unsupported.</span>
                    @endif
                </div>

                @if ($review)
                    <p class="mt-3 text-sm font-medium text-emerald-800">
                        Reviewed by {{ $disbursement->latestVoucher?->reviewer?->name ?? 'Former user' }} on
                        <time datetime="{{ $review->occurred_at->toIso8601String() }}">{{ $review->occurred_at->format('M d, Y h:i A') }}</time>
                    </p>
                @elseif (auth()->user()->hasRole('admin') && $disbursement->isPending())
                    @can('review', $disbursement)
                        <p class="mt-3 text-sm text-slate-600">Check the request details, the signed Annex 12 DV, and the Treasurer certification before marking this request as reviewed.</p>
                        <form method="POST" action="{{ route('disbursements.review', $disbursement) }}" class="mt-3">
                            @csrf @method('PATCH')
                            <x-button>Mark as Reviewed</x-button>
                        </form>
                    @else
                        <p class="mt-3 text-sm text-slate-600">
                            @if ((int) $disbursement->requested_by === (int) auth()->id())
                                Another Admin must review and decide this request.
                            @else
                                A generated DV number and an available signed DV are required for Admin review.
                            @endif
                        </p>
                    @endcan
                @endif

                @if ($disbursement->signed_voucher_status === 'missing')
                    <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950" role="status">
                        <p class="font-semibold">Additional documents are required before approval.</p>
                        <p class="mt-1">{{ $disbursement->signed_voucher_request_reason ?: 'Please upload a corrected signed DV.' }}</p>
                    </div>
                @endif

                @can('requestDocuments', $disbursement)
                    <form method="POST" action="{{ route('disbursements.documents.request', $disbursement) }}" class="mt-4 space-y-3 rounded-lg border border-orange-200 bg-orange-50 p-4" data-testid="request-disbursement-documents-form">
                        @csrf @method('PATCH')
                        <div>
                            <label for="missing-document-reason" class="block text-sm font-semibold text-orange-950">Request Missing Documents</label>
                            <p class="mt-1 text-xs text-orange-800">Explain what must be corrected or submitted before this request can be approved.</p>
                            <textarea id="missing-document-reason" name="reason" rows="3" maxlength="2000" required class="mt-2 block w-full rounded-lg border-orange-300 bg-white text-sm" placeholder="Example: Upload a clearer signed DV showing the Treasurer certification."></textarea>
                            <x-form.error name="reason" />
                        </div>
                        <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-orange-700 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-800">Request Documents</button>
                    </form>
                @endcan

                @can('uploadSignedVoucher', $disbursement)
                    <form method="POST" action="{{ route('disbursements.signed-voucher.upload', $disbursement) }}" enctype="multipart/form-data" class="mt-4 space-y-3 rounded-lg border border-amber-200 bg-amber-50 p-4" data-testid="signed-voucher-upload-form">
                        @csrf
                        <div>
                            <label for="signed_voucher" class="block text-sm font-semibold text-amber-950">Upload Signed DV</label>
                            <p class="mt-1 text-xs text-amber-800">Upload signed Annex 12 DV here as supporting evidence for Admin review. PDF, JPG, or PNG up to 10 MB.</p>
                            <input id="signed_voucher" name="signed_voucher" type="file" accept=".pdf,.jpg,.jpeg,.png" required class="mt-2 block w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm text-slate-900">
                            <x-form.error name="signed_voucher" />
                        </div>
                        <label class="flex items-start gap-2 text-sm text-amber-950">
                            <input type="checkbox" name="physical_certification_confirmed" value="1" required class="mt-1 rounded border-amber-400">
                            <span>I confirm the physically signed Treasurer certification is included in this document.</span>
                        </label>
                        <x-form.error name="physical_certification_confirmed" />
                        <div>
                            <label for="certification_notes" class="block text-sm font-medium text-amber-950">Supporting notes (optional)</label>
                            <textarea id="certification_notes" name="certification_notes" rows="2" maxlength="2000" class="mt-1 block w-full rounded-lg border-amber-300 bg-white text-sm"></textarea>
                            <x-form.error name="certification_notes" />
                        </div>
                        <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-amber-700 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-800">Submit Signed DV</button>
                    </form>
                @elseif (auth()->user()->hasRole('staff') && $disbursement->isPending())
                    <p class="mt-4 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm text-slate-600">
                        @if (blank($disbursement->dv_number))
                            Generate the DV first. The Upload Signed DV action will appear after the DV number is assigned.
                        @elseif ($disbursement->latestVoucher && $disbursement->latestVoucher->review_status !== 'missing')
                            The signed DV has been uploaded and is awaiting Admin review.
                        @else
                            Upload Signed DV is unavailable for this request. Only the Staff requester can upload a signed DV while the request is pending.
                        @endif
                    </p>
                @endcan

            </section>
            @endif

            <div class="border-t border-slate-100 pt-5">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Request Details</h3>
                <dl class="mt-3 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Requested Date</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-950">{{ ($disbursement->requested_date ?? $disbursement->created_at)->format('M d, Y') }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Recipient / Payee</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-950">{{ $disbursement->recipient ?? 'Not provided' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Amount</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-950"><x-format.currency :value="$disbursement->amount" prefix="PHP " /></dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Expense Category</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-950">{{ str_replace('_', ' ', ucfirst($disbursement->expense_category ?: 'other')) }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payee Address</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-950">{{ $disbursement->payee_address ?: 'Not provided' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payee TIN</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-950">{{ $disbursement->payee_tin ?: 'Not provided' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Fund Source</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-950">{{ $disbursement->fund_source ?: 'Not provided' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">ObR No.</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-950">{{ $disbursement->obr_number ?: 'Not provided' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">DV No.</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-950">{{ $disbursement->dv_number ?: 'Not assigned for historical record' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Requested By</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-950">{{ $disbursement->requester?->name ?? 'Unknown requester' }}</dd>
                </div>
                <div>
                </dl>
            </div>

            <div class="border-t border-slate-100 pt-5" data-testid="actual-payment-section">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Actual Fund Disbursement</h3>
                        <p class="mt-1 text-sm text-slate-600">Approval authorizes the request; this section records when funds were actually released.</p>
                    </div>
                    <span class="w-fit rounded-full px-2.5 py-1 text-xs font-semibold {{ $disbursement->payment_status === 'disbursed' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">{{ $disbursement->payment_status === 'disbursed' ? 'Disbursed' : 'Not Disbursed' }}</span>
                </div>

                @if ($disbursement->payment)
                    <dl class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4" data-testid="payment-details">
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payment Date</dt><dd class="mt-1 text-sm font-medium text-slate-950">{{ $disbursement->payment->payment_date->format('M d, Y') }}</dd></div>
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Amount Released</dt><dd class="mt-1 text-sm font-medium text-slate-950"><x-format.currency :value="$disbursement->payment->amount" prefix="PHP " /></dd></div>
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Method</dt><dd class="mt-1 text-sm font-medium text-slate-950">{{ match($disbursement->payment->payment_method) { 'bank_transfer' => 'Bank Transfer', 'check' => 'Check', default => 'Cash' } }}</dd></div>
                        <div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Reference</dt><dd class="mt-1 text-sm font-medium text-slate-950">{{ $disbursement->payment->reference_number ?: 'Not provided' }}</dd></div>
                    </dl>
                    @if(in_array($disbursement->payment->payment_method, ['bank_transfer', 'check'], true))<p class="mt-2 text-xs text-slate-500">Reconciliation account: {{ $disbursement->payment->bank_account ?? config('bank_reconciliation.bank_accounts.0') }}</p>@endif
                    <p class="mt-3 text-xs text-slate-500">Released by {{ $disbursement->payment->releaser?->name ?? 'Unknown user' }} on {{ $disbursement->payment->released_at->format('M d, Y h:i A') }}.</p>
                @else
                    <div class="mt-4 rounded-lg border border-slate-200 bg-slate-50 p-4">
                        <div class="flex flex-col gap-1 sm:flex-row sm:justify-between">
                            <p class="text-sm font-semibold text-slate-900">Remaining balance</p>
                            <p class="text-sm font-semibold text-slate-900"><x-format.currency :value="$disbursement->remainingBalance()" prefix="PHP " /> of <x-format.currency :value="$disbursement->amount" prefix="PHP " /></p>
                        </div>
                        @can('recordPayment', $disbursement)
                            <form method="POST" action="{{ route('disbursements.payment.store', $disbursement) }}" enctype="multipart/form-data" class="mt-4 space-y-4" data-testid="record-payment-form" data-cheque-payment-form>
                                @csrf
                                <p class="text-xs text-slate-500">The current workflow records one full payment only. Partial payments are not supported.</p>
                                <div class="grid gap-4 sm:grid-cols-3">
                                    <div>
                                        <label for="payment_date" class="block text-sm font-medium text-slate-700">Payment Date</label>
                                        <input id="payment_date" name="payment_date" type="date" value="{{ old('payment_date', now()->toDateString()) }}" required class="mt-1 block h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                                        <x-form.error name="payment_date" />
                                    </div>
                                    <div>
                                        <label for="payment_amount" class="block text-sm font-medium text-slate-700">Amount Released</label>
                                        <input id="payment_amount" name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount', number_format((float) $disbursement->amount, 2, '.', '')) }}" required class="mt-1 block h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                                        <x-form.error name="amount" />
                                    </div>
                                    <div>
                                        <label for="payment_method" class="block text-sm font-medium text-slate-700">Payment Method</label>
                                        <select id="payment_method" name="payment_method" data-payment-method required class="mt-1 block h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                                            <option value="cash" @selected(old('payment_method') === 'cash')>Cash</option>
                                            <option value="check" @selected(old('payment_method') === 'check')>Check</option>
                                            <option value="bank_transfer" @selected(old('payment_method') === 'bank_transfer')>Bank Transfer</option>
                                        </select>
                                        <x-form.error name="payment_method" />
                                    </div>
                                    <div data-cheque-instrument-field hidden>
                                        <label for="payment_instrument_type" class="block text-sm font-medium text-slate-700">Instrument Type</label>
                                        <select id="payment_instrument_type" name="instrument_type" data-cheque-instrument class="mt-1 block h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200" disabled>
                                            <option value="">Select instrument type</option>
                                            <option value="regular_cheque" @selected(old('instrument_type') === 'regular_cheque')>Regular Cheque</option>
                                            <option value="pdc" @selected(old('instrument_type') === 'pdc')>Post-Dated Cheque (PDC)</option>
                                        </select>
                                        <x-form.error name="instrument_type" />
                                    </div>
                                    <div data-cheque-maturity-field hidden>
                                        <label for="payment_maturity_date" class="block text-sm font-medium text-slate-700">Maturity Date</label>
                                        <input id="payment_maturity_date" name="maturity_date" data-cheque-maturity type="date" value="{{ old('maturity_date') }}" class="mt-1 block h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200" disabled>
                                        <p class="mt-1 text-xs text-slate-500">A PDC cannot be deposited or cleared before its maturity date.</p>
                                        <x-form.error name="maturity_date" />
                                    </div>
                                </div>
                                <div>
                                    <label for="payment_reference" class="block text-sm font-medium text-slate-700">Payment / Check Reference <span class="font-normal text-slate-500">(required for Check or Bank Transfer)</span></label>
                                    <input id="payment_reference" name="reference_number" type="text" value="{{ old('reference_number') }}" class="mt-1 block h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                                    <x-form.error name="reference_number" />
                                </div>
                                <div>
                                    <label for="payment_supporting_document" class="block text-sm font-medium text-slate-700">Withdrawal Slip / Receipt <span class="font-normal text-slate-500">(optional)</span></label>
                                    <input id="payment_supporting_document" name="supporting_document" type="file" accept=".pdf,.jpg,.jpeg,.png" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                    <p class="mt-1 text-xs text-slate-500">PDF, JPG, JPEG, or PNG up to 10 MB.</p>
                                    <x-form.error name="supporting_document" />
                                </div>
                                @if(count(config('bank_reconciliation.bank_accounts', [])) > 1)
                                    <div>
                                        <label for="payment_bank_account" class="block text-sm font-medium text-slate-700">Reconciliation Bank Account <span class="font-normal text-slate-500">(Check or Bank Transfer)</span></label>
                                        <select id="payment_bank_account" name="bank_account" class="mt-1 block h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                                            @foreach(config('bank_reconciliation.bank_accounts', []) as $account)<option value="{{ $account }}" @selected(old('bank_account', config('bank_reconciliation.bank_accounts.0')) === $account)>{{ $account }}</option>@endforeach
                                        </select>
                                        <x-form.error name="bank_account" />
                                    </div>
                                @endif
                                <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Record Actual Payment</button>
                            </form>
                        @elseif ($disbursement->status !== 'approved')
                            <p class="mt-3 text-sm text-slate-600">Actual payment can be recorded only after Admin approval.</p>
                        @endif
                    </div>
                @endif
            </div>

            <div class="mt-6 border-t border-slate-100 pt-5">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Additional Information</h3>
                <dl class="mt-3 grid gap-4 md:grid-cols-2">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Notes / Remarks (Optional)</dt>
                        <dd class="mt-1 whitespace-pre-line text-sm text-slate-700">{{ $disbursement->notes ?? 'Not provided' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Submitted</dt>
                        <dd class="mt-1 text-sm font-medium text-slate-950">{{ $disbursement->created_at->format('M d, Y h:i A') }}</dd>
                    </div>
                </dl>
            </div>

            @if ($disbursement->approved_by)
                <p class="mt-5 text-sm text-slate-600">Approved by {{ $disbursement->approver?->name ?? 'Unknown approver' }} on {{ $disbursement->approved_at?->format('M d, Y h:i A') }}.</p>
            @endif

            @if ($disbursement->rejection_reason)
                <p class="mt-5 text-sm font-semibold text-red-700">Rejected: {{ $disbursement->rejection_reason }}</p>
            @endif

            @if ($disbursement->isVoided())
                <p class="mt-5 text-sm font-semibold text-red-700">Cancelled by {{ $disbursement->voider?->name ?? 'Unknown user' }}. Cancellation Reason: {{ $disbursement->void_reason }}</p>
            @endif
            </div>
        </section>

        @canany(['approve', 'reject'], $disbursement)
            <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-base font-semibold text-slate-950">Admin decision</h2>
                <div class="mt-4 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    @can('approve', $disbursement)
                        <form method="POST" action="{{ route('disbursements.approve', $disbursement) }}" data-confirm-submit="Are you sure you want to approve this request?">
                            @csrf @method('PATCH')
                            <x-button>Approve Request</x-button>
                        </form>
                    @endcan

                    @can('reject', $disbursement)
                        <form method="POST" action="{{ route('disbursements.reject', $disbursement) }}" class="w-full space-y-2 lg:max-w-md">
                            @csrf @method('PATCH')
                            <x-form.label for="rejection_reason">Rejection reason</x-form.label>
                            <textarea id="rejection_reason" name="rejection_reason" rows="3" required maxlength="2000" class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-red-500 focus:ring-red-500">{{ old('rejection_reason') }}</textarea>
                            <x-form.error name="rejection_reason" />
                            <button type="submit" class="rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800">Reject Request</button>
                        </form>
                    @endcan
                </div>
            </section>
        @endcanany
    </div>

    @if ($disbursement->latestVoucher)
        <dialog id="signed-voucher-preview-modal" class="m-auto w-[calc(100%-2rem)] max-w-5xl overflow-hidden rounded-xl border-0 bg-slate-900 p-0 shadow-2xl backdrop:bg-slate-950/70">
            <div class="flex max-h-[90vh] flex-col">
                <div class="flex shrink-0 items-center justify-between gap-4 border-b border-slate-700 bg-slate-900 px-4 py-3 text-white sm:px-6">
                    <div>
                        <h2 class="text-base font-semibold">Signed Voucher Preview</h2>
                        <p class="mt-1 text-xs text-slate-300">Preview only; the original file remains securely stored.</p>
                    </div>
                    <button type="button" data-close-signed-voucher-preview class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-300 hover:bg-slate-800 hover:text-white" aria-label="Close signed voucher preview">&times;</button>
                </div>
                <div class="min-h-0 overflow-auto bg-slate-800 p-3 sm:p-6">
                    <iframe class="hidden h-[72vh] min-h-[420px] w-full rounded-lg bg-white" title="Signed voucher PDF preview" data-signed-voucher-pdf></iframe>
                    <img class="hidden max-h-[72vh] max-w-full rounded-lg object-contain mx-auto" alt="Signed voucher preview" data-signed-voucher-image>
                </div>
            </div>
        </dialog>
    @endif

    @can('update', $disbursement)
        <dialog id="edit-fund-request-modal" class="m-auto w-[calc(100%-2rem)] max-w-3xl overflow-hidden rounded-xl border-0 p-0 shadow-2xl backdrop:bg-slate-950/55" @if($errors->any()) data-reopen="true" @endif>
            <form method="POST" action="{{ route('disbursements.update', $disbursement) }}" class="flex max-h-[86vh] flex-col bg-white">
                @csrf @method('PATCH')
                <input type="hidden" name="_modal" value="edit-fund-request-{{ $disbursement->id }}">
                <header class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                    <div><h2 class="text-lg font-semibold text-slate-950">Edit Fund Request</h2><p class="mt-1 text-sm text-slate-500">Changes are allowed while the request is pending.</p></div>
                    <button type="button" data-close-edit-fund-request class="rounded-lg px-2 py-1 text-2xl leading-none text-slate-500 hover:bg-slate-100" aria-label="Close edit fund request">&times;</button>
                </header>
                <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><label for="edit_amount" class="block text-sm font-medium text-slate-700">Amount</label><input id="edit_amount" name="amount" type="number" step="0.01" min="0.01" required value="{{ old('amount', $disbursement->amount) }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300 text-sm"><x-form.error name="amount" /></div>
                        <div><label for="edit_requested_date" class="block text-sm font-medium text-slate-700">Request Date</label><input id="edit_requested_date" name="requested_date" type="date" required value="{{ old('requested_date', $disbursement->requested_date?->format('Y-m-d')) }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300 text-sm"><x-form.error name="requested_date" /></div>
                        <div><label for="edit_recipient" class="block text-sm font-medium text-slate-700">Recipient / Payee</label><input id="edit_recipient" name="recipient" required value="{{ old('recipient', $disbursement->recipient) }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300 text-sm"><x-form.error name="recipient" /></div>
                        <div><label for="edit_payee_address" class="block text-sm font-medium text-slate-700">Payee Address</label><input id="edit_payee_address" name="payee_address" required value="{{ old('payee_address', $disbursement->payee_address) }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300 text-sm"><x-form.error name="payee_address" /></div>
                        <div><label for="edit_payee_tin" class="block text-sm font-medium text-slate-700">Payee TIN <span class="font-normal text-slate-500">(Optional)</span></label><input id="edit_payee_tin" name="payee_tin" value="{{ $disbursement->payee_tin }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300 text-sm"></div>
                        <div><label for="edit_fund_source" class="block text-sm font-medium text-slate-700">Fund Source</label><select id="edit_fund_source" name="fund_source" required class="mt-1 block h-11 w-full rounded-lg border-slate-300 text-sm"><option value="">Select Fund Source</option>@foreach (config('disbursements.fund_sources', []) as $fundSource)<option value="{{ $fundSource }}" @selected($disbursement->fund_source === $fundSource)>{{ $fundSource }}</option>@endforeach</select><x-form.error name="fund_source" /></div>
                        <div><label for="edit_obr_number" class="block text-sm font-medium text-slate-700">ObR No. <span class="font-normal text-slate-500">(Optional)</span></label><input id="edit_obr_number" name="obr_number" value="{{ $disbursement->obr_number }}" class="mt-1 block h-11 w-full rounded-lg border-slate-300 text-sm"></div>
                    </div>
                    <div><label for="edit_purpose" class="block text-sm font-medium text-slate-700">Purpose</label><textarea id="edit_purpose" name="purpose" rows="3" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ old('purpose', $disbursement->purpose) }}</textarea><x-form.error name="purpose" /></div>
                    <div class="grid gap-4 sm:grid-cols-2"><div><label for="edit_notes" class="block text-sm font-medium text-slate-700">Notes / Remarks (Optional)</label><textarea id="edit_notes" name="notes" rows="2" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ $disbursement->notes }}</textarea></div></div>
                </div>
                <footer class="flex justify-end gap-3 border-t border-slate-200 bg-slate-50 px-5 py-3"><button type="button" data-close-edit-fund-request class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Cancel</button><button type="submit" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Save Changes</button></footer>
            </form>
        </dialog>
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const dialog = document.getElementById('edit-fund-request-modal');
                document.querySelector('[data-open-edit-fund-request]')?.addEventListener('click', () => dialog?.showModal());
                document.querySelectorAll('[data-close-edit-fund-request]').forEach((button) => button.addEventListener('click', () => dialog?.close()));
                if (new URLSearchParams(window.location.search).get('edit') === '1' || @json($errors->any())) dialog?.showModal();
            });
        </script>
    @endcan
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const trigger = document.querySelector('[data-signed-voucher-preview]');
            const dialog = document.getElementById('signed-voucher-preview-modal');
            if (!trigger || !dialog) return;

            const pdf = dialog.querySelector('[data-signed-voucher-pdf]');
            const image = dialog.querySelector('[data-signed-voucher-image]');

            trigger.addEventListener('click', () => {
                const mime = trigger.dataset.previewMime || '';
                pdf.classList.toggle('hidden', mime !== 'application/pdf');
                image.classList.toggle('hidden', mime === 'application/pdf');
                if (mime === 'application/pdf') {
                    pdf.src = trigger.dataset.previewUrl;
                } else {
                    image.src = trigger.dataset.previewUrl;
                }
                dialog.showModal();
            });

            dialog.querySelector('[data-close-signed-voucher-preview]')?.addEventListener('click', () => dialog.close());
            dialog.addEventListener('click', (event) => {
                if (event.target === dialog) dialog.close();
            });
        });
    </script>
@endpush
