@extends('layouts.app')

@section('title', 'Donations Portal')
@section('page-title', 'Donations Portal')

@section('content')

    @if ($errors->any())
        <x-alert type="error" class="mb-6">
            Please review the highlighted fields and try again.
        </x-alert>
    @endif

    <div class="donations-page flex min-h-0 flex-col gap-4">
            <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" aria-label="Verified donation totals">
                <article class="rounded-xl border border-violet-200 bg-violet-50/70 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-violet-800">Actual Monetary Contributions</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-slate-950">₱{{ number_format($donationSummary['monetary_total'], 2) }}</p>
                    <p class="mt-1 text-xs text-slate-600">Verified and active monetary donations</p>
                    <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-1 border-t border-violet-200 pt-2 text-xs">
                        <div class="flex justify-between gap-2"><dt>Cash</dt><dd class="font-medium tabular-nums">₱{{ number_format($donationSummary['cash_total'], 2) }}</dd></div>
                        <div class="flex justify-between gap-2"><dt>Checks</dt><dd class="font-medium tabular-nums">₱{{ number_format($donationSummary['check_total'], 2) }}</dd></div>
                        <div class="flex justify-between gap-2"><dt>Bank transfers</dt><dd class="font-medium tabular-nums">₱{{ number_format($donationSummary['bank_transfer_total'], 2) }}</dd></div>
                        <div class="flex justify-between gap-2"><dt>Other methods</dt><dd class="font-medium tabular-nums">₱{{ number_format($donationSummary['other_monetary_total'], 2) }}</dd></div>
                    </dl>
                </article>
                <article class="rounded-xl border border-teal-200 bg-teal-50/70 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-teal-800">Verified Non-Monetary Donations</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-slate-950">{{ number_format($donationSummary['in_kind_donations']) }}</p>
                    <p class="mt-1 text-xs text-slate-600">Donations · {{ number_format($donationSummary['in_kind_items']) }} donated items</p>
                </article>
                <article class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">Estimated In-Kind Value</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-slate-950">₱{{ number_format($donationSummary['in_kind_estimated_value'], 2) }}</p>
                    <p class="mt-1 text-xs text-slate-500">Informational valuation only; excluded from cash totals.</p>
                </article>
            </section>

            <x-donations.filter-bar
                :filters="$filters"
                :types="$availableDonationTypes"
                :donors="$filterDonors"
                :categories="$filterCategories"
            >
                @can('viewAny', \App\Models\Donor::class)
                    <a
                        href="{{ route('donors.index', ['from' => 'donations']) }}"
                        class="inline-flex h-10 w-full items-center justify-center gap-2 rounded-md border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:border-slate-400 hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 sm:w-auto"
                    >
                        <x-icon name="users" class="h-4 w-4" />
                        View All Donors
                    </a>
                @endcan

                @can('create', \App\Models\Contribution::class)
                    <a href="{{ route('donations.type-selection') }}" class="ui-button ui-button--primary inline-flex h-10 w-full items-center justify-center gap-2 px-4 shadow-sm sm:w-auto">
                        <x-icon name="plus" class="h-4 w-4" />
                        Add Donation
                    </a>
                @endcan
            </x-donations.filter-bar>

        @if ($contributions->count())
            <x-donations.table :contributions="$contributions" />
        @else
                <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="px-5 py-12 sm:px-8">
                    <x-dashboard.empty-state
                        icon="cube"
                        :message="request()->hasAny(['search', 'type', 'status', 'date_from', 'date_to', 'donor_id', 'item', 'category'])
                            ? 'No contributions match the current filters.'
                            : 'No contributions have been logged yet.'"
                    />
                    <p class="mt-1 text-center text-sm text-slate-400">

                        @if (request()->hasAny(['search', 'type', 'status', 'date_from', 'date_to', 'donor_id', 'item', 'category']))

                            Try adjusting your search or filters.

                        @else

                            Start by logging a new cash or in-kind contribution.

                        @endif

                    </p>

                    <div class="mt-4 flex flex-wrap items-center justify-center gap-3">
                        @if (request()->hasAny(['search', 'type', 'status', 'date_from', 'date_to', 'donor_id', 'item', 'category']))
                            <a
                                href="{{ route('donations.index') }}"
                                class="text-sm font-semibold text-blue-700 hover:text-blue-800"
                            >
                                Clear filters
                            </a>
                        @endif

                        @can('create', \App\Models\Contribution::class)
                            <a href="{{ route('donations.type-selection') }}" class="ui-button ui-button--primary inline-flex w-auto items-center justify-center">
                                <x-icon
                                    name="plus"
                                    class="-ml-0.5 mr-1.5 h-4 w-4"
                                />
                                Add Donation
                            </a>
                        @endcan

                    </div>

                </div>

            </div>

        @endif

    </div>

@endsection
