<div>
    @forelse ($activityEvents as $event)
        <x-system-security.activity-log-row :event="$event" />
    @empty
        <x-dashboard.empty-state message="No security activity logs match the current filters." class="m-5" />
    @endforelse
</div>

@if ($activityEvents->hasPages())
    <div data-activity-pagination class="border-t border-slate-100 px-5 py-4">
        {{ $activityEvents->links() }}
    </div>
@endif
