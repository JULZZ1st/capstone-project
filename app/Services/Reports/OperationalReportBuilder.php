<?php

namespace App\Services\Reports;

use App\Models\BankLedgerEntry;
use App\Models\CashDisbursement;
use App\Models\CashDisbursementPayment;
use App\Models\Contribution;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class OperationalReportBuilder
{
    public function build(string $type, int $year, int $month, string $periodType = 'monthly', ?string $date = null, ?string $status = null, ?string $transactionType = null): array
    {
        [$start, $end] = $this->range($year, $month, $periodType, $date);

        $rows = match ($type) {
            'bank-transactions' => $this->bankTransactions($start, $end, $status, $transactionType),
            'cheque-pdc' => $this->cheques($start, $end, $status),
            'fund-requests' => $this->fundRequests($start, $end, $status),
            'donations' => $this->donations($start, $end, $status),
            default => collect(),
        };

        return [
            'period_label' => match ($periodType) { 'daily' => $start->format('F j, Y'), 'yearly' => $start->format('Y'), default => $start->format('F Y') },
            'rows' => $rows,
            'count' => $rows->count(),
            'total' => (float) $rows->sum('amount'),
        ];
    }

    private function range(int $year, int $month, string $periodType, ?string $date): array
    {
        $start = match ($periodType) {
            'daily' => Carbon::parse($date ?: now()->toDateString())->startOfDay(),
            'yearly' => Carbon::create($year, 1, 1)->startOfYear(),
            default => Carbon::create($year, $month, 1)->startOfMonth(),
        };
        return [$start, match ($periodType) { 'daily' => $start->copy()->endOfDay(), 'yearly' => $start->copy()->endOfYear(), default => $start->copy()->endOfMonth() }];
    }

    private function bankTransactions(Carbon $start, Carbon $end, ?string $status, ?string $type): Collection
    {
        return BankLedgerEntry::query()->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->when($status && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($type && $type !== 'all', fn ($q) => $q->where('transaction_type', $type))
            ->orderByDesc('transaction_date')->get()->map(fn (BankLedgerEntry $entry) => [
                'date' => $entry->transaction_date, 'reference' => $entry->reference_number ?: $entry->statement_id,
                'description' => $entry->description, 'type' => $entry->transaction_type ?: 'deposit',
                'amount' => (float) $entry->amount, 'status' => $entry->status,
            ]);
    }

    private function cheques(Carbon $start, Carbon $end, ?string $status): Collection
    {
        $incoming = Contribution::query()->with('donor:id,full_name')->where('type', 'cash')->whereIn('payment_method', ['check', 'cheque', 'pdc'])
            ->whereBetween('received_at', [$start, $end])->when($status && $status !== 'all', fn ($q) => $q->where('cheque_status', $status))->get()
            ->map(fn (Contribution $row) => ['date' => $row->check_date ?: $row->received_at, 'reference' => $row->check_number ?: $row->reference_number, 'description' => 'Incoming cheque / PDC — '.($row->donor?->full_name ?: 'Unknown donor'), 'type' => 'incoming', 'amount' => (float) $row->amount, 'status' => $row->cheque_status ?: 'uncleared']);
        $outgoing = CashDisbursementPayment::query()->with('disbursement:id,recipient,purpose')->whereIn('payment_method', ['check', 'cheque', 'pdc'])
            ->whereBetween('payment_date', [$start->toDateString(), $end->toDateString()])->when($status && $status !== 'all', fn ($q) => $q->where('cheque_status', $status))->get()
            ->map(fn (CashDisbursementPayment $row) => ['date' => $row->payment_date, 'reference' => $row->reference_number, 'description' => 'Outgoing cheque / PDC — '.($row->disbursement?->recipient ?: $row->disbursement?->purpose), 'type' => 'outgoing', 'amount' => (float) $row->amount, 'status' => $row->cheque_status ?: 'issued']);
        return $incoming->concat($outgoing)->sortByDesc('date')->values();
    }

    private function fundRequests(Carbon $start, Carbon $end, ?string $status): Collection
    {
        return CashDisbursement::query()->with('requester:id,name')->whereBetween('requested_date', [$start->toDateString(), $end->toDateString()])
            ->when($status && $status !== 'all', fn ($q) => $q->where('status', $status))->orderByDesc('requested_date')->get()
            ->map(fn (CashDisbursement $row) => ['date' => $row->requested_date, 'reference' => $row->dv_number ?: 'FR-'.$row->id, 'description' => ($row->purpose ?: 'Fund request').' — '.($row->requester?->name ?: 'Unknown requester'), 'type' => $row->status, 'amount' => (float) $row->amount, 'status' => $row->payment_status ?: $row->status]);
    }

    private function donations(Carbon $start, Carbon $end, ?string $status): Collection
    {
        return Contribution::query()->with('donor:id,full_name')->whereBetween('received_at', [$start, $end])
            ->when($status && $status !== 'all', fn ($q) => $q->where('status', $status))->orderByDesc('received_at')->get()
            ->map(fn (Contribution $row) => ['date' => $row->received_at, 'reference' => $row->official_receipt_number ?: $row->reference_number, 'description' => ($row->donor?->full_name ?: 'Unknown donor').' — '.ucfirst($row->type), 'type' => $row->payment_method, 'amount' => (float) $row->amount, 'status' => $row->status]);
    }
}
