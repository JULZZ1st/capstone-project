@props(['filters', 'actions'])

<form method="GET" action="{{ route('system-security.index') }}" data-activity-filter-form {{ $attributes->merge(['class' => 'security-filter-bar flex min-w-0 flex-col gap-3 sm:w-[28rem] sm:flex-row sm:items-center']) }}>
    @foreach (request()->only(['staff_search', 'staff_role', 'staff_status']) as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <x-system-security.filter-dropdown :actions="$actions" :selected="$filters['action'] ?? null" />
    <div class="security-search-field relative min-w-0 flex-1">
        <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
        <input
            type="search"
            name="search"
            value="{{ $filters['search'] ?? '' }}"
            placeholder="Search logs details..."
            aria-label="Search security activity"
            class="block h-10 w-full rounded-lg border-slate-300 py-0 pl-9 pr-3 text-sm leading-5 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
        >
    </div>
    <button
        type="button"
        data-activity-clear
        @if (! filled($filters['action'] ?? null) && ! filled($filters['search'] ?? null)) hidden @endif
        class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg px-3 text-xs font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-500"
    >
        Clear
    </button>
</form>
