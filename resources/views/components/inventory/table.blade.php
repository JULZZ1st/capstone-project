@props(['items'])

<x-data-table caption="Inventory records" title="Inventory items" :description="'Showing '.$items->count().' of '.$items->total().' items. Check stock levels and record movements.'" min-width="65rem">
    <x-slot:head>
        <x-data-table.heading>Item</x-data-table.heading>
        <x-data-table.heading align="right">Current stock</x-data-table.heading>
        <x-data-table.heading align="right">Est. value / unit</x-data-table.heading>
        <x-data-table.heading>Reserve level</x-data-table.heading>
        <x-data-table.heading>Stock status</x-data-table.heading>
        @php($updatedSort = request('sort', 'updated_desc'))
        <x-data-table.heading aria-sort="{{ $updatedSort === 'updated_asc' ? 'ascending' : 'descending' }}">
            <a
                href="{{ route('inventory.index', [...request()->only(['search', 'category', 'status']), 'sort' => $updatedSort === 'updated_desc' ? 'updated_asc' : 'updated_desc']) }}"
                aria-label="Sort by updated date, {{ $updatedSort === 'updated_desc' ? 'oldest first' : 'newest first' }}"
                class="inline-flex items-center gap-1 hover:text-violet-700"
            >
                Updated
                <span aria-hidden="true" class="text-violet-700">{{ $updatedSort === 'updated_desc' ? '↓' : '↑' }}</span>
            </a>
        </x-data-table.heading>
        <x-data-table.heading align="right">Actions</x-data-table.heading>
    </x-slot:head>
    @foreach ($items as $item)<x-inventory.table-row :item="$item" />
    @endforeach
    @if ($items->hasPages())
        <x-slot:footer>{{ $items->links() }}</x-slot:footer>
    @endif
</x-data-table>

@foreach ($items as $item)
    @can('adjustStock', $item)<x-inventory.adjust-stock-modal :item="$item" />
    @endcan
@endforeach
