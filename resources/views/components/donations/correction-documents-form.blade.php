@props(['contribution'])

@php
    $returned = $contribution->isReturnedForCorrection();
    $canResubmit = auth()->user()?->can('resubmit', $contribution) ?? false;
    $verificationErrors = $returned ? $contribution->verificationErrors() : [];
    $documentFields = [
        'official_receipt_document' => ['type' => 'official_receipt', 'label' => 'Official Receipt', 'error' => 'official_receipt_document'],
        'certificate_of_acceptance' => ['type' => 'certificate_of_acceptance', 'label' => 'Certificate of Acceptance', 'error' => 'certificate_of_acceptance'],
        'deed_of_donation' => ['type' => 'deed_of_donation', 'label' => 'Deed of Donation', 'error' => 'deed_of_donation'],
        'bank_transfer_proof' => ['type' => 'bank_transfer_proof', 'label' => 'Bank Deposit / Transfer Proof', 'error' => 'bank_transfer_proof'],
    ];
    $missingDocumentFields = $contribution->document_request_reason
        ? collect($documentFields)
        : collect($documentFields)->filter(fn (array $field): bool => array_key_exists($field['error'], $verificationErrors));
    if ($contribution->document_review_status === 'missing_deed_admin_review' && ! $missingDocumentFields->has('deed_of_donation')) {
        $missingDocumentFields->put('deed_of_donation', $documentFields['deed_of_donation']);
    }
@endphp

@if ($returned && $canResubmit)
    <section class="rounded-xl border border-orange-200 bg-orange-50 p-4 sm:p-5" aria-labelledby="correction-title-{{ $contribution->id }}">
        <div class="flex items-start gap-3">
            <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-orange-100 text-orange-700" aria-hidden="true">!</span>
            <div class="min-w-0">
                <h2 id="correction-title-{{ $contribution->id }}" class="text-sm font-bold text-orange-950">
                    {{ $contribution->document_request_reason ? 'Correction Requested by Admin' : 'Documents Required for Admin Review' }}
                </h2>
                <p class="mt-1 whitespace-pre-line text-sm text-orange-900">{{ $contribution->correctionReason() ?: 'Additional supporting documents are required before this donation can be verified.' }}</p>
            </div>
        </div>

        <form method="POST" action="{{ route('donations.resubmit', $contribution) }}" enctype="multipart/form-data" class="mt-4 space-y-4" data-donation-correction-form>
            @csrf
            @method('PATCH')
            @if (array_key_exists('official_receipt_number', $verificationErrors))
                <div>
                    <label for="correction-official-receipt-number-{{ $contribution->id }}" class="block text-sm font-semibold text-orange-950">Official Receipt Number</label>
                    <input id="correction-official-receipt-number-{{ $contribution->id }}" name="official_receipt_number" value="{{ old('official_receipt_number', $contribution->official_receipt_number) }}" required class="mt-1 block h-10 w-full rounded-lg border-orange-300 bg-white px-3 text-sm focus:border-orange-500 focus:ring-orange-500">
                    @error('official_receipt_number', 'correctionDocuments')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
            @endif

            <div>
                <p class="text-sm font-semibold text-orange-950">Legal Documents / Attachments</p>
                <p class="mt-1 text-xs text-orange-900">Upload the missing or corrected evidence, then resubmit it for Admin verification.</p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    @foreach ($missingDocumentFields as $input => $field)
                        <div>
                            <label for="correction-{{ $input }}-{{ $contribution->id }}" class="block text-sm font-medium text-slate-800">{{ $field['label'] }}</label>
                            <input id="correction-{{ $input }}-{{ $contribution->id }}" name="correction_documents[{{ $field['type'] }}]" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="mt-1 block w-full rounded-lg border border-orange-300 bg-white px-3 py-2 text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-orange-100 file:px-2.5 file:py-1.5 file:text-xs file:font-semibold file:text-orange-800">
                            @error('correction_documents.'.$field['type'], 'correctionDocuments')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    <div>
                        <label for="correction-supporting-evidence-{{ $contribution->id }}" class="block text-sm font-medium text-slate-800">Other Supporting Evidence</label>
                        <input id="correction-supporting-evidence-{{ $contribution->id }}" name="correction_documents[supporting_evidence]" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="mt-1 block w-full rounded-lg border border-orange-300 bg-white px-3 py-2 text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-orange-100 file:px-2.5 file:py-1.5 file:text-xs file:font-semibold file:text-orange-800">
                        @error('correction_documents.supporting_evidence', 'correctionDocuments')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                    </div>
                </div>
                @error('correction_documents', 'correctionDocuments')<p class="mt-2 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3">
                <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-lg bg-orange-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-orange-700">Save &amp; Resubmit for Verification</button>
            </div>
        </form>
    </section>
@endif
