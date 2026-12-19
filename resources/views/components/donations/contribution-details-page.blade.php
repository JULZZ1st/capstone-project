@props(['contribution'])

@php
    $creatorName = $contribution->creator?->name ?? trim(($contribution->creator?->first_name ?? '').' '.($contribution->creator?->last_name ?? ''));
    $value = $contribution->isCash() ? $contribution->amount : $contribution->items_sum_estimated_value;
    $modalId = 'contribution-details-'.$contribution->id;
    $attachmentsModalId = 'view-contribution-attachments-'.$contribution->id;
    $previewModalId = 'view-contribution-preview-'.$contribution->id;
    $documentLabel = fn ($evidence) => str($evidence->document_type)->replace('_', ' ')->title();
    $returnedForCorrection = $contribution->isReturnedForCorrection();
    $needsDocuments = $contribution->needsDocuments();
    $statusMeta = match (true) {
        $returnedForCorrection => ['label' => 'Returned for Correction', 'class' => 'bg-orange-100 text-orange-800 ring-orange-200'],
        $needsDocuments => ['label' => 'Needs Documents', 'class' => 'bg-orange-100 text-orange-800 ring-orange-200'],
        in_array($contribution->status, ['pending', 'received'], true) => ['label' => 'Pending Verification', 'class' => 'bg-amber-100 text-amber-800 ring-amber-200'],
        $contribution->status === 'verified' => ['label' => 'Verified', 'class' => 'bg-emerald-100 text-emerald-800 ring-emerald-200'],
        $contribution->status === 'rejected' => ['label' => 'Rejected', 'class' => 'bg-red-100 text-red-800 ring-red-200'],
        default => config("donations.statuses.{$contribution->status}", ['label' => ucfirst((string) $contribution->status), 'class' => 'bg-slate-100 text-slate-800 ring-slate-200']),
    };
@endphp

