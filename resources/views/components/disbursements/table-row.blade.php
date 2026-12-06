@props(['disbursement'])

@php
    $statusLabel = $disbursement->isVoided()
        ? 'Cancelled'
        : ($disbursement->status === 'pending'
            ? ($disbursement->hasReviewedVoucher() ? 'Pending Approval' : 'Pending Admin Review')
            : ($disbursement->status === 'approved' ? 'Approved Fund Request' : ucfirst($disbursement->status)));
@endphp

<tr class="align-top hover:bg-slate-50/70" data-fund-request-id="{{ $disbursement->id }}" data-requested-date="{{ ($disbursement->requested_date ?? $disbursement->created_at)->format('Y-m-d') }}" data-amount="{{ $disbursement->amount }}" data-recipient="{{ $disbursement->recipient ?? '' }}" data-payee-address="{{ $disbursement->payee_address ?? '' }}" data-payee-tin="{{ $disbursement->payee_tin ?? '' }}" data-fund-source="{{ $disbursement->fund_source ?? '' }}" data-obr-number="{{ $disbursement->obr_number ?? '' }}" data-purpose="{{ $disbursement->purpose }}" data-notes="{{ $disbursement->notes ?? '' }}" data-status="{{ $disbursement->status }}" data-approval-url="{{ route('disbursements.approve', $disbursement) }}" data-rejection-url="{{ route('disbursements.reject', $disbursement) }}" data-can-approve="{{ auth()->user()->can('approve', $disbursement) ? 'true' : 'false' }}" data-treasurer-certified="{{ $disbursement->hasTreasurerCertification() ? 'true' : 'false' }}">
    <td>
        <span class="whitespace-nowrap">{{ ($disbursement->requested_date ?? $disbursement->created_at)->format('M d, Y') }}</span>
        <span class="data-table__secondary max-w-40">By {{ $disbursement->requester?->name ?? 'System' }}</span>
    </td>
    <td><span class="data-table__primary">{{ $disbursement->recipient ?? 'Not provided' }}</span></td>
    <td class="data-table__number font-semibold text-slate-950"><x-format.currency :value="$disbursement->amount" prefix="PHP " /></td>
    <td>
        <span class="data-table__primary">{{ $disbursement->purpose }}</span>
        @if ($disbursement->notes)
            <span class="data-table__secondary max-w-64">{{ $disbursement->notes }}</span>
        @endif
        @if ($disbursement->isVoided())
            <span class="data-table__secondary max-w-64 !text-red-700">Cancellation Reason: {{ $disbursement->void_reason }}</span>
        @endif
    </td>
    <td><span class="inline-flex rounded-lg px-2.5 py-1 text-xs font-semibold {{ $disbursement->request_type === 'emergency' ? 'bg-red-100 text-red-800' : 'bg-slate-100 text-slate-700' }}">{{ $disbursement->request_type === 'emergency' ? 'Emergency' : 'Non-Emergency' }}</span></td>
    <td>
        <span class="inline-flex max-w-40 rounded-lg px-2.5 py-1 text-xs font-semibold leading-5 {{ $disbursement->status === 'rejected' ? 'bg-red-100 text-red-800' : 'bg-slate-100 text-slate-700' }}">{{ $statusLabel }}</span>
        <span class="sr-only">{{ $disbursement->status }}</span>
    </td>
    <td>
        <div class="data-table__actions" data-fund-request-action>
            <a href="{{ route('disbursements.show', $disbursement) }}" class="data-table__action" aria-label="View fund request {{ $disbursement->id }}" data-fund-request-action data-testid="view-fund-request-{{ $disbursement->id }}">View Details</a>
            @can('update', $disbursement)
                <a href="{{ route('disbursements.show', ['disbursement' => $disbursement, 'edit' => 1]) }}" class="data-table__action" aria-label="Edit fund request {{ $disbursement->id }}" data-fund-request-action><x-icon name="pencil" class="h-4 w-4" /><span class="sr-only">Edit fund request {{ $disbursement->id }}</span></a>
            @endcan
        </div>
    </td>
</tr>
