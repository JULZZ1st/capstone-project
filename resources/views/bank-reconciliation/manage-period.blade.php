@extends('layouts.app')

@section('title', 'Manage Reconciliation Period | '.config('dashboard.barangay_name'))
@section('page-title', 'Manage Reconciliation Period')
@section('page-subtitle', 'Update the selected period using the existing approval and locking workflow.')

@section('content')
    @php
        $manageStatusLabel = $period->isApproved() ? 'Approved & Locked' : ($period->isReadyForReview() ? 'Pending Review' : 'Draft');
        $manageStatusClass = $period->isApproved()
            ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
            : ($period->isReadyForReview() ? 'bg-amber-50 text-amber-700 ring-amber-200' : 'bg-slate-100 text-slate-700 ring-slate-200');
        $canApprovePeriod = auth()->user()->can('approve', $period);
        $canRejectPeriod = auth()->user()->can('reject', $period);
        $adminReviewActionsAvailable = $period->isReadyForReview() && ($canApprovePeriod || $canRejectPeriod);
    @endphp
    <div class="mx-auto max-w-4xl space-y-5">
        <a href="{{ route('bank-reconciliation.periods.show', $period) }}" class="inline-flex h-10 items-center gap-2 rounded-md border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:border-slate-400 hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2"><span aria-hidden="true">←</span> Back to Reconciliation Details</a>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            @if ($errors->any() || session('error'))
                <div role="alert" aria-live="assertive" class="mb-5 rounded-lg border border-rose-300 bg-rose-50 p-4 text-sm text-rose-900">
                    <p class="font-bold">The reconciliation period could not be updated.</p>
                    @if (session('error'))
                        <p class="mt-1">{{ session('error') }}</p>
                    @endif
                    @if ($errors->any())
                        <ul class="mt-2 list-disc space-y-1 pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Selected reconciliation period</p>
                    <h2 class="mt-1 text-xl font-bold text-slate-950">{{ $period->period_start?->format('F Y') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $period->bank_account }} · {{ $period->period_start?->format('M d, Y') }} – {{ $period->period_end?->format('M d, Y') }}</p>
                </div>
                <span class="inline-flex shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset {{ $manageStatusClass }}">{{ $manageStatusLabel }}</span>
            </div>

            <div class="mt-5 rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
                <p class="font-semibold">Manage this reconciliation period</p>
                <p class="mt-1">Available actions depend on the period status and your role. Changes are recorded for audit and locked periods cannot be edited.</p>
            </div>

            @can('update', $period)
                <form method="POST" action="{{ route('bank-reconciliation.periods.update', $period) }}" class="mt-5 space-y-4">
                    @csrf
                    @method('PATCH')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="space-y-1 text-sm font-semibold text-slate-800">Starting Bank Balance (₱)
                            <span class="mt-1 flex h-11 items-center overflow-hidden rounded-lg border border-slate-300 bg-white"><b class="pl-3 text-slate-500">₱</b><input name="opening_balance" type="number" min="0" step="0.01" required value="{{ old('opening_balance', $period->opening_balance) }}" class="h-full w-full border-0 bg-transparent px-2 text-sm focus:ring-0"></span>
                            @error('opening_balance')<span class="block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror
                        </label>
                        <label class="space-y-1 text-sm font-semibold text-slate-800">Ending Bank Balance (₱)
                            <span class="mt-1 flex h-11 items-center overflow-hidden rounded-lg border border-slate-300 bg-white"><b class="pl-3 text-slate-500">₱</b><input name="bank_ending_balance" type="number" min="0" step="0.01" required value="{{ old('bank_ending_balance', $period->bank_ending_balance) }}" class="h-full w-full border-0 bg-transparent px-2 text-sm focus:ring-0"></span>
                            @error('bank_ending_balance')<span class="block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    <div class="flex justify-end border-t border-slate-100 pt-4"><button type="submit" class="ui-button ui-button--primary">Save Balances</button></div>
                </form>
                    @elseif (! $adminReviewActionsAvailable)
                <div class="mt-5 rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                    @if($period->isApproved() && auth()->user()->hasRole('staff'))
                        This reconciliation period has been approved and locked. Only an authorized Admin can reopen it for corrections.
                    @else
                        This period is read-only because its current status does not allow changes for your role.
                    @endif
                </div>
            @endcan

            <div class="mt-6 grid gap-3 border-t border-slate-200 pt-5 sm:grid-cols-2">
                @can('submit', $period)
                    <form method="POST" action="{{ route('bank-reconciliation.periods.submit', $period) }}">@csrf<button type="submit" class="ui-button ui-button--primary w-full">Submit for Admin Review</button></form>
                @endcan
                @can('approve', $period)
                    <form method="POST" action="{{ route('bank-reconciliation.periods.approve', $period) }}">@csrf<button type="submit" class="ui-button ui-button--primary w-full">Approve &amp; Lock Period</button></form>
                @endcan
                @can('reject', $period)
                    <form method="POST" action="{{ route('bank-reconciliation.periods.reject', $period) }}" class="flex gap-2 sm:col-span-2"><input name="reason" required placeholder="Reason for correction" class="min-w-0 flex-1 rounded-lg border-slate-300 text-sm"><button type="submit" class="ui-button ui-button--secondary text-rose-700">Reject for Correction</button></form>
                @endcan
                @can('reopen', $period)
                    <form method="POST" action="{{ route('bank-reconciliation.periods.reopen', $period) }}" class="flex gap-2 sm:col-span-2"><input name="reason" required placeholder="Audited reason for reopening" class="min-w-0 flex-1 rounded-lg border-slate-300 text-sm"><button type="submit" class="ui-button ui-button--secondary text-amber-700">Reopen Period</button></form>
                @endcan
            </div>
        </section>

        @can('prepare', \App\Models\BankReconciliation::class)
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <h2 class="text-base font-bold text-slate-950">Start another reconciliation period</h2>
                <p class="mt-1 text-sm text-slate-500">Use the dedicated New Reconciliation page to create a period with its statement upload and carry-forward validation.</p>
                <a href="{{ route('bank-reconciliation.periods.create') }}" class="ui-button ui-button--secondary mt-4">New Reconciliation</a>
            </section>
        @endcan
    </div>
@endsection
