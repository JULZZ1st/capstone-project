<?php

namespace App\Services\Reports;

use App\Models\CashDisbursement;
use App\Models\CashDisbursementPayment;
use App\Models\Contribution;
use App\Models\BankLedgerEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class FinancialLedgerReportBuilder
{
    public function build(int $year, int $month, string $periodType = 'monthly', ?string $date = null, ?string $search = null, ?string $sort = null): array
    {
        if ($periodType === 'quarterly') {
            $month = (int) (ceil($month / 3) * 3 - 2);
        }
        $periodStart = match ($periodType) {
            'daily' => Carbon::parse($date ?? now()->toDateString())->startOfDay(),
            'yearly' => Carbon::create($year, 1, 1)->startOfYear(),
            'quarterly' => Carbon::create($year, $month, 1)->startOfQuarter(),
            default => Carbon::create($year, $month, 1)->startOfMonth(),
        };
        $periodEnd = match ($periodType) {
            'daily' => $periodStart->copy()->endOfDay(),
            'yearly' => $periodStart->copy()->endOfYear(),
            'quarterly' => $periodStart->copy()->endOfQuarter(),
            default => $periodStart->copy()->endOfMonth(),
        };
        $periodLabel = match ($periodType) {
            'daily' => $periodStart->format('F j, Y'),
            'yearly' => $periodStart->format('Y'),
            'quarterly' => sprintf('Q%d %d', (int) ceil($month / 3), $year),
            default => $periodStart->format('F Y'),
        };

        $contributions = Contribution::query()
            ->with([
                'donor:id,full_name',
                'ledgerEntry:id,matched_contribution_id,status',
            ])
            ->where('type', 'cash')
            ->where(function ($query) {
                $query->where('status', '!=', 'cancelled')->orWhereNotNull('voided_at');
            })
            ->whereBetween('received_at', [$periodStart, $periodEnd])
            ->orderByDesc('received_at')
            ->get();

        $disbursements = CashDisbursement::query()
            ->with(['requester:id,name', 'payment:id,cash_disbursement_id,amount'])
            ->whereBetween('created_at', [$periodStart, $periodEnd])
            ->orderByDesc('created_at')
            ->get();

        $matches = static fn (string $value): bool => $search === null || str_contains(strtolower($value), strtolower(trim($search)));
        $contributions = $contributions->filter(fn ($row) => $matches(($row->donor?->full_name ?? '').' '.$row->paymentMethodLabel()))->values();
        $disbursements = $disbursements->filter(fn ($row) => $matches(($row->requester?->name ?? '').' '.$row->purpose))->values();

        $bankEntries = BankLedgerEntry::query()
            ->whereDate('transaction_date', '>=', $periodStart->toDateString())
            ->whereDate('transaction_date', '<=', $periodEnd->toDateString())
            ->get();

        $actualPaymentTotal = (float) CashDisbursementPayment::query()
            ->whereBetween('payment_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->whereNotNull('released_at')
            ->whereHas('disbursement', fn ($query) => $query->where('status', 'approved')->whereNull('voided_at'))
            ->sum('amount');

        return [
            'period' => $periodStart,
            'period_end' => $periodEnd,
            'period_label' => $periodLabel,
            'summary' => array_merge($this->summarize($contributions, $disbursements, $actualPaymentTotal), [
                'actual_payment_total' => $actualPaymentTotal,
                'bank_cleared_total' => (float) $bankEntries->where('status', 'reconciled')->sum('amount'),
                'bank_unmatched_total' => (float) $bankEntries->whereIn('status', ['unmatched', 'unreconciled'])->sum('amount'),
                'bank_voided_total' => (float) $bankEntries->where('status', 'voided')->sum('amount'),
            ]),
            'wire_sources' => $this->wireSourceBreakdown($contributions),
            'ledger' => $this->sortLedger($this->ledgerRows($contributions, $disbursements), $sort),
            'receipts' => $this->ledgerRows($contributions, collect())->filter(fn (array $row) => $row['entry_type'] === 'Contribution')->values(),
            'disbursements' => $this->ledgerRows(collect(), $disbursements)->values(),
        ];
    }

    private function sortLedger(Collection $rows, ?string $sort): Collection
    {
        return (match ($sort) {
            'oldest' => $rows->sortBy('received_at'),
            'highest' => $rows->sortByDesc('amount'),
            'lowest' => $rows->sortBy('amount'),
            'name_asc' => $rows->sortBy('donor_name', SORT_NATURAL | SORT_FLAG_CASE),
            'name_desc' => $rows->sortByDesc('donor_name', SORT_NATURAL | SORT_FLAG_CASE),
            default => $rows->sortByDesc('received_at'),
        })->values();
    }

    private function summarize(Collection $contributions, Collection $disbursements, float $actualPaymentTotal): array
    {
        $activeContributions = $contributions->reject(fn (Contribution $contribution) => $contribution->isVoided());
        // Only verified, active donations are eligible financial inflows. Pending,
        // rejected, cancelled, and voided records may remain visible in the detail
        // ledger for audit history, but must not increase available funds.
        $verifiedContributions = $activeContributions->filter(fn (Contribution $contribution) => $contribution->status === 'verified' && $this->isActualReceived($contribution));
        $reconciled = $verifiedContributions->filter(fn (Contribution $contribution) => $this->isReconciled($contribution));
        $pending = $activeContributions->filter(
            fn (Contribution $contribution) => $contribution->status === 'verified'
                && $this->isActualReceived($contribution)
                && ! $this->isReconciled($contribution)
                && $this->isElectronic($contribution)
        );
        $approvedDisbursements = $disbursements->filter(fn (CashDisbursement $disbursement) => $disbursement->status === 'approved' && ! $disbursement->isVoided());
        $disbursementTotal = (float) $approvedDisbursements->sum('amount');
        $paidOnApproved = (float) $approvedDisbursements->sum(fn (CashDisbursement $disbursement) => $disbursement->paymentAmount());
        $unpaidCommitments = max(0, $disbursementTotal - $paidOnApproved);
        $verifiedTotal = (float) $verifiedContributions->sum('amount');

        return [
            'reconciled_total' => (float) $reconciled->sum('amount'),
            'pending_clearing_total' => (float) $pending->sum('amount'),
            'verified_total' => $verifiedTotal,
            'recorded_total' => $verifiedTotal,
            'disbursement_total' => $disbursementTotal,
            'approved_commitment_total' => $disbursementTotal,
            'unpaid_commitment_total' => $unpaidCommitments,
            // Do not subtract approved requests here: approval is a commitment;
            // actual payment is the cash-out event.
            'net_total' => $verifiedTotal - $actualPaymentTotal,
        ];
    }

    private function wireSourceBreakdown(Collection $contributions): Collection
    {
        $methodLabels = array_merge(config('donations.payment_methods'), config('donations.legacy_payment_methods'));

        $totals = $contributions
            ->reject(fn (Contribution $contribution) => $contribution->isVoided())
            ->filter(fn (Contribution $contribution) => $contribution->status === 'verified' && $this->isActualReceived($contribution))
            ->groupBy('payment_method')
            ->map(fn (Collection $group) => (float) $group->sum('amount'))
            ->sortDesc();

        $max = (float) $totals->max();

        return $totals
            ->map(fn (float $amount, string $method) => [
                'method' => $method,
                'label' => $methodLabels[$method] ?? ucfirst($method),
                'amount' => $amount,
                'percentage' => $max > 0 ? (int) min(100, round($amount / $max * 100)) : 0,
            ])
            ->values();
    }

    private function ledgerRows(Collection $contributions, Collection $disbursements): Collection
    {
        $statuses = config('bank_reconciliation.receipt_statuses');

        $contributionRows = $contributions->map(function (Contribution $contribution) use ($statuses) {
            $statusKey = $contribution->isVoided() ? 'voided' : ($this->isReconciled($contribution) ? 'reconciled' : 'pending');

            return [
                'id' => $contribution->id,
                'entry_type' => 'Contribution',
                'donor_name' => $contribution->donor?->full_name ?? 'Unknown Donor',
                'purpose' => 'General Fund',
                'payment_method_label' => $contribution->paymentMethodLabel(),
                'amount' => (float) $contribution->amount,
                'received_at' => $contribution->received_at,
                'status_key' => $statusKey,
                'status_label' => $statusKey === 'voided' ? 'Voided' : $statuses[$statusKey]['label'],
                'status_class' => $statusKey === 'voided' ? 'bg-red-100 text-red-800 ring-red-200' : $statuses[$statusKey]['class'],
            ];
        });

        $disbursementRows = $disbursements->map(fn (CashDisbursement $disbursement) => [
            'id' => $disbursement->id,
            'entry_type' => 'Disbursement',
            'donor_name' => $disbursement->requester?->name ?? 'Unknown Requester',
            'purpose' => $disbursement->purpose,
            'payment_method_label' => 'Cash out',
            'amount' => (float) $disbursement->amount,
            'received_at' => $disbursement->created_at,
            'status_key' => $disbursement->isVoided() ? 'voided' : $disbursement->status,
            'status_label' => $disbursement->isVoided() ? 'Voided' : ucfirst($disbursement->status),
            'status_class' => $disbursement->isVoided() ? 'bg-red-100 text-red-800 ring-red-200' : 'bg-blue-100 text-blue-800 ring-blue-200',
        ]);

        return $contributionRows->concat($disbursementRows)->sortByDesc('received_at')->values();
    }

    private function isReconciled(Contribution $contribution): bool
    {
        return $contribution->ledgerEntry !== null && $contribution->ledgerEntry->status === 'reconciled';
    }

    private function isElectronic(Contribution $contribution): bool
    {
        return in_array($contribution->payment_method, config('donations.electronic_payment_methods'), true);
    }

    private function isActualReceived(Contribution $contribution): bool
    {
        if (! in_array($contribution->payment_method, ['check', 'cheque', 'pdc'], true)) {
            return true;
        }

        return strtolower((string) $contribution->cheque_status) === 'cleared';
    }
}
