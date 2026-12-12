@props(['filters', 'actions'])

<form method="GET" action="{{ route('system-security.index') }}" data-activity-filter-form {{ $attributes->merge(['class' => 'security-filter-bar flex w-full min-w-0 flex-wrap items-center gap-2']) }}>
    @foreach (request()->only(['staff_search', 'staff_role', 'staff_status']) as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <div class="order-1 min-w-0 w-full sm:w-36 sm:flex-none">
        <x-system-security.filter-dropdown :actions="$actions" :selected="$filters['action'] ?? null" />
    </div>
    <div class="security-search-field relative order-2 min-w-0 w-full flex-1 basis-full sm:basis-auto">
        <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
        <input
            type="search"
            name="search"
            value="{{ $filters['search'] ?? '' }}"
            placeholder="Search logs details..."
            aria-label="Search security activity"
            class="block h-10 w-full min-w-0 rounded-lg border-slate-300 py-0 pl-9 pr-3 text-sm leading-5 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
        >
    </div>
    <label class="sr-only" for="security-date-from">Activity date from</label>
    <input id="security-date-from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" aria-label="Activity date from" class="order-3 h-10 min-w-0 w-full rounded-lg border-slate-300 px-3 text-sm shadow-sm sm:w-32 sm:flex-none" data-security-date-filter>
    <label class="sr-only" for="security-date-to">Activity date to</label>
    <input id="security-date-to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" aria-label="Activity date to" class="order-4 h-10 min-w-0 w-full rounded-lg border-slate-300 px-3 text-sm shadow-sm sm:w-32 sm:flex-none" data-security-date-filter>
    <button
        type="button"
        data-activity-clear
        @if (! filled($filters['action'] ?? null) && ! filled($filters['search'] ?? null) && ! filled($filters['date_from'] ?? null) && ! filled($filters['date_to'] ?? null)) hidden @endif
        class="order-5 inline-flex h-10 shrink-0 items-center justify-center rounded-lg px-3 text-xs font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-500"
    >
        Clear
    </button>
</form>
