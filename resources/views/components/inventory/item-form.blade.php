@props(['item' => null, 'categories', 'units'])

@php
    $subcategoryOptions = $categories
        ->mapWithKeys(fn ($category) => [$category->key => $category->subcategories->map(fn ($subcategory) => [
            'id' => $subcategory->key,
            'label' => $subcategory->label.($subcategory->is_active ? '' : ' (inactive)'),
        ])->values()])
        ->all();
    $selectedCategoryIsOther = old('category') === '__other__';
    $selectedSubcategory = old('subcategory_selection', $item?->subcategory?->key);
    $selectedCategory = old('category', $item?->category);
    $standardEntryCategories = [
        'food' => 'Food',
        'medical_supplies' => 'Medicine',
        'water_beverages' => 'Water',
    ];
    $canCreateCustomSubcategories = auth()->user()->can('create', \App\Models\InventoryCategory::class)
        || auth()->user()->can('create', \App\Models\InventoryItem::class);
    $selectableCategories = $item
        ? $categories
        : $categories->whereIn('key', array_keys($standardEntryCategories));
    $unitLocked = $item && ! $item->canChangeUnit();
    $canArchive = $item ? auth()->user()->can('archive', $item) : auth()->user()->hasRole('admin');
    $statusLocked = $item?->status === 'archived' && ! $canArchive;
    $fieldClass = 'mt-1 block h-10 w-full rounded-lg border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500';
@endphp

