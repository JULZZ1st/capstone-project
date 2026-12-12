@props(['categories' => collect(), 'units' => collect()])

@php
    $subcategoryOptions = $categories->mapWithKeys(fn ($category) => [
        $category->key => $category->subcategories->map(fn ($subcategory) => [
            'id' => $subcategory->key,
            'label' => $subcategory->label,
        ])->values(),
    ]);
    foreach (config('inventory.contribution_category_map', []) as $alias => $inventoryKey) {
        if (isset($subcategoryOptions[$inventoryKey])) $subcategoryOptions[$alias] = $subcategoryOptions[$inventoryKey];
    }
    $categoryLabels = $categories->pluck('label', 'key');
    $activeCategoryKeys = $categoryLabels->keys()->all();
    foreach (config('donations.item_main_categories', []) as $key => $label) {
        $target = config("inventory.contribution_category_map.{$key}", $key);
        if (in_array($target, $activeCategoryKeys, true) && ! $categoryLabels->has($key)) $categoryLabels->put($key, $label);
    }
@endphp

<dialog id="add-item-dialog" class="fixed inset-0 m-auto translate-y-4 max-h-[calc(100dvh-1rem)] w-[min(46rem,calc(100vw-1.5rem))] max-w-full overflow-visible rounded-2xl p-0 shadow-2xl backdrop:bg-slate-950/50" aria-labelledby="add-item-title">
    <div class="flex max-h-[calc(100dvh-1rem)] min-h-0 flex-col bg-white">
        <div class="flex shrink-0 items-center justify-between border-b border-slate-200 px-4 py-3 sm:px-6">
            <h2 id="add-item-title" class="text-base font-semibold text-slate-950" data-item-modal-title>Add Item</h2>
            <button type="button" class="rounded-md px-2 py-1 text-2xl leading-none text-slate-500 hover:bg-slate-100" data-dialog-close="add-item-dialog" aria-label="Close modal">&times;</button>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-4 sm:px-6">
            <div class="grid min-w-0 gap-4 sm:grid-cols-2" data-item-row
                data-subcategories='@json($subcategoryOptions)'
                data-unit-labels='@json($units->pluck("label", "key"))'
                data-unit-dimensions='@json(config("inventory.unit_dimensions"))'
                data-expiration-categories='@json(config('donations.item_expiration_categories'))'
                data-equipment-categories='@json(config('donations.item_equipment_categories'))'>
                <div class="min-w-0">
                    <x-form.label for="item_modal_category">Parent Category</x-form.label>
                    <x-form.custom-select id="item_modal_category" name="item_modal_category" placeholder="Select parent category" data-item-category data-item-field="category" aria-label="Parent category">
                        <option value="">Select parent category</option>
                        @foreach ($categoryLabels as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </x-form.custom-select>
                </div>
                <div class="min-w-0" data-item-category-description hidden>
                    <x-form.label for="item_modal_category_description">Specify Category</x-form.label>
                    <input id="item_modal_category_description" type="text" maxlength="255" placeholder="Describe the other category" class="mt-1.5 block h-10 w-full rounded-md border-slate-300 px-3 text-sm" data-item-field="category_description">
                </div>
                <div class="min-w-0">
                    <x-form.label for="item_modal_subcategory">Subcategory</x-form.label>
                    <x-form.custom-select id="item_modal_subcategory" name="item_modal_subcategory" placeholder="Select category first" data-item-subcategory data-item-field="subcategory" aria-label="Subcategory" disabled>
                        <option value="">Select category first</option>
                    </x-form.custom-select>
                </div>

                <div class="min-w-0">
                    <x-form.label for="item_modal_brand">Brand Name <span class="font-normal text-slate-400">(optional)</span></x-form.label>
                    <input id="item_modal_brand" type="text" maxlength="150" placeholder="e.g. Nescafé or Unbranded" class="mt-1.5 block h-10 w-full min-w-0 rounded-md border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" data-item-field="brand">
                </div>
                <div class="min-w-0">
                    <x-form.label for="item_modal_name">Item Name</x-form.label>
                    <input id="item_modal_name" type="text" autofocus maxlength="255" placeholder="e.g. Instant Coffee" class="mt-1.5 block h-10 w-full min-w-0 rounded-md border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" data-item-field="name">
                </div>
                <div class="min-w-0 sm:col-span-2">
                    <x-form.label for="item_modal_product_description">Product Description <span class="font-normal text-slate-400">(optional)</span></x-form.label>
                    <textarea id="item_modal_product_description" rows="2" maxlength="1000" placeholder="Size, variant, or other identifying details" class="mt-1.5 block w-full rounded-md border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" data-item-field="product_description"></textarea>
                </div>

                <div class="min-w-0">
                    <x-form.label for="item_modal_quantity">Quantity Received</x-form.label>
                    <input id="item_modal_quantity" type="number" step="0.01" min="0.01" inputmode="decimal" class="mt-1.5 block h-10 w-full min-w-0 rounded-md border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" data-item-field="quantity">
                </div>
                <div class="min-w-0">
                    <x-form.label for="item_modal_unit">Unit of Measurement</x-form.label>
                    <x-form.custom-select id="item_modal_unit" name="item_modal_unit" placeholder="Select unit" compact data-item-field="unit" aria-label="Unit of measurement">
                        <option value="">Select unit</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->key }}">{{ $unit->label }}</option>
                        @endforeach
                    </x-form.custom-select>
                </div>

                <fieldset class="min-w-0 rounded-xl border border-violet-200 bg-violet-50/40 p-3 sm:col-span-2">
                    <legend class="px-1 text-sm font-semibold text-slate-800">Packaging Conversion</legend>
                    <p class="mb-3 text-xs text-slate-500">Set how much base-unit quantity is in one received unit. Example: 1 sack = 50 kg.</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <x-form.label for="item_modal_base_unit">Base Unit</x-form.label>
                            <x-form.custom-select id="item_modal_base_unit" name="item_modal_base_unit" placeholder="Select base unit" compact data-item-field="base_unit" aria-label="Base unit">
                                <option value="">Select base unit</option>
                                @foreach ($units as $unit)
                                    <option value="{{ $unit->key }}">{{ $unit->label }}</option>
                                @endforeach
                            </x-form.custom-select>
                        </div>
                        <div>
                            <x-form.label for="item_modal_conversion_factor">Base units per received unit</x-form.label>
                            <input id="item_modal_conversion_factor" type="number" min="0.0001" max="999999999" step="0.0001" value="1" inputmode="decimal" class="mt-1.5 block h-10 w-full rounded-md border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" data-item-field="conversion_factor">
                        </div>
                    </div>
                    <p class="mt-2 text-xs font-medium text-violet-900" data-item-equivalent>Equivalent quantity: —</p>
                </fieldset>

                <div class="min-w-0">
                    <x-form.label for="item_modal_estimated_unit_value">Estimated Unit Value (PHP) <span class="font-normal text-slate-400">(optional)</span></x-form.label>
                    <input id="item_modal_estimated_unit_value" type="number" step="0.01" min="0" max="99999999.99" inputmode="decimal" placeholder="0.00" class="mt-1.5 block h-10 w-full rounded-md border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" data-item-field="estimated_unit_value">
                </div>
                <div class="min-w-0">
                    <x-form.label for="item_modal_estimated_value">Estimated Total Value (PHP)</x-form.label>
                    <input id="item_modal_estimated_value" type="text" readonly placeholder="Calculated from unit value × quantity" class="mt-1.5 block h-10 w-full rounded-md border-slate-300 bg-slate-50 px-3 text-sm text-slate-700" data-item-estimated-total>
                </div>

                <div class="min-w-0">
                    <x-form.label for="item_modal_condition">Condition</x-form.label>
                    <x-form.custom-select id="item_modal_condition" name="item_modal_condition" placeholder="Select condition" data-item-field="condition" aria-label="Condition">
                        <option value="">Select condition</option>
                        @foreach (config('donations.item_conditions') as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-form.custom-select>
                </div>
                <div class="min-w-0" data-item-expiration hidden>
                    <x-form.label for="item_modal_expiration_date">Expiration Date <span class="font-normal text-slate-400">(optional)</span></x-form.label>
                    <input id="item_modal_expiration_date" type="date" class="mt-1.5 block h-10 w-full rounded-md border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" data-item-field="expiration_date">
                </div>
                <div class="min-w-0 sm:col-span-2" data-item-equipment-fields hidden>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><x-form.label for="item_modal_model">Model <span class="font-normal text-slate-400">(optional)</span></x-form.label><input id="item_modal_model" type="text" class="mt-1.5 block h-10 w-full rounded-md border-slate-300 px-3 text-sm" data-item-field="model"></div>
                        <div><x-form.label for="item_modal_serial_number">Serial Number <span class="font-normal text-slate-400">(optional)</span></x-form.label><input id="item_modal_serial_number" type="text" class="mt-1.5 block h-10 w-full rounded-md border-slate-300 px-3 text-sm" data-item-field="serial_number"></div>
                    </div>
                </div>
            </div>
            <p class="mt-3 hidden rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700" data-item-modal-error role="alert"></p>
        </div>

        <div class="flex shrink-0 flex-col-reverse gap-2 border-t border-slate-200 bg-slate-50 px-4 py-3 sm:flex-row sm:justify-end sm:px-6">
            <button type="button" class="h-10 w-full rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50 sm:w-auto" data-dialog-close="add-item-dialog">Cancel</button>
            <button type="button" class="h-10 w-full rounded-lg bg-violet-700 px-4 text-sm font-semibold text-white hover:bg-violet-800 sm:w-auto" data-item-modal-submit>Add Item</button>
        </div>
    </div>
</dialog>
