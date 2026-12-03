@props(['donors', 'id', 'selected' => null])

<div class="min-w-0">
    <div class="flex min-w-0 items-end gap-2">
        <div class="min-w-0 flex-1">
        <x-form.label :for="$id">Donor <span class="font-normal text-slate-400">(optional)</span></x-form.label>
            <div class="mt-1.5">
                <x-form.custom-select
                    :id="$id"
                    name="donor_id"
                    placeholder="Anonymous donation"
                    searchable
                    combobox
                    data-donor-select-native
                    data-custom-select-empty-label="Anonymous donation"
                    aria-label="Donor"
                >
                    <option value="">Anonymous donation</option>
                    @foreach ($donors as $donor)
                        <option value="{{ $donor->id }}" @selected((string) $selected === (string) $donor->id)>{{ $donor->full_name }} - {{ $donor->contact_number }}</option>
                    @endforeach
                </x-form.custom-select>
            </div>
        </div>
        @can('create', \App\Models\Donor::class)
            <a
                href="{{ route('donors.index', ['from' => 'donations']) }}"
                class="mb-0 inline-flex h-10 shrink-0 items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 text-sm font-semibold text-blue-700 transition hover:border-blue-300 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-50"
            >
                <x-icon name="plus" class="h-4 w-4" />
                <span class="hidden sm:inline">Add donor</span>
                <span class="sm:hidden">Add</span>
            </a>
        @endcan
    </div>
    <x-form.error name="donor_id" />
    <p class="mt-1 text-xs text-slate-500">Leave blank to record this contribution as Anonymous.</p>
</div>
