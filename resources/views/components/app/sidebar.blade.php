@php
    $user = auth()->user();
    $navigationGroups = [
        [
            'label' => 'OVERVIEW',
            'items' => [
                ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'dashboard', 'active' => 'dashboard', 'visible' => $user?->can('viewAny', \App\Models\Donor::class)],
            ],
        ],
        [
            'label' => 'DAILY OPERATIONS',
            'items' => [
                ['label' => 'Donations Portal', 'icon' => 'gift', 'route' => 'donations.index', 'active' => 'donations.*', 'indicator' => 'donations', 'visible' => $user?->can('viewAny', \App\Models\Contribution::class)],
                ['label' => 'In-Kind Inventory', 'icon' => 'archive', 'route' => 'inventory.index', 'active' => 'inventory.*', 'visible' => $user?->can('viewAny', \App\Models\InventoryItem::class)],
                ['label' => 'Fund Requests', 'icon' => 'banknotes', 'route' => 'disbursements.index', 'active' => 'disbursements.*', 'indicator' => 'fund_requests', 'visible' => $user?->can('viewAny', \App\Models\CashDisbursement::class)],
            ],
        ],
        [
            'label' => 'ACCOUNTING & AUDIT',
            'items' => [
                ['label' => 'Cashbook', 'icon' => 'document', 'route' => 'cashbook.index', 'active' => 'cashbook.*', 'indicator' => 'cashbook', 'visible' => $user?->hasRole(['admin', 'staff'])],
                ['label' => 'Bank Transactions', 'icon' => 'scale', 'route' => 'bank-reconciliation.deposits', 'active' => 'bank-reconciliation.*', 'indicator' => 'bank_reconciliation', 'visible' => $user?->can('viewAny', \App\Models\BankLedgerEntry::class)],
            ],
        ],
        [
            'label' => 'REPORTING',
            'items' => [
                ['label' => 'Report Generator', 'icon' => 'document', 'route' => 'reports.index', 'active' => 'reports.*', 'visible' => $user && app(\App\Support\Authorization\ReportAccess::class)->allowedTabs($user)->isNotEmpty()],
            ],
        ],
        [
            'label' => 'ADMINISTRATION',
            'items' => [
                ['label' => 'System Administration', 'icon' => 'shield-check', 'route' => 'system-security.index', 'active' => 'system-security.*', 'visible' => $user?->can('updateSecuritySettings', \App\Models\SecurityActivityEvent::class)],
            ],
        ],
    ];
    $navigationGroups = array_values(array_filter(array_map(function (array $group): array {
        $group['items'] = array_values(array_filter($group['items'], fn (array $item): bool => (bool) ($item['visible'] ?? true)));

        return $group;
    }, $navigationGroups), fn (array $group): bool => $group['items'] !== []));
@endphp

<aside id="app-sidebar" class="app-shell__sidebar border-b border-slate-700/60 bg-gradient-to-b from-[#0f1d46] via-[#0f1c3a] to-[#0a1024] text-white shadow-[0_20px_45px_rgba(15,23,42,0.28)] lg:sticky lg:top-0 lg:h-full lg:w-64 lg:shrink-0 lg:overflow-hidden lg:border-b-0" data-action-indicators-root data-action-indicators-url="{{ route('action-indicators') }}">
    <style>
        .sidebar-label { display: inline-block; vertical-align: middle; }
        .sidebar-logo-text { display: inline-block; }
        #app-sidebar nav { scrollbar-gutter: stable; }
        #app-sidebar .nav-item,
        #app-sidebar .border-t button { height: 2.8rem; min-height: 2.8rem; }

        @media (min-width: 1024px) {
            #app-sidebar { position: sticky; top: 0; flex-basis: 16rem; }
            #app-sidebar .nav-item { white-space: nowrap; }
        }
        @media (max-width: 1023px) {
            #app-sidebar { position: relative; z-index: 40; }
        }
    </style>

    <div class="flex h-full flex-col">
        <div id="sidebar-logo" class="flex items-center gap-3 border-b border-white/10 px-4 py-4">
            <img
                src="{{ asset('images/barangay-donation-logo.png') }}"
                alt="Barangay Donation Platform logo"
                class="h-10 w-10 shrink-0 rounded-full bg-white object-cover shadow-lg shadow-blue-500/20 ring-1 ring-inset ring-white/15"
            >
            <div class="min-w-0">
                <p class="truncate text-base font-semibold leading-tight tracking-tight text-slate-100 sidebar-logo-text">Donations Operations</p>
                <p class="-mt-1 truncate text-xs font-medium leading-none tracking-wide text-slate-300 sidebar-logo-text">Barangay Kamputhaw</p>
            </div>
        </div>

        <div id="sidebar-menu" class="flex min-h-0 flex-1 flex-col">
        <nav class="flex-1 space-y-3 overflow-y-auto px-3 py-3" aria-label="Sidebar navigation">
            @foreach ($navigationGroups as $group)
                <section class="space-y-1.5" aria-labelledby="sidebar-group-{{ \Illuminate\Support\Str::slug($group['label']) }}">
                    <h2 id="sidebar-group-{{ \Illuminate\Support\Str::slug($group['label']) }}" class="px-2 text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-400/90">
                        {{ $group['label'] }}
                    </h2>
                    <div class="space-y-1">
                        @foreach ($group['items'] as $item)
                            @php($isActive = request()->routeIs($item['active']))
                            <a
                                href="{{ route($item['route']) }}"
                                title="{{ $item['label'] }}"
                                @if (in_array($item['route'], ['bank-reconciliation.index', 'bank-reconciliation.deposits'], true)) aria-label="Bank Reconciliation (Bank Transactions)" @endif
                                class="nav-item group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-colors duration-200 {{ $isActive ? 'bg-gradient-to-r from-blue-500 to-indigo-500 text-white shadow-[0_10px_25px_rgba(59,130,246,0.28)] ring-1 ring-inset ring-blue-300/40' : 'text-slate-300 hover:bg-white/6 hover:text-white' }}"
                                @if ($isActive) aria-current="page" @endif
                            >
                                <x-icon :name="$item['icon']" class="h-5 w-5 shrink-0 {{ $isActive ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" />
                                <span class="min-w-0 flex-1 truncate sidebar-label">{{ $item['label'] }}</span>
                                @if (isset($item['indicator']))
                                    @php($indicatorCount = (int) ($actionIndicators[$item['indicator']] ?? 0))
                                    <span
                                        data-action-indicator="{{ $item['indicator'] }}"
                                        data-action-indicator-count
                                        aria-label="{{ $indicatorCount }} pending actions for {{ $item['label'] }}"
                                        class="inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-rose-600 px-1.5 text-[10px] font-bold leading-none text-white shadow-sm ring-1 ring-rose-300/30 {{ $indicatorCount > 0 ? '' : 'hidden' }}"
                                    >{{ $indicatorCount }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </nav>

        </div>
    </div>

</aside>
