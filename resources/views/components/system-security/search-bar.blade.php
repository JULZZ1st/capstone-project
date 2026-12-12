@props(['filters', 'actions'])

<form method="GET" action="{{ route('system-security.index') }}" data-activity-filter-form {{ $attributes->merge(['class' => 'flex flex-col gap-2 sm:flex-row sm:items-center']) }}>
    @foreach (request()->only(['staff_search', 'staff_role', 'staff_status']) as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <div class="w-full sm:w-48">
        <x-system-security.filter-dropdown :actions="$actions" :selected="$filters['action'] ?? null" />
    </div>
    <input
        type="search"
        name="search"
        value="{{ $filters['search'] ?? '' }}"
        placeholder="Search logs details..."
        aria-label="Search activity log details"
        class="h-10 w-full rounded-lg border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:w-64"
    >
    <button type="submit" class="ui-button ui-button--primary h-10 min-h-10 shrink-0 px-4 py-2 text-xs">
        Search
    </button>
    <button
        type="button"
        data-activity-clear
        @if (! filled($filters['action'] ?? null) && ! filled($filters['search'] ?? null)) hidden @endif
        class="inline-flex h-10 shrink-0 items-center justify-center rounded-lg px-3 text-xs font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-500"
    >
        Clear
    </button>
</form>
