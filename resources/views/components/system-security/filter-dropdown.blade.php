@props(['actions', 'selected' => null])

<x-form.custom-select
    id="security-action-filter"
    name="action"
    :placeholder="$selected ? ($actions[$selected] ?? 'All Actions') : 'All Actions'"
    label="Filter activity by action"
    compact
    data-security-action-filter
    aria-label="Filter security activity by action"
>
    <option value="" @selected(blank($selected))>All Actions</option>
    @foreach ($actions as $value => $label)
        <option value="{{ $value }}" @selected($selected === $value)>{{ $label }}</option>
    @endforeach
</x-form.custom-select>
