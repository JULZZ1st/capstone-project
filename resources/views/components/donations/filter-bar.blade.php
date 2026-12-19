@props([
    'filters',
    'types' => config('donations.types'),
    'statuses' => config('donations.statuses'),
    'donors' => collect(),
    'categories' => config('donations.item_main_categories'),
])

<form
    method="GET"
    action="{{ route('donations.index') }}"
    class="grid min-w-0 grid-cols-1 items-end gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:grid-cols-2 sm:p-4 xl:grid-cols-6"
    data-donation-filter-form
>
    <div class="min-w-0 sm:col-span-2 xl:col-span-3">
        <label for="search" class="sr-only">Search donations</label>
        <div class="relative">
            <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
                id="search"
                name="search"
                type="search"
                value="{{ $filters['search'] ?? '' }}"
                placeholder="Donor, reference, item or notes"
                autocomplete="off"
                data-donation-live-search
                aria-label="Search donations"
                class="block h-10 w-full min-w-0 rounded-lg border border-slate-300 py-2 pl-9 pr-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
            >
        </div>
    </div>

    <div class="min-w-0">
        <label for="donation_type_filter" class="sr-only">Donation type</label>
        <select id="donation_type_filter" name="type" data-donation-live-filter aria-label="Donation type" class="block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            <option value="" @selected(empty($filters['type'] ?? null))>All Donations</option>
            <option value="cash" @selected(($filters['type'] ?? null) === 'cash')>Monetary Donations</option>
            <option value="in_kind" @selected(($filters['type'] ?? null) === 'in_kind')>Non-Monetary Donations</option>
        </select>
    </div>

    <div class="min-w-0">
        <label for="donation_status_filter" class="sr-only">Donation status</label>
        <select id="donation_status_filter" name="status" data-donation-live-filter aria-label="Donation status" class="block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            <option value="" @selected(empty($filters['status'] ?? null))>All statuses</option>
            <option value="pending_verification" @selected(($filters['status'] ?? null) === 'pending_verification')>Pending Verification</option>
            <option value="needs_documents" @selected(($filters['status'] ?? null) === 'needs_documents')>Needs Documents</option>
            <option value="verified" @selected(($filters['status'] ?? null) === 'verified')>Verified</option>
            <option value="rejected" @selected(($filters['status'] ?? null) === 'rejected')>Rejected</option>
            <option value="distributed" @selected(($filters['status'] ?? null) === 'distributed')>Distributed</option>
            <option value="cancelled" @selected(($filters['status'] ?? null) === 'cancelled')>Cancelled</option>
        </select>
    </div>

    <div class="min-w-0 xl:col-span-2">
        <label for="donation_donor_filter" class="sr-only">Donor</label>
        <select id="donation_donor_filter" name="donor_id" data-donation-live-filter aria-label="Donor" class="block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
            <option value="">All donors</option>
            @foreach ($donors as $donor)
                <option value="{{ $donor->id }}" @selected((string) ($filters['donor_id'] ?? '') === (string) $donor->id)>{{ $donor->full_name }}</option>
            @endforeach
        </select>
    </div>

    <div class="min-w-0 xl:col-span-2">
        <label for="donation_date_from" class="sr-only">Date from</label>
        <input id="donation_date_from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}" data-donation-live-filter aria-label="Date from" class="block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
    </div>

    <div class="min-w-0 xl:col-span-2">
        <label for="donation_date_to" class="sr-only">Date to</label>
        <input id="donation_date_to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}" data-donation-live-filter aria-label="Date to" class="block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
    </div>

    <div class="flex min-w-0 flex-col gap-2 sm:col-span-2 sm:flex-row sm:justify-end xl:col-span-2">
        <div class="flex min-w-0 flex-col gap-2 sm:flex-row">
            {{ $slot }}
        </div>
    </div>
</form>
