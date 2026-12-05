@extends('layouts.app')

@section('title', 'In-Kind Inventory')
@section('page-title', 'In-Kind Inventory')

@section('content')
    @if ($errors->any())
        <x-alert type="error" class="mb-6">Please review the highlighted fields and try again.</x-alert>
    @endif

    <div class="space-y-6" data-inventory-live>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-end" aria-label="Inventory actions">
            @can('create', App\Models\InventoryItem::class)
                <a href="{{ route('inventory.create') }}" class="ui-button ui-button--secondary inline-flex w-full items-center justify-center gap-2 sm:w-auto">
                    <x-icon name="plus" class="h-4 w-4" />
                    Add Inventory Item
                </a>
            @endcan
            <a href="{{ route('inventory.movements') }}" class="ui-button ui-button--secondary inline-flex w-full items-center justify-center sm:w-auto">Movement History</a>
            @can('stockOut', App\Models\InventoryItem::class)
                <a href="{{ route('inventory.stock-out') }}" class="ui-button ui-button--primary inline-flex w-full items-center justify-center gap-2 sm:w-auto">
                    <x-icon name="cube" class="h-4 w-4" />
                    Stock-Out
                </a>
            @endcan
        </div>

        <form method="GET" action="{{ route('inventory.index') }}" id="inventory-filter-form" class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <input type="hidden" name="sort" value="{{ $filters['sort'] ?? 'updated_desc' }}">
            <div class="min-w-0 lg:max-w-sm lg:flex-1">
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input
                        id="search"
                        name="search"
                        value="{{ $filters['search'] ?? '' }}"
                        placeholder="Search by item name, category, batch, location, or notes"
                        autocomplete="off"
                        aria-label="Search inventory"
                        class="ui-control block h-10 w-full border-2 border-slate-300 bg-white py-2 pl-9 pr-3 shadow-sm transition placeholder:text-slate-400 focus:border-violet-500 focus:outline-none focus:ring-2 focus:ring-violet-500/20"
                        data-inventory-autosearch
                    >
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <select id="inventory-filter-category" name="category" aria-label="Category" class="ui-control ui-select--compact h-10 w-44 py-2" data-inventory-autosubmit>
                    <option value="">All Categories</option>
                    @foreach ($filterCategories as $category)
                        <option value="{{ $category->key }}" @selected(($filters['category'] ?? null) === $category->key)>{{ $category->label }}</option>
                    @endforeach
                </select>

                <select name="subcategory_id" aria-label="Subcategory" class="ui-control ui-select--compact h-10 w-44 py-2" data-inventory-autosubmit>
                    <option value="">All Subcategories</option>
                    @foreach ($filterSubcategories as $subcategory)<option value="{{ $subcategory->id }}" @selected((string)($filters['subcategory_id'] ?? '') === (string)$subcategory->id)>{{ $subcategory->label }}</option>@endforeach
                </select>
                <select name="classification" aria-label="Item classification" class="ui-control ui-select--compact h-10 w-44 py-2" data-inventory-autosubmit>
                    <option value="">All Item Types</option><option value="returnable" @selected(($filters['classification'] ?? '') === 'returnable')>Returnable</option><option value="non_returnable" @selected(($filters['classification'] ?? '') === 'non_returnable')>Non-Returnable</option>
                </select>
                <select name="storage_location" aria-label="Storage location" class="ui-control ui-select--compact h-10 w-44 py-2" data-inventory-autosubmit>
                    <option value="">All Locations</option>@foreach ($filterLocations as $location)<option value="{{ $location }}" @selected(($filters['storage_location'] ?? '') === $location)>{{ $location }}</option>@endforeach
                </select>

                @can('viewAny', App\Models\InventoryCategory::class)
                    <a href="{{ route('inventory.categories.index') }}" class="ui-button ui-button--secondary w-auto">
                        Categories &amp; Units
                    </a>
                @endcan

            </div>
        </form>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-6" aria-label="Inventory summary">
            @foreach ([['Total Items', $inventorySummary['items'], []], ['Available Stock', number_format((float) $inventorySummary['available'], 2), []], ['Low Stock', $inventorySummary['low'], ['stock_status' => 'low_stock']], ['Out of Stock', $inventorySummary['empty'], ['stock_status' => 'out_of_stock']], ['Returnable Items', $inventorySummary['returnable'], ['classification' => 'returnable']], ['Borrowed Outstanding', number_format((float) $inventorySummary['outstanding'], 2), ['classification' => 'returnable']]] as [$label, $value, $filter])
                <a href="{{ route('inventory.index', $filter) }}" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm hover:border-violet-300">
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</div>
                    <div class="mt-2 text-2xl font-bold text-slate-900">{{ $value }}</div>
                </a>
            @endforeach
        </section>

        <x-inventory.live-updates />
        <div data-inventory-results>
            @include('inventory.partials.results')
        </div>
    </div>
@endsection
