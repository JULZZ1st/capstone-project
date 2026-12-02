@props(['actions', 'selected' => null])

<div class="security-action-filter min-w-0">
    <x-form.custom-select
        id="security-action-filter"
        name="action"
        placeholder="All Actions"
        data-staff-account-filter
        aria-label="Filter security activity by action"
    >
        <option value="">All Actions</option>
        @foreach ($actions as $value => $label)
            <option value="{{ $value }}" @selected($selected === $value)>{{ $label }}</option>
        @endforeach
    </x-form.custom-select>
</div>
