@props(['contribution'])

@can('requestDocuments', $contribution)
    @if (! $contribution->isReturnedForCorrection())
    <section class="rounded-xl border border-amber-200 bg-amber-50 p-4" aria-labelledby="request-documents-title-{{ $contribution->id }}">
        <h2 id="request-documents-title-{{ $contribution->id }}" class="text-sm font-bold text-amber-950">Return for Correction</h2>
        <p class="mt-1 text-sm text-amber-900">Tell Staff exactly which document or correction is required. The reason is shown on the Staff details page.</p>
        <form method="POST" action="{{ route('donations.request-documents', $contribution) }}" class="mt-3 space-y-3">
            @csrf
            @method('PATCH')
            <label for="document-request-reason-{{ $contribution->id }}" class="block text-sm font-semibold text-slate-800">Correction reason <span class="text-red-600" aria-hidden="true">*</span></label>
            <textarea id="document-request-reason-{{ $contribution->id }}" name="document_request_reason" rows="3" required maxlength="2000" class="block w-full rounded-lg border-amber-300 bg-white px-3 py-2 text-sm focus:border-amber-500 focus:ring-amber-500" placeholder="Example: Missing Certificate of Acceptance. Please attach the required document before resubmitting.">{{ old('document_request_reason', $contribution->document_request_reason) }}</textarea>
            @error('document_request_reason')<p class="text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            <div class="flex justify-end">
                <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-amber-700">Request Missing Documents</button>
            </div>
        </form>
    </section>
    @endif
@endcan
