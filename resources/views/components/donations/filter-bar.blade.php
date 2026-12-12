@props([
    'filters',
    'types' => config('donations.types'),
    'statuses' => config('donations.statuses'),
    'donors' => collect(),
])

<form
    method="GET"
    action="{{ route('donations.index') }}"
    class="donations-filter-bar min-w-0 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4"
    data-donation-filter-form
>
    <div class="donations-filter-bar__search min-w-0">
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

    <div class="donations-filter-bar__controls">
        <div class="donations-filter-bar__type min-w-0">
            <label for="donation_type_filter" class="sr-only">Donation type</label>
            <select id="donation_type_filter" name="type" data-donation-live-filter aria-label="Donation type" class="block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                <option value="" @selected(empty($filters['type'] ?? null))>All Donations</option>
                <option value="cash" @selected(($filters['type'] ?? null) === 'cash')>Monetary Donations</option>
                <option value="in_kind" @selected(($filters['type'] ?? null) === 'in_kind')>Non-Monetary Donations</option>
            </select>
        </div>

        <div class="min-w-0">
            <label for="donation_date_from" class="sr-only">Date from</label>
            <input id="donation_date_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" data-donation-live-filter aria-label="Date from" class="block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
        </div>

        <div class="min-w-0">
            <label for="donation_date_to" class="sr-only">Date to</label>
            <input id="donation_date_to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" data-donation-live-filter aria-label="Date to" class="block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
        </div>

        <div class="min-w-0">
            <label for="donation_donor_filter" class="sr-only">Donor</label>
            <select id="donation_donor_filter" name="donor_id" data-donation-live-filter aria-label="Donor" class="block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                <option value="">All donors</option>
                @foreach ($donors as $donor)
                    <option value="{{ $donor->id }}" @selected((string) ($filters['donor_id'] ?? '') === (string) $donor->id)>{{ $donor->full_name }}</option>
                @endforeach
            </select>
        </div>

        <div class="donations-filter-bar__actions min-w-0">
            <div class="flex min-w-0 flex-col gap-2 sm:flex-row sm:flex-nowrap sm:justify-end">
                {{ $slot }}
            </div>
        </div>
    </div>
</form>