<div class="mx-auto w-full max-w-5xl space-y-4">
    <a href="{{ route('donations.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700">Back to Donations Portal</a>
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <header class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 bg-white px-4 py-4 sm:px-6"><div class="min-w-0"><h1 id="{{ $modalId }}-title" class="text-xl font-bold text-slate-950">Contribution Details</h1><p class="mt-0.5 text-sm text-slate-500">{{ $contribution->receipt_number ?? '#'.str_pad((string) $contribution->id, 5, '0', STR_PAD_LEFT) }}</p></div><span class="ui-status-badge {{ $statusMeta['class'] }}" data-donation-status="{{ $contribution->status }}">{{ $statusMeta['label'] }}</span></header>

        <div class="space-y-4 px-4 py-4 sm:px-6 sm:py-5">
            @if ($returnedForCorrection || $needsDocuments)
                <section class="rounded-xl border border-orange-200 bg-orange-50 p-4 sm:p-5" role="alert" aria-labelledby="correction-alert-title-{{ $contribution->id }}">
                    <h2 id="correction-alert-title-{{ $contribution->id }}" class="text-sm font-bold text-orange-950">{{ $returnedForCorrection ? 'Correction Requested by Admin' : 'Documents Required for Admin Review' }}</h2>
                    <p class="mt-1 whitespace-pre-line text-sm text-orange-900">{{ $contribution->correctionReason() ?: 'Additional supporting documents are required before this donation can be verified.' }}</p>
                </section>
            @elseif ($contribution->status === 'rejected')
                <section class="rounded-xl border border-rose-200 bg-rose-50 p-4 sm:p-5" role="alert" aria-labelledby="rejected-alert-title-{{ $contribution->id }}">
                    <h2 id="rejected-alert-title-{{ $contribution->id }}" class="text-sm font-bold text-rose-950">Donation Rejected</h2>
                    <p class="mt-1 text-sm text-rose-900">This donation is terminal in the current workflow. No rejection reason was saved by the existing rejection action.</p>
                </section>
            @endif

            <section class="rounded-xl border border-blue-100 bg-blue-50/70 p-4 sm:p-5" aria-label="Donation summary"><div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><div class="flex min-w-0 items-center gap-3"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-700"><x-icon name="users" class="h-4 w-4" /></span><div class="min-w-0"><p class="text-xs text-slate-500">Donor</p><p class="truncate font-semibold text-slate-950">{{ $contribution->donor->full_name }}</p><p class="truncate text-xs text-slate-500">{{ $contribution->donor->contact_number ?: 'No contact number' }}</p></div></div><div class="flex min-w-0 items-center gap-3"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-700"><x-icon name="gift" class="h-4 w-4" /></span><div class="min-w-0"><p class="text-xs text-slate-500">Contribution Type</p><p class="truncate font-semibold text-slate-950">{{ config("donations.types.{$contribution->type}") }}</p></div></div><div class="flex min-w-0 items-center gap-3"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-700"><x-icon name="banknotes" class="h-4 w-4" /></span><div class="min-w-0"><p class="text-xs text-slate-500">{{ $contribution->isCash() ? 'Amount' : 'Items' }}</p><p class="truncate font-semibold text-slate-950">{{ $contribution->isCash() ? 'PHP '.number_format((float) $contribution->amount, 2) : $contribution->items_count.' '.\Illuminate\Support\Str::plural('item', $contribution->items_count) }}</p>@if(!$contribution->isCash() && $value !== null)<p class="truncate text-xs text-slate-500">Est. PHP {{ number_format((float) $value, 2) }}</p>@endif</div></div><div class="flex min-w-0 items-center gap-3"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-700"><x-icon name="clock" class="h-4 w-4" /></span><div class="min-w-0"><p class="text-xs text-slate-500">Date Received</p><p class="truncate font-semibold text-slate-950">{{ optional($contribution->received_at)->format('M d, Y') ?? 'Not set' }}</p></div></div></div><div class="mt-4 grid gap-4 border-t border-blue-100 pt-4 sm:grid-cols-2"><div class="flex min-w-0 items-center gap-3"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-700"><x-icon name="users" class="h-4 w-4" /></span><div class="min-w-0"><p class="text-xs text-slate-500">Logged By</p><p class="truncate font-semibold text-slate-950">{{ $creatorName ?: 'System' }}</p></div></div>@if($contribution->isCash())<div class="flex min-w-0 items-center gap-3"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-700"><x-icon name="wallet" class="h-4 w-4" /></span><div class="min-w-0"><p class="text-xs text-slate-500">How Donation Was Received</p><p class="truncate font-semibold text-slate-950">{{ $contribution->paymentMethodLabel() }}</p></div></div>@endif</div></section>

            <section class="mt-4 rounded-xl border border-slate-200 bg-white" aria-labelledby="{{ $modalId }}-info-title"><div class="flex items-center gap-2 border-b border-slate-200 px-4 py-3"><span class="flex h-7 w-7 items-center justify-center rounded-md bg-blue-50 text-blue-700"><x-icon name="document" class="h-4 w-4" /></span><h3 id="{{ $modalId }}-info-title" class="text-sm font-bold text-slate-900">Donation Information</h3></div><dl class="grid gap-x-6 gap-y-4 px-4 py-4 text-sm sm:grid-cols-2"><div><dt class="text-xs font-semibold text-slate-500">Donation ID (System-Generated)</dt><dd class="mt-1 font-medium text-slate-900">{{ $contribution->receipt_number ?? 'Not provided' }}</dd></div>@if($contribution->isCash())<div><dt class="text-xs font-semibold text-slate-500">Official Receipt Number</dt><dd class="mt-1 font-medium text-slate-900">{{ $contribution->official_receipt_number ?? 'Not provided' }}</dd></div>@if($contribution->reference_number)<div><dt class="text-xs font-semibold text-slate-500">Bank Reference Number</dt><dd class="mt-1 font-medium text-slate-900">{{ $contribution->reference_number }}</dd></div>@endif @if($contribution->payment_method === 'check')<div><dt class="text-xs font-semibold text-slate-500">Check Number</dt><dd class="mt-1 font-medium text-slate-900">{{ $contribution->check_number ?? 'Not provided' }}</dd></div><div><dt class="text-xs font-semibold text-slate-500">Bank Name</dt><dd class="mt-1 font-medium text-slate-900">{{ $contribution->bank_name ?? 'Not provided' }}</dd></div>@endif @if($contribution->registered_bank_account)<div><dt class="text-xs font-semibold text-slate-500">Registered Bank Account</dt><dd class="mt-1 font-medium text-slate-900">{{ $contribution->registered_bank_account }}</dd></div>@endif @else<div><dt class="text-xs font-semibold text-slate-500">Donation Purpose</dt><dd class="mt-1 font-medium text-slate-900">{{ $contribution->purpose_type === 'specific' ? ($contribution->purpose_name ?: 'Specific purpose') : 'General Barangay Use' }}</dd></div>@endif @if($contribution->notes)<div class="sm:col-span-2"><dt class="text-xs font-semibold text-slate-500">Notes</dt><dd class="mt-1 whitespace-pre-line font-medium text-slate-900">{{ $contribution->notes }}</dd></div>@endif @if($contribution->document_review_status === 'missing_deed_admin_review')<div class="sm:col-span-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"><dt class="font-semibold">Missing Deed — Admin Review</dt><dd class="mt-1">Staff explanation: {{ $contribution->deed_decline_reason }}</dd></div>@endif</dl></section>

            @if ($contribution->isCash() && ($contribution->check_date || $contribution->bank_deposit_date))
                <section class="mt-4 rounded-xl border border-slate-200 bg-white p-4">
                    <h3 class="text-sm font-bold text-slate-900">Payment Timing</h3>
                    <dl class="mt-3 grid gap-4 text-sm sm:grid-cols-2">
                        @if ($contribution->check_date)
                            <div><dt class="text-xs font-semibold text-slate-500">Check Date</dt><dd class="mt-1 font-medium text-slate-900">{{ $contribution->check_date->format('M d, Y') }}</dd></div>
                        @endif
                        @if ($contribution->bank_deposit_date)
                            <div><dt class="text-xs font-semibold text-slate-500">Actual Bank Deposit Date</dt><dd class="mt-1 font-medium text-slate-900">{{ $contribution->bank_deposit_date->format('M d, Y') }}</dd></div>
                        @endif
                    </dl>
                </section>
            @endif

            @if (! $returnedForCorrection)
                <x-donations.deed-upload-form :contribution="$contribution" />
            @endif
            <x-donations.correction-documents-form :contribution="$contribution" />

            @if ($contribution->photo_path)
                <section class="mt-4 rounded-xl border border-slate-200 p-4">
                    <h3 class="text-sm font-bold text-slate-900">Donation Photo</h3>
                    <img src="{{ route('donations.photo', $contribution) }}" alt="Photo attached to contribution {{ $contribution->receipt_number }}" class="mt-2 max-h-80 max-w-full rounded-lg object-contain">
                </section>
            @endif
            @if (! $contribution->isCash())
                <section class="mt-4 overflow-hidden rounded-xl border border-slate-200" aria-labelledby="{{ $modalId }}-items-title">
                    <div class="flex items-center gap-2 border-b border-slate-200 px-4 py-3">
                        <span class="flex h-7 w-7 items-center justify-center rounded-md bg-blue-50 text-blue-700"><x-icon name="cube" class="h-4 w-4" /></span>
                        <h3 id="{{ $modalId }}-items-title" class="text-sm font-bold text-slate-900">Donated Items</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-[900px] w-full text-left text-sm">
                            <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <tr><th class="px-4 py-3">Brand / Item</th><th class="px-4 py-3">Classification</th><th class="px-4 py-3">Received</th><th class="px-4 py-3">Inventory Equivalent</th><th class="px-4 py-3">Condition</th><th class="px-4 py-3 text-right">Est. Total Value</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($contribution->items as $item)
                                    <tr>
                                        <td class="px-4 py-3"><p class="font-medium text-slate-900">{{ $item->brand ?: 'Unbranded' }} · {{ $item->name }}</p><p class="text-xs text-slate-500">{{ $item->product_description ?: ($item->model ? 'Model '.$item->model : '') }}</p></td>
                                        <td class="px-4 py-3">{{ config("donations.item_main_categories.{$item->category}", config("inventory.categories.".config("inventory.contribution_category_map.{$item->category}", $item->category), $item->category)) }}<p class="text-xs text-slate-500">{{ $item->subcategory ?: ($item->category_description ?: '—') }}</p></td>
                                        <td class="px-4 py-3">{{ $item->quantity }} {{ config("inventory.units.{$item->unit}", config("donations.units.{$item->unit}", $item->unit)) }}</td>
                                        <td class="px-4 py-3">{{ $item->equivalent_quantity ?? $item->quantity }} {{ config("inventory.units.".($item->base_unit ?: $item->unit), $item->base_unit ?: $item->unit) }}</td>
                                        <td class="px-4 py-3">{{ config("donations.item_conditions.{$item->condition}", $item->condition) }}</td>
                                        <td class="px-4 py-3 text-right">{{ $item->estimated_value !== null ? 'PHP '.number_format((float) $item->estimated_value, 2) : 'Not provided' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">No donated items recorded.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            @if (! $contribution->isCash())
                @php
                    $inventoryPosted = $contribution->status === 'verified'
                        && $contribution->items->isNotEmpty()
                        && $contribution->items->every(fn ($item) => $item->inventory_item_id !== null);
                @endphp
                <section class="mt-4 rounded-xl border border-teal-200 bg-teal-50/60 p-4" aria-label="Inventory update status">
                    <h3 class="text-sm font-semibold text-teal-900">Inventory Update</h3>
                    <p class="mt-1 text-sm text-teal-800">
                        @if ($inventoryPosted)
                            Verified items have been posted to inventory.
                        @elseif ($contribution->status === 'verified')
                            Inventory posting needs review.
                        @else
                            Items will be added to inventory after donation verification.
                        @endif
                    </p>
                </section>
            @endif

            @if($contribution->evidence->isNotEmpty())<section class="mt-4 rounded-xl border border-slate-200 bg-white" aria-labelledby="{{ $modalId }}-attachments-title"><div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3"><div class="flex items-center gap-2"><span class="flex h-7 w-7 items-center justify-center rounded-md bg-blue-50 text-blue-700"><x-icon name="upload" class="h-4 w-4" /></span><div><h3 id="{{ $modalId }}-attachments-title" class="text-sm font-bold text-slate-900">Legal Documents / Attachments</h3><p class="text-xs text-slate-500">Supporting documents uploaded for this donation.</p></div></div><button type="button" class="rounded-lg border border-blue-200 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-50" data-dialog-open="{{ $attachmentsModalId }}">View All Attachments</button></div><div class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">@foreach($contribution->evidence as $evidence)<div class="group flex min-w-0 flex-col justify-between rounded-xl border border-slate-200 bg-slate-50 p-3 transition hover:border-blue-300 hover:bg-blue-50"><div class="flex items-start gap-2"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-700"><x-icon name="document" class="h-4 w-4" /></span><span class="min-w-0"><span class="block truncate text-xs font-bold text-slate-900" title="{{ $evidence->original_name }}">{{ $documentLabel($evidence) }}</span><span class="mt-0.5 block truncate text-[11px] text-slate-500">{{ $evidence->original_name }}</span></span></div><button type="button" class="mt-3 inline-flex items-center justify-center rounded-lg border border-blue-300 bg-white px-2 py-1.5 text-xs font-semibold text-blue-700 group-hover:bg-blue-50" data-document-preview-open data-preview-dialog="{{ $previewModalId }}" data-preview-url="{{ route('donations.evidence', [$contribution, $evidence]) }}" data-preview-document="{{ $documentLabel($evidence) }}" data-preview-filename="{{ $evidence->original_name }}" data-preview-mime="{{ $evidence->mime_type }}">View Attachment</button></div>@endforeach</div></section>@endif
        </div>

        <footer class="sticky bottom-0 z-20 shrink-0 space-y-3 border-t border-slate-200 bg-white px-4 py-3 sm:px-6">
            @can('verify', $contribution)
                <x-donations.verification-form :contribution="$contribution" />
            @endcan
            <x-donations.request-documents-form :contribution="$contribution" />
            <div class="flex flex-wrap items-center justify-end gap-2">
                @can('reject', $contribution)
                    <form method="POST" action="{{ route('donations.update', $contribution) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="rejected">
                        <button type="submit" class="rounded-lg border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Reject Donation</button>
                    </form>
                @endcan
            </div>
        </footer>
    </section>
</div>

@if($contribution->evidence->isNotEmpty())<dialog id="{{ $attachmentsModalId }}" class="m-auto w-[min(760px,calc(100vw-2rem))] rounded-2xl p-0 shadow-2xl backdrop:bg-slate-950/55" aria-labelledby="{{ $attachmentsModalId }}-title"><div class="flex max-h-[80vh] flex-col overflow-hidden bg-white"><header class="sticky top-0 z-10 flex shrink-0 items-center justify-between border-b border-slate-200 bg-white px-5 py-4"><div><h2 id="{{ $attachmentsModalId }}-title" class="text-lg font-bold text-slate-950">All Attachments</h2><p class="text-sm text-slate-500">{{ $contribution->evidence->count() }} uploaded document(s)</p></div><button type="button" class="rounded-lg px-2 py-1 text-2xl leading-none text-slate-400 hover:bg-slate-100" data-dialog-close="{{ $attachmentsModalId }}" aria-label="Close attachments">&times;</button></header><div class="min-h-0 flex-1 space-y-2 overflow-y-auto p-4">@foreach($contribution->evidence as $evidence)<div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 hover:border-blue-300 hover:bg-blue-50"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-700"><x-icon name="document" class="h-5 w-5" /></span><span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold text-slate-900">{{ $documentLabel($evidence) }}</span><span class="block truncate text-xs text-slate-500">{{ $evidence->original_name }} · {{ $evidence->size < 1048576 ? number_format(max(1, $evidence->size / 1024), 0).' KB' : number_format($evidence->size / 1048576, 1).' MB' }}</span></span><button type="button" class="rounded-lg border border-blue-300 bg-white px-3 py-1.5 text-xs font-semibold text-blue-700" data-document-preview-open data-preview-dialog="{{ $previewModalId }}" data-preview-url="{{ route('donations.evidence', [$contribution, $evidence]) }}" data-preview-document="{{ $documentLabel($evidence) }}" data-preview-filename="{{ $evidence->original_name }}" data-preview-mime="{{ $evidence->mime_type }}">View Attachment</button></div>@endforeach</div><footer class="sticky bottom-0 flex shrink-0 justify-end border-t border-slate-200 bg-white px-5 py-3"><button type="button" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800" data-dialog-close="{{ $attachmentsModalId }}">Close</button></footer></div></dialog>@endif

<dialog id="{{ $previewModalId }}" class="m-auto w-[min(1100px,calc(100vw-1rem))] rounded-2xl p-0 shadow-2xl backdrop:bg-slate-950/70" aria-labelledby="{{ $previewModalId }}-title" data-document-preview-dialog>
    <div class="flex max-h-[92vh] min-h-0 flex-col overflow-hidden bg-slate-950">
        <header class="flex shrink-0 items-center justify-between gap-4 border-b border-slate-700 bg-slate-900 px-4 py-3 text-white sm:px-5"><div class="min-w-0"><h2 id="{{ $previewModalId }}-title" class="truncate text-base font-bold" data-preview-document-title>Document Preview</h2><p class="truncate text-xs text-slate-300" data-preview-filename-label></p></div><button type="button" class="rounded-lg px-2 py-1 text-2xl leading-none text-slate-300 hover:bg-slate-700 hover:text-white" data-dialog-close="{{ $previewModalId }}" aria-label="Close document preview">&times;</button></header>
        <div class="min-h-0 flex-1 overflow-auto bg-slate-800 p-2 sm:p-4" data-preview-content><div class="flex min-h-[65vh] items-center justify-center rounded-lg bg-slate-700 p-4 text-center text-sm text-slate-200" data-preview-loading>Loading document preview…</div><iframe class="hidden h-[70vh] min-h-[420px] w-full rounded-lg bg-white" title="Document preview" data-preview-pdf></iframe><img class="hidden max-h-[76vh] max-w-full rounded-lg object-contain mx-auto" alt="" data-preview-image><div class="hidden min-h-[65vh] items-center justify-center rounded-lg bg-rose-950/40 p-6 text-center text-sm text-rose-100" data-preview-error role="alert"></div></div>
    </div>
</dialog>
