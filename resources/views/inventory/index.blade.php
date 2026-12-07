@extends('layouts.app')

@section('title', 'In-Kind Inventory')
@section('page-title', 'In-Kind Inventory')

@section('content')
    @if ($errors->any())
        <x-alert type="error" class="mb-6">Please review the highlighted fields and try again.</x-alert>
    @endif

    <div class="space-y-6" data-inventory-live>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-end" aria-label="Inventory actions">
            <a href="{{ route('inventory.movements') }}" class="ui-button ui-button--secondary inline-flex w-full items-center justify-center sm:w-auto">Movement History</a>
            @can('stockOut', App\Models\InventoryItem::class)
                <a href="{{ route('inventory.stock-out') }}" class="ui-button ui-button--primary inline-flex w-full items-center justify-center gap-2 sm:w-auto">
                    <x-icon name="cube" class="h-4 w-4" />
                    Request Stock Out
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
                @can('viewAny', App\Models\InventoryCategory::class)
                    <a href="{{ route('inventory.categories.index') }}" class="ui-button ui-button--secondary w-auto">
                        Categories &amp; Units
                    </a>
                @endcan

            </div>
        </form>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-7" aria-label="Inventory summary">
            @foreach ([['Total Items', $inventorySummary['items'], [], 'archive', 'text-slate-500'], ['Total Stock', number_format((float) $inventorySummary['total_stock'], 2), [], 'archive', 'text-violet-600'], ['Available Stock', number_format((float) $inventorySummary['available'], 2), [], 'cube', 'text-blue-600'], ['Borrowed Stock', number_format((float) $inventorySummary['borrowed'], 2), ['type' => 'stock_out'], 'archive', 'text-amber-600'], ['Low Stock', $inventorySummary['low'], ['stock_status' => 'low_stock'], 'alert-triangle', 'text-amber-600'], ['Out of Stock', $inventorySummary['empty'], ['stock_status' => 'out_of_stock'], 'alert-circle', 'text-rose-600'], ['Returnable Items', $inventorySummary['returnable'], ['classification' => 'returnable'], 'check-circle', 'text-emerald-600']] as [$label, $value, $filter, $icon, $tone])
                @php($cardRoute = $label === 'Borrowed Stock' ? route('inventory.movements', ['type' => 'stock_out']) : route('inventory.index', $filter))
                <a href="{{ $cardRoute }}" class="min-w-0 rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm transition hover:border-violet-300">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-sm font-medium text-slate-600">{{ $label }}</p>
                        <x-icon :name="$icon" class="h-4 w-4 {{ $tone }}" />
                    </div>
                    <p class="mt-2 text-xl font-bold tracking-tight text-slate-950">{{ $value }}</p>
                </a>
            @endforeach
        </section>

        <x-inventory.live-updates />
        <div data-inventory-results>
            @include('inventory.partials.results')
        </div>
    </div>
@endsection
