@props(['donorSummary', 'year', 'month', 'search', 'sort', 'periodLabel'])

<div class="space-y-4">
    <form method="GET" action="{{ route('reports.index') }}" class="hidden">
        <input type="hidden" name="tab" value="philanthropy-roster">

        <div>
            <label for="donor-summary-search" class="block text-xs font-semibold uppercase text-slate-500">Search donor</label>
            <input
                id="donor-summary-search"
                name="search"
                type="search"
                value="{{ $search }}"
                placeholder="Name, email, or phone"
                class="report-filter-input mt-1 block focus:border-blue-500 focus:ring-blue-500"
            >
        </div>

        <div>
            <label for="donor-summary-month" class="block text-xs font-semibold uppercase text-slate-500">Month</label>
            <select id="donor-summary-month" name="month" class="report-filter-select mt-1 focus:border-blue-500 focus:ring-blue-500">
                @foreach (range(1, 12) as $monthOption)
                    <option value="{{ $monthOption }}" @selected($month === $monthOption)>{{ date('F', mktime(0, 0, 0, $monthOption, 1)) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="donor-summary-year" class="block text-xs font-semibold uppercase text-slate-500">Year</label>
            <select id="donor-summary-year" name="year" class="report-filter-select mt-1 focus:border-blue-500 focus:ring-blue-500">
                @foreach (range(now()->year - 3, now()->year) as $yearOption)
                    <option value="{{ $yearOption }}" @selected($year === $yearOption)>{{ $yearOption }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="donor-summary-sort" class="block text-xs font-semibold uppercase text-slate-500">Sort by</label>
            <select id="donor-summary-sort" name="sort" class="report-filter-select mt-1 focus:border-blue-500 focus:ring-blue-500">
                <option value="highest" @selected(! $sort || $sort === 'highest')>Highest Giving</option>
                <option value="lowest" @selected($sort === 'lowest')>Lowest Giving</option>
                <option value="most_contributions" @selected($sort === 'most_contributions')>Most Contributions</option>
                <option value="latest" @selected($sort === 'latest')>Latest Donors</option>
            </select>
        </div>

        <x-button class="w-auto">Apply</x-button>
    </form>

    <section class="rounded-lg border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Report Status: Philanthropy Roster</p>
                <h2 class="text-sm font-bold uppercase text-slate-950">Donor Giving Summary</h2>
            </div>
            <div class="flex items-center gap-3">
                <p class="text-xs text-slate-400">{{ $periodLabel }} · {{ $donorSummary['total_donors'] }} donor(s) with recorded giving</p>
                <a
                    href="{{ route('reports.philanthropy-roster.pdf', ['year' => $year, 'month' => $month, 'search' => $search, 'sort' => $sort]) }}"
                    onclick="return confirm('Do you want to download this PDF report?');"
                    class="hidden"
                >
                    Download PDF
                </a>
            </div>
        </div>

        @if ($donorSummary['rows']->isEmpty())
            <div class="p-5">
                <x-dashboard.empty-state message="No donor giving activity found for this period." />
            </div>
        @else
            <div class="min-w-0 p-4 sm:p-5">
                <x-data-table caption="Donor giving summary" min-width="54rem" class="report-table report-table--donor-summary" style="--report-table-offset: 20rem">
                    <x-slot:head>
                        <x-data-table.heading>Donor</x-data-table.heading>
                        <x-data-table.heading>Contact</x-data-table.heading>
                        <x-data-table.heading align="center">Contributions</x-data-table.heading>
                        <x-data-table.heading align="right">Cash</x-data-table.heading>
                        <x-data-table.heading align="right">In-Kind (est.)</x-data-table.heading>
                        <x-data-table.heading align="right">Combined Valuation (not cash)</x-data-table.heading>
                        <x-data-table.heading>First / Last Gift</x-data-table.heading>
                    </x-slot:head>
                    @foreach ($donorSummary['rows'] as $row)
                        <tr>
                            <td class="px-3 py-2.5 text-left font-medium text-slate-950">{{ $row['donor_name'] }}</td>
                            <td class="px-3 py-2.5 text-left text-slate-600">
                                <div>{{ $row['email'] ?: 'No email' }}</div>
                                <div class="text-xs text-slate-400">{{ $row['phone'] }}</div>
                            </td>
                            <td class="px-3 py-2.5 text-center tabular-nums text-slate-600">{{ number_format($row['total_donation_count']) }}</td>
                            <td class="data-table__number px-3 py-2.5">&#8369;{{ number_format($row['total_cash_donations'], 2) }}</td>
                            <td class="data-table__number px-3 py-2.5">&#8369;{{ number_format($row['total_in_kind_donations'], 2) }}</td>
                            <td class="data-table__number px-3 py-2.5 font-semibold">&#8369;{{ number_format($row['combined_donation_value'], 2) }}</td>
                            <td class="px-3 py-2.5 text-left text-xs text-slate-500">{{ $row['first_donation_date'] ?? '—' }} &rarr; {{ $row['last_donation_date'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </x-data-table>
            </div>
        @endif
    </section>
</div>
