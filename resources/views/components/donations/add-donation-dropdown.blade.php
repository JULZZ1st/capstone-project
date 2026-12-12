<details class="group relative w-full sm:w-auto" data-donation-type-menu>
    <summary class="ui-button ui-button--primary inline-flex h-10 w-full cursor-pointer list-none items-center justify-center gap-2 px-4 shadow-sm marker:hidden sm:w-auto [&::-webkit-details-marker]:hidden">
        <x-icon name="plus" class="h-4 w-4" />
        Add Donation
        <x-icon name="chevron-down" class="h-4 w-4 transition group-open:rotate-180" />
    </summary>
    <div class="absolute left-0 z-30 mt-2 w-full min-w-56 rounded-xl border border-slate-200 bg-white p-2 shadow-lg shadow-slate-900/5 sm:left-auto sm:right-0">
        <a href="{{ route('donations.type-selection') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-900">
            Choose donation type
        </a>
        <a href="{{ route('donations.create.type', 'cash') }}" class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-medium text-slate-700 transition hover:bg-violet-50 hover:text-violet-800 focus-visible:bg-violet-50 focus-visible:outline-none">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-violet-700"><x-icon name="banknotes" class="h-5 w-5" /></span>
            <span><span class="block font-semibold">Monetary Donation</span><span class="mt-0.5 block text-xs text-slate-500">Cash, checks, and transfers</span></span>
        </a>
        <a href="{{ route('donations.create.type', 'in_kind') }}" class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-medium text-slate-700 transition hover:bg-teal-50 hover:text-teal-800 focus-visible:bg-teal-50 focus-visible:outline-none">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-teal-100 text-teal-700"><x-icon name="gift" class="h-5 w-5" /></span>
            <span><span class="block font-semibold">Non-Monetary Donation</span><span class="mt-0.5 block text-xs text-slate-500">Goods and in-kind items</span></span>
        </a>
    </div>
</details>

@once
    <script>
        (() => {
            const menus = [...document.querySelectorAll('[data-donation-type-menu]')];
            document.addEventListener('click', (event) => {
                menus.forEach((menu) => {
                    if (menu.open && !menu.contains(event.target)) menu.open = false;
                });
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') menus.forEach((menu) => { menu.open = false; });
            });
        })();
    </script>
@endonce
