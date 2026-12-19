@props(['contribution'])

@php
    $creatorName = $contribution->creator?->name ?: 'System';
    $needsDocuments = $contribution->needsDocuments();
    $documentReason = $needsDocuments ? $contribution->correctionReason() : null;
    $statusMeta = match (true) {
        $needsDocuments && filled($contribution->document_request_reason) => ['label' => 'Returned for Correction', 'class' => 'bg-orange-100 text-orange-800 ring-orange-200'],
        $needsDocuments => ['label' => 'Needs Documents', 'class' => 'bg-orange-100 text-orange-800 ring-orange-200'],
        in_array($contribution->status, ['pending', 'received'], true) => ['label' => 'Pending Verification', 'class' => 'bg-amber-100 text-amber-800 ring-amber-200'],
        $contribution->status === 'verified' => ['label' => 'Verified', 'class' => 'bg-emerald-100 text-emerald-800 ring-emerald-200'],
        $contribution->status === 'rejected' => ['label' => 'Rejected', 'class' => 'bg-red-100 text-red-800 ring-red-200'],
        default => config("donations.statuses.{$contribution->status}", ['label' => ucfirst((string) $contribution->status), 'class' => 'bg-slate-100 text-slate-800 ring-slate-200']),
    };
@endphp

<tr @class([
    'bg-blue-50/60' => session('highlight_contribution') === $contribution->id,
    'bg-orange-50/40' => auth()->user()?->hasRole('staff') && $needsDocuments,
])>
    <td>
        <span class="data-table__primary">{{ $contribution->receipt_number ?? '#'.str_pad((string) $contribution->id, 5, '0', STR_PAD_LEFT) }}</span>
        <span class="mt-1 flex flex-wrap items-center gap-1.5">
            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $contribution->isCash() ? 'bg-violet-100 text-violet-800' : 'bg-teal-100 text-teal-800' }}">
                {{ $contribution->isCash() ? 'Monetary' : 'Non-Monetary' }}
            </span>
            <span class="ui-status-badge {{ $statusMeta['class'] }}" data-donation-status="{{ $contribution->status }}">{{ $statusMeta['label'] }}</span>
        </span>
        <span class="data-table__secondary">{{ config("donations.types.{$contribution->type}") }}</span>
        @if ($contribution->isCash() && ($contribution->official_receipt_number || $contribution->reference_number))
            <span class="data-table__secondary max-w-52">{{ $contribution->official_receipt_number ? 'OR: '.$contribution->official_receipt_number : 'Bank ref: '.$contribution->reference_number }}</span>
        @endif
        @if (filled($documentReason))
            <span class="data-table__secondary max-w-64 truncate text-orange-700" title="{{ $documentReason }}" aria-label="Document correction reason: {{ $documentReason }}">{{ $documentReason }}</span>
        @endif
    </td>
    <td>
        <span class="data-table__primary">{{ $contribution->donor->full_name }}</span>
        <span class="data-table__secondary">{{ $contribution->donor->contact_number }}</span>
    </td>
    <td class="data-table__number">
        @if ($contribution->isCash())
            <span class="font-semibold text-slate-950"><x-format.currency :value="$contribution->amount" empty="Not provided" /></span>
            <span class="data-table__secondary">{{ $contribution->paymentMethodLabel() }}</span>
        @else
            <span class="font-semibold text-slate-950">{{ $contribution->items_count }} {{ \Illuminate\Support\Str::plural('item', $contribution->items_count) }}</span>
            <span class="data-table__secondary">Estimated value: <x-format.currency :value="$contribution->items_sum_estimated_value" empty="Not provided" /></span>
        @endif
    </td>
    <td class="pl-6">
        <span class="whitespace-nowrap">{{ $contribution->received_at?->format('M d, Y') ?? 'Not set' }}</span>
        <span class="data-table__secondary max-w-40">Logged by {{ $creatorName }}</span>
    </td>
    <td>
        <div class="data-table__actions">
            <a href="{{ route('donations.show', $contribution) }}" aria-label="View donation {{ $contribution->id }}" class="inline-flex min-h-9 items-center justify-center rounded-lg px-3 text-sm font-semibold text-blue-700 hover:bg-blue-50">View</a>
            @can('verify', $contribution)
                <x-donations.verification-form :contribution="$contribution" />
            @endcan
            @can('uploadDeed', $contribution)
                <x-donations.deed-upload-form :contribution="$contribution" />
            @endcan
        </div>
    </td>
</tr>

@can('update', $contribution)
    <dialog id="update-contribution-{{ $contribution->id }}" class="m-auto w-[min(520px,calc(100vw-2rem))] rounded-2xl p-0 shadow-xl backdrop:bg-slate-950/50" aria-labelledby="update-contribution-{{ $contribution->id }}-title">
        <form method="POST" action="{{ route('donations.update', $contribution) }}" class="flex max-h-[90vh] flex-col">
            @csrf @method('PATCH')
            <header class="border-b border-slate-200 px-5 py-4"><h2 id="update-contribution-{{ $contribution->id }}-title" class="text-lg font-semibold text-slate-950">Update Contribution</h2></header>
            <div class="space-y-4 overflow-y-auto px-5 py-5"><x-donations.update-fields :contribution="$contribution" :prefix="'update-contribution-'.$contribution->id.'-'" /></div>
            <footer class="flex justify-end gap-3 border-t border-slate-200 px-5 py-4"><button type="button" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold" data-dialog-close="update-contribution-{{ $contribution->id }}">Close</button><x-button class="w-auto">Save Update</x-button></footer>
        </form>
    </dialog>
@endcan