<div class="space-y-5" data-inventory-item-form data-allow-custom-subcategories="{{ $canCreateCustomSubcategories ? 'true' : 'false' }}" data-subcategories='@json($subcategoryOptions)'>
    <section>
        <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-800">Item Information</h3>
        <div class="mt-2.5 grid gap-x-4 gap-y-3 sm:grid-cols-2">
            <x-form.input name="name" label="Item Name" :value="$item?->name" required class="h-10 rounded-lg text-sm" />
            <x-form.input name="brand_name" label="Brand Name (optional)" :value="$item?->brand_name" class="h-10 rounded-lg text-sm" />
            <div>
                <x-form.label for="classification">Item Classification</x-form.label>
                @if($item && $item->stockMovements()->exists())<input type="hidden" name="classification" value="{{ $item->classification ?? 'non_returnable' }}">@endif
                <select id="classification" name="classification" class="{{ $fieldClass }}" @if($item && $item->stockMovements()->exists()) disabled @endif>
                    <option value="non_returnable" @selected(old('classification', $item?->classification ?? 'non_returnable') === 'non_returnable')>Non-Returnable</option>
                    <option value="returnable" @selected(old('classification', $item?->classification) === 'returnable')>Returnable</option>
                </select>
                @if($item && $item->stockMovements()->exists())<p class="mt-1 text-xs text-slate-500">Classification is fixed once movement history exists.</p>@endif
                <x-form.error name="classification" />
            </div>
            @if(! $item || ! $item->stockMovements()->exists())
                <x-form.input name="base_unit" label="Base Unit" :value="old('base_unit', $item?->base_unit ?? $item?->unit ?? config('inventory.defaults.unit'))" required class="h-10 rounded-lg text-sm" />
                <x-form.input name="base_unit_factor" label="Selected Unit = Base Units" type="number" step="0.0001" min="0.0001" :value="$item?->base_unit_factor ?? 1" required class="h-10 rounded-lg text-sm" />
            @else
                <input type="hidden" name="base_unit" value="{{ $item->base_unit ?? $item->unit }}"><input type="hidden" name="base_unit_factor" value="{{ $item->base_unit_factor ?? 1 }}">
            @endif

            <div>
                <x-form.label for="unit">Unit</x-form.label>
                @if ($unitLocked)
                    <input id="unit" type="text" value="{{ $units->firstWhere('key', $item->unit)?->label ?? $item->unit }}" class="{{ $fieldClass }} bg-slate-50" readonly aria-describedby="inventory-unit-help">
                    <input type="hidden" name="unit" value="{{ $item->unit }}">
                    <p id="inventory-unit-help" class="mt-1 text-xs leading-5 text-slate-500">The unit is fixed once stock or history is recorded. Use a separate item for a different unit.</p>
                @else
                    <select id="unit" name="unit" class="{{ $fieldClass }}" required>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->key }}" @selected(old('unit', $item?->unit ?? config('inventory.defaults.unit')) === $unit->key)>{{ $unit->label }}{{ $unit->is_active ? '' : ' (inactive)' }}</option>
                        @endforeach
                    </select>
                @endif
                <x-form.error name="unit" />
            </div>

            <div class="sm:col-span-2 rounded-lg border border-slate-200 bg-slate-50/60 p-3">
                <div class="grid gap-x-4 gap-y-3 sm:grid-cols-2">
                    <div>
                        <x-form.label for="category">Category</x-form.label>
                        <select id="category" name="category" data-inventory-category class="{{ $fieldClass }}" required>
                            <option value="">Select category</option>
                            @foreach ($selectableCategories as $category)
                                <option value="{{ $category->key }}" @selected($selectedCategory === $category->key)>{{ $item ? $category->label : $standardEntryCategories[$category->key] }}{{ $category->is_active ? '' : ' (inactive)' }}</option>
                            @endforeach
                            <option value="__other__" @selected($selectedCategoryIsOther)>Other</option>
                        </select>
                        <x-form.error name="category" />
                    </div>

                    <div>
                        <x-form.label for="inventory_subcategory_id">Subcategory</x-form.label>
                        <select id="inventory_subcategory_id" name="subcategory_selection" data-inventory-subcategory data-selected-subcategory="{{ $selectedSubcategory }}" class="{{ $fieldClass }}">
                            <option value="">{{ $selectedCategory ? 'Select subcategory' : 'Select category first' }}</option>
                            @foreach ($subcategoryOptions[$selectedCategory] ?? [] as $option)
                                <option value="{{ $option['id'] }}" @selected($selectedSubcategory === $option['id'])>{{ $option['label'] }}</option>
                            @endforeach
                            <option value="__other__" @selected($selectedSubcategory === '__other__')>Other</option>
                        </select>
                        <x-form.error name="subcategory_selection" />
                    </div>

                    <div data-inventory-custom-category hidden>
                        <x-form.input name="custom_category" label="Specify Category" :value="old('custom_category')" class="h-10 rounded-lg text-sm" />
                    </div>

                    <div data-inventory-custom-subcategory hidden>
                        <x-form.input name="custom_subcategory" label="Specify Subcategory" :value="old('custom_subcategory')" class="h-10 rounded-lg text-sm" />
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="border-t border-slate-200 pt-4">
        <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-800">Stock Information</h3>
        <div class="mt-2.5 grid gap-x-4 gap-y-3 sm:grid-cols-2">
            @if (! $item)
                <x-form.input name="initial_quantity" label="Initial Quantity" type="number" step="0.01" min="0" required class="h-10 rounded-lg text-sm" />
            @endif

            <x-form.input name="minimum_reserve_quantity" label="Minimum Reserve Quantity" type="number" step="0.01" min="0" :value="$item ? ((float) $item->minimum_reserve_quantity / max((float) ($item->base_unit_factor ?? 1), 0.0001)) : null" required class="h-10 rounded-lg text-sm" />
            <div>
                <x-form.label for="estimated_unit_value">Estimated Value per Unit (PHP)</x-form.label>
                <div class="relative mt-1">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-slate-500" aria-hidden="true">&#8369;</span>
                    <input id="estimated_unit_value" name="estimated_unit_value" type="number" step="0.01" min="0" max="99999999.99" inputmode="decimal" placeholder="0.00"
                        value="{{ old('estimated_unit_value', $item?->estimated_unit_value) }}"
                        class="ui-control block h-10 w-full rounded-lg pl-8 pr-3 text-sm"
                        aria-describedby="estimated-unit-value-help{{ $errors->has('estimated_unit_value') ? ' estimated-unit-value-error' : '' }}"
                        @if ($errors->has('estimated_unit_value')) aria-invalid="true" @endif>
                </div>
                <p id="estimated-unit-value-help" class="mt-1 text-xs leading-5 text-slate-500">Peso value of one selected unit, such as one pack or sack. Leave blank if unknown.</p>
                <x-form.error name="estimated_unit_value" id="estimated-unit-value-error" />
            </div>
        </div>
    </section>

    <section class="border-t border-slate-200 pt-4">
        <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-800">Storage &amp; Tracking</h3>
        <div class="mt-2.5 grid gap-x-4 gap-y-3 sm:grid-cols-2">
            <x-form.input name="expires_at" label="Expiration Date" type="date" :value="$item?->expires_at?->format('Y-m-d')" class="h-10 rounded-lg text-sm" />
            <x-form.input name="batch_number" label="Batch Number" :value="$item?->batch_number" class="h-10 rounded-lg text-sm" />
            <x-form.input name="storage_location" label="Storage Location" :value="$item?->storage_location" required class="h-10 rounded-lg text-sm" />

            @if ($item)
                <div>
                    <x-form.label for="status">Status</x-form.label>
                    @if ($statusLocked)
                        <input id="status" type="text" value="{{ config('inventory.item_statuses.archived.label') }}" class="{{ $fieldClass }} bg-slate-50" readonly aria-describedby="inventory-status-help">
                        <input type="hidden" name="status" value="archived">
                        <p id="inventory-status-help" class="mt-1 text-xs leading-5 text-slate-500">Only an Admin can restore an archived item.</p>
                    @else
                        <select id="status" name="status" class="{{ $fieldClass }}" required>
                            @foreach (config('inventory.item_statuses') as $key => $status)
                                @if ($key !== 'archived' || $canArchive)
                                    <option value="{{ $key }}" @selected(old('status', $item->status ?? config('inventory.defaults.status')) === $key)>{{ $status['label'] }}</option>
                                @endif
                            @endforeach
                        </select>
                    @endif
                    <x-form.error name="status" />
                </div>
            @endif
        </div>
    </section>

    <section class="border-t border-slate-200 pt-4">
        <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-800">Additional Information</h3>
        <div class="mt-2.5 space-y-3">
            <div>
                <x-form.label for="description">Description</x-form.label>
                <textarea id="description" name="description" rows="2" class="mt-1 block w-full resize-y rounded-lg border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('description', $item?->description) }}</textarea>
                <x-form.error name="description" />
            </div>

            <div>
                <x-form.label for="notes">Notes</x-form.label>
                <textarea id="notes" name="notes" rows="2" class="mt-1 block w-full resize-y rounded-lg border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('notes', $item?->notes) }}</textarea>
                <x-form.error name="notes" />
            </div>
        </div>
    </section>
</div>
