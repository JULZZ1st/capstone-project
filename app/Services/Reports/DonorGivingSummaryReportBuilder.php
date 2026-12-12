<?php

namespace App\Services\Reports;

use App\Models\Donor;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DonorGivingSummaryReportBuilder
{
    /**
     * Build donor giving summary rows based on filters and sorting.
     *
     * @param  array{year?: int|null, month?: int|null, search?: string|null, sort?: string|null}  $filters
     * @return array{rows: Collection, total_donors: int, filters: array}
     */
    public function build(array $filters = []): array
    {
        $workspaceId = app(WorkspaceContext::class)->requireId();
        $year = $filters['year'] ?? null;
        $month = $filters['month'] ?? null;
        $periodType = $filters['period_type'] ?? 'monthly';
        $date = $filters['date'] ?? now()->toDateString();
        $search = $filters['search'] ?? null;
        $sort = $filters['sort'] ?? null;
        if ($periodType === 'quarterly' && $month) {
            $month = (int) (ceil($month / 3) * 3 - 2);
        }
        $periodLabel = match ($periodType) {
            'daily' => Carbon::parse($date)->format('F j, Y'),
            'yearly' => $year ? (string) $year : 'All time',
            'quarterly' => $year && $month ? sprintf('Q%d %d', (int) ceil($month / 3), $year) : 'All time',
            default => $year && $month
                ? Carbon::create((int) $year, (int) $month, 1)->format('F Y')
                : ($year ? (string) $year : 'All time'),
        };

        $scopeToPeriod = function ($query) use ($year, $month, $periodType, $date) {
            $query->where('status', 'verified')->whereNull('voided_at');

            if ($periodType === 'daily') {
                $query->whereDate('received_at', $date);
            } elseif ($year && $periodType === 'yearly') {
                $query->whereYear('received_at', $year);
            } elseif ($year && $periodType === 'quarterly') {
                $query->whereBetween('received_at', [Carbon::create($year, $month, 1)->startOfQuarter(), Carbon::create($year, $month, 1)->endOfQuarter()]);
            } elseif ($year) {
                $query->whereYear('received_at', $year);
                if ($month) {
                    $query->whereMonth('received_at', $month);
                }
            }

            return $query;
        };

        $donors = Donor::query()
            ->search($search)
            ->withCount(['contributions as total_donation_count' => $scopeToPeriod])
            ->withSum(['contributions as total_cash_donations' => fn ($q) => $scopeToPeriod($q)->where('type', 'cash')], 'amount')
            ->withMin(['contributions as first_donation_date' => $scopeToPeriod], 'received_at')
            ->withMax(['contributions as last_donation_date' => $scopeToPeriod], 'received_at')
            ->whereHas('contributions', $scopeToPeriod)
            ->get();

        $inKindTotalsByDonor = DB::table('contribution_items')
            ->join('contributions', 'contributions.id', '=', 'contribution_items.contribution_id')
            ->where('contribution_items.workspace_id', $workspaceId)
            ->where('contributions.workspace_id', $workspaceId)
            ->where('contributions.type', 'in_kind')
            ->where('contributions.status', 'verified')
            ->whereIn('contributions.donor_id', $donors->pluck('id'))
            ->whereNull('contributions.voided_at')
            ->when($periodType === 'daily', fn ($q) => $q->whereDate('contributions.received_at', $date))
            ->when($periodType === 'yearly' && $year, fn ($q) => $q->whereYear('contributions.received_at', $year))
            ->when($periodType === 'quarterly' && $year, fn ($q) => $q->whereBetween('contributions.received_at', [Carbon::create($year, $month, 1)->startOfQuarter(), Carbon::create($year, $month, 1)->endOfQuarter()]))
            ->when($periodType === 'monthly' && $year, fn ($q) => $q->whereYear('contributions.received_at', $year))
            ->when($periodType === 'monthly' && $month, fn ($q) => $q->whereMonth('contributions.received_at', $month))
            ->groupBy('contributions.donor_id')
            ->select('contributions.donor_id', DB::raw('COALESCE(SUM(contribution_items.estimated_value), 0) as total'))
            ->pluck('total', 'donor_id');

        $rows = $donors->map(function (Donor $donor) use ($inKindTotalsByDonor) {
            $cash = (float) ($donor->total_cash_donations ?? 0);
            $inKind = (float) ($inKindTotalsByDonor[$donor->id] ?? 0);

            return [
                'donor_id' => $donor->id,
                'donor_name' => $donor->full_name,
                'email' => $donor->email,
                'phone' => $donor->contact_number,
                'total_donation_count' => (int) ($donor->total_donation_count ?? 0),
                'total_cash_donations' => $cash,
                'total_in_kind_donations' => $inKind,
                'combined_donation_value' => $cash + $inKind,
                'first_donation_date' => $this->formatDate($donor->first_donation_date),
                'last_donation_date' => $this->formatDate($donor->last_donation_date),
            ];
        });

        $rows = (match ($sort) {
            'highest' => $rows->sortByDesc('combined_donation_value'),
            'lowest' => $rows->sortBy('combined_donation_value'),
            'most_contributions' => $rows->sortByDesc('total_donation_count'),
            'latest' => $rows->sortByDesc('last_donation_date'),
            default => $rows->sortByDesc('combined_donation_value'),
        })->values();

        return [
            'rows' => $rows,
            'total_donors' => $rows->count(),
            'period_label' => $periodLabel,
            'filters' => [
                'year' => $year,
                'month' => $month,
                'period_type' => $periodType,
                'date' => $date,
                'search' => $search,
                'sort' => $sort,
            ],
        ];
    }

    private function formatDate(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->format('Y-m-d') : null;
    }
}

