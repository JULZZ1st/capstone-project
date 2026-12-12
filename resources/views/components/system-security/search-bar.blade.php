@props(['filters', 'actions'])

<form method="GET" action="{{ route('system-security.index') }}" data-activity-filter-form {{ $attributes->merge(['class' => 'flex w-full min-w-0 flex-wrap items-center gap-2']) }}>
    @foreach (request()->only(['staff_search', 'staff_role', 'staff_status']) as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <input
        type="search"
        name="search"
        value="{{ $filters['search'] ?? '' }}"
        placeholder="Search activity logs..."
        aria-label="Search activity log details"
        class="order-1 h-10 min-w-0 w-full flex-1 basis-full rounded-lg border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:w-44 sm:flex-none"
    >
    <div class="order-2 min-w-0 w-full sm:w-32 sm:flex-none">
        <x-system-security.filter-dropdown :actions="$actions" :selected="$filters['action'] ?? null" />
    </div>
    <label class="sr-only" for="security-date-from">From date</label>
    <input id="security-date-from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" aria-label="Activity date from" class="order-3 h-10 min-w-0 w-full rounded-lg border-slate-300 px-3 text-sm shadow-sm sm:w-28 sm:flex-none">
    <label class="sr-only" for="security-date-to">To date</label>
    <input id="security-date-to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" aria-label="Activity date to" class="order-4 h-10 min-w-0 w-full rounded-lg border-slate-300 px-3 text-sm shadow-sm sm:w-28 sm:flex-none">
    <button type="submit" class="ui-button ui-button--primary order-5 h-10 min-h-10 shrink-0 px-4 py-2 text-xs">
        Search
    </button>
    <button
        type="button"
        data-activity-clear
        @if (! filled($filters['action'] ?? null) && ! filled($filters['search'] ?? null) && ! filled($filters['date_from'] ?? null) && ! filled($filters['date_to'] ?? null)) hidden @endif
        class="order-6 inline-flex h-10 shrink-0 items-center justify-center rounded-lg px-3 text-xs font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-500"
    >
        Clear
    </button>
</form>
