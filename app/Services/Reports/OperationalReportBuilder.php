<?php

namespace App\Services\Reports;

use App\Models\BankLedgerEntry;
use App\Models\CashbookAdjustingEntry;
use App\Models\CashDisbursement;
use App\Models\CashDisbursementPayment;
use App\Models\Contribution;
use App\Services\BankReconciliation\UpdateChequeStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class OperationalReportBuilder
{
    public function __construct(private readonly UpdateChequeStatus $chequeStatus) {}

    public function build(string $type, int $year, int $month, string $periodType = 'monthly', ?string $date = null, ?string $status = null, ?string $transactionType = null, ?string $instrument = null, ?string $direction = null, ?string $search = null): array
    {
        [$start, $end] = $this->range($year, $month, $periodType, $date);

        $rows = match ($type) {
            'bank-transactions' => $this->bankTransactions($start, $end, $status, $transactionType, $search),
            'cheque-pdc' => $this->chequesEnhanced($start, $end, $status, $instrument, $direction, $search),
            'fund-requests' => $this->fundRequests($start, $end, $status, $search),
            'donations' => $this->donations($start, $end, $status, $search),
            default => collect(),
        };

        $result = [
            'period_label' => match ($periodType) { 'daily' => $start->format('F j, Y'), 'quarterly' => 'Q'.(int) ceil($month / 3).' '.$year, 'yearly' => $start->format('Y'), default => $start->format('F Y') },
            'rows' => $rows,
            'count' => $rows->count(),
            'total' => (float) $rows->sum('amount'),
        ];

        if ($type === 'bank-transactions') {
            $result['summary'] = [
                'deposits' => (float) $rows->where('type', 'deposit')->sum('amount'),
                'withdrawals' => (float) $rows->where('type', 'withdrawal')->sum('amount'),
            ];
            $result['summary']['net'] = $result['summary']['deposits'] - $result['summary']['withdrawals'];
        }

        if ($type === 'cheque-pdc') {
            $result['summary'] = [
                'cleared' => $this->chequeSummary($rows, 'Cleared'),
                'pending' => $this->chequeSummary($rows, null, ['Received', 'Deposited', 'Pending Clearance', 'Issued']),
                'unsuccessful' => $this->chequeSummary($rows, null, ['Bounced', 'Cancelled']),
            ];
        }

        return $result;
    }

    private function range(int $year, int $month, string $periodType, ?string $date): array
    {
        $start = match ($periodType) {
            'daily' => Carbon::parse($date ?: now()->toDateString())->startOfDay(),
            'yearly' => Carbon::create($year, 1, 1)->startOfYear(),
            'quarterly' => Carbon::create($year, $month, 1)->startOfQuarter(),
            default => Carbon::create($year, $month, 1)->startOfMonth(),
        };
        return [$start, match ($periodType) { 'daily' => $start->copy()->endOfDay(), 'quarterly' => $start->copy()->endOfQuarter(), 'yearly' => $start->copy()->endOfYear(), default => $start->copy()->endOfMonth() }];
    }

    private function bankTransactions(Carbon $start, Carbon $end, ?string $status, ?string $type, ?string $search): Collection
    {
        $ledger = BankLedgerEntry::query()
            ->with(['cashbookBankDeposit.sourceContribution', 'matchedContribution', 'matchedDisbursements'])
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->get();

        $rows = $ledger->map(function (BankLedgerEntry $entry): array {
            $contribution = $entry->matchedContribution ?: $entry->cashbookBankDeposit?->sourceContribution;
            $disbursement = $entry->matchedDisbursements->first();
            $isWithdrawal = $entry->isWithdrawal();

            return [
                'date' => $entry->transaction_date,
                'reference' => $entry->reference_number ?: $entry->statement_id,
                'description' => $entry->description ?: ($isWithdrawal ? ($disbursement?->purpose ?: 'Bank withdrawal') : ($contribution?->purpose_name ?: 'Bank deposit')),
                'source' => $isWithdrawal ? ($disbursement?->purpose ?: 'Bank withdrawal') : ($contribution?->purpose_name ?: 'Bank deposit'),
                'linked_record' => $isWithdrawal
                    ? ($disbursement?->obr_number ?: $disbursement?->dv_number ?: ($disbursement ? 'Fund Request #'.$disbursement->id : null))
                    : ($contribution?->reference_number ?: ($entry->cashbookBankDeposit?->reference_number ?: null)),
                'linked_url' => $isWithdrawal && $disbursement
                    ? route('disbursements.show', $disbursement)
                    : ($contribution ? route('donations.show', $contribution) : null),
                'type' => $isWithdrawal ? 'withdrawal' : 'deposit',
                'amount' => (float) $entry->amount,
                'status' => $isWithdrawal ? ($entry->status === 'reconciled' ? 'Reconciled' : 'For review') : ($contribution?->payment_method === 'check' && $contribution?->cheque_status === 'Cleared' ? 'Cleared' : ($entry->cashbook_bank_deposit_id ? 'Deposited' : ($contribution?->status === 'verified' ? 'Verified' : 'Posted'))),
                'reconciliation_status' => str_replace('_', ' ', (string) ($entry->status ?: 'unmatched')),
            ];
        });

        $directDonations = Contribution::query()
            ->where('type', 'cash')->whereIn('payment_method', array_values(array_diff(config('donations.electronic_payment_methods'), ['check'])) )
            ->where('status', 'verified')->whereNull('voided_at')->whereDoesntHave('ledgerEntry')
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('bank_deposit_date', [$start->toDateString(), $end->toDateString()])
                    ->orWhere(function ($query) use ($start, $end) {
                        $query->whereNull('bank_deposit_date')->whereBetween('received_at', [$start, $end]);
                    });
            })->get()->map(fn (Contribution $contribution): array => [
                'date' => $contribution->reconciliationDate(),
                'reference' => $contribution->reconciliationReference() ?: 'Donation #'.$contribution->id,
                'description' => $contribution->purpose_name ?: 'Direct bank donation',
                'source' => $contribution->purpose_name ?: 'Direct bank donation',
                'linked_record' => $contribution->reference_number ?: 'Donation #'.$contribution->id,
                'linked_url' => route('donations.show', $contribution),
                'type' => 'deposit', 'amount' => (float) $contribution->amount,
                'status' => 'Verified', 'reconciliation_status' => 'not in bank ledger',
            ]);

        $payments = CashDisbursementPayment::query()->with('disbursement')
            ->whereIn('payment_method', ['bank_transfer', 'check'])
            ->whereBetween('payment_date', [$start->toDateString(), $end->toDateString()])->get();
        $matchedDisbursementIds = $ledger->flatMap(fn (BankLedgerEntry $entry) => $entry->matchedDisbursements->pluck('id'))->unique();
        $withdrawals = $payments->reject(fn (CashDisbursementPayment $payment) => $matchedDisbursementIds->contains($payment->cash_disbursement_id))
            ->map(fn (CashDisbursementPayment $payment): array => [
                'date' => $payment->payment_date,
                'reference' => $payment->reference_number ?: ($payment->disbursement?->dv_number ?: $payment->disbursement?->supporting_reference),
                'description' => $payment->disbursement?->purpose ?: 'Released disbursement',
                'source' => $payment->disbursement?->purpose ?: 'Released disbursement',
                'linked_record' => $payment->disbursement?->obr_number ?: ($payment->disbursement?->dv_number ?: 'Fund Request #'.$payment->cash_disbursement_id),
                'linked_url' => $payment->disbursement ? route('disbursements.show', $payment->disbursement) : null,
                'type' => 'withdrawal', 'amount' => (float) $payment->amount,
                'status' => 'Released', 'reconciliation_status' => 'not in bank ledger',
            ]);

        $adjustments = CashbookAdjustingEntry::query()->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])->get()
            ->map(fn (CashbookAdjustingEntry $entry): array => [
                'date' => $entry->transaction_date, 'reference' => $entry->reference_number,
                'description' => 'Bank adjustment — '.$entry->description, 'source' => 'Bank adjustment',
                'linked_record' => null, 'linked_url' => null, 'type' => $entry->isInflow() ? 'deposit' : 'withdrawal',
                'amount' => (float) $entry->amount, 'status' => 'Posted', 'reconciliation_status' => 'not applicable',
            ]);

        return $rows->concat($directDonations)->concat($withdrawals)->concat($adjustments)
            ->filter(fn (array $row) => ! $type || $type === 'all' || $row['type'] === $type)
            ->filter(fn (array $row) => ! $status || $status === 'all' || strtolower($row['status']) === strtolower($status))
            ->filter(fn (array $row) => ! $search || str_contains(strtolower(implode(' ', array_filter([$row['reference'], $row['description'], $row['source'], $row['linked_record'], $row['reconciliation_status']] ))), strtolower(trim($search))))
            ->sortByDesc('date')->values();
    }

    private function cheques(Carbon $start, Carbon $end, ?string $status): Collection
    {
        $incoming = Contribution::query()->with('donor:id,full_name')->where('type', 'cash')->whereIn('payment_method', ['check', 'cheque', 'pdc'])
            ->whereBetween('received_at', [$start, $end])->when($status && $status !== 'all', fn ($q) => $q->where('cheque_status', $status))->get()
            ->map(fn (Contribution $row) => ['date' => $row->check_date ?: $row->received_at, 'reference' => $row->check_number ?: $row->reference_number, 'description' => 'Incoming cheque / PDC — '.($row->donor?->full_name ?: 'Unknown donor'), 'type' => 'incoming', 'instrument' => $row->instrument_type, 'instrument_label' => $row->instrumentTypeLabel(), 'maturity_date' => $row->maturity_date, 'amount' => (float) $row->amount, 'status' => $row->cheque_status ?: 'uncleared']);
        $outgoing = CashDisbursementPayment::query()->with('disbursement:id,recipient,purpose')->whereIn('payment_method', ['check', 'cheque', 'pdc'])
            ->whereBetween('payment_date', [$start->toDateString(), $end->toDateString()])->when($status && $status !== 'all', fn ($q) => $q->where('cheque_status', $status))->get()
            ->map(fn (CashDisbursementPayment $row) => ['date' => $row->payment_date, 'reference' => $row->reference_number, 'description' => 'Outgoing cheque / PDC — '.($row->disbursement?->recipient ?: $row->disbursement?->purpose), 'type' => 'outgoing', 'instrument' => $row->instrument_type, 'instrument_label' => $row->instrumentTypeLabel(), 'maturity_date' => $row->maturity_date, 'amount' => (float) $row->amount, 'status' => $row->cheque_status ?: 'issued']);
        return $incoming->concat($outgoing)->sortByDesc('date')->values();
    }

    private function chequesEnhanced(Carbon $start, Carbon $end, ?string $status, ?string $instrument = null, ?string $direction = null, ?string $search = null): Collection
    {
        $incoming = Contribution::query()->with(['donor:id,full_name', 'ledgerEntry'])
            ->where('type', 'cash')->whereIn('payment_method', ['check', 'cheque', 'pdc'])->whereNull('voided_at')->get()
            ->map(function (Contribution $row): array {
                $status = $this->chequeStatus->currentStatusFor($row, 'incoming');
                return ['date' => $row->check_date ?: $row->received_at, 'cheque_date' => $row->check_date, 'maturity_date' => $row->maturity_date, 'clearing_date' => $status === 'Cleared' ? $row->cheque_status_date : null,
                    'reference' => $row->check_number ?: $row->reference_number, 'description' => $row->donor?->full_name ?: 'Unknown donor', 'linked_record' => $row->reference_number ?: 'Donation #'.$row->id,
                    'linked_url' => route('donations.show', $row), 'direction' => 'incoming', 'type' => 'Incoming', 'instrument' => $row->instrument_type,
                    'instrument_label' => $row->instrumentTypeLabel(), 'amount' => (float) $row->amount, 'status' => $status];
            });
        $outgoing = CashDisbursementPayment::query()->with(['disbursement.withdrawalMatch'])
            ->whereIn('payment_method', ['check', 'cheque', 'pdc'])->get()
            ->map(function (CashDisbursementPayment $row): array {
                $status = $this->chequeStatus->currentStatusFor($row, 'outgoing');
                return ['date' => $row->payment_date, 'cheque_date' => $row->payment_date, 'maturity_date' => $row->maturity_date, 'clearing_date' => $status === 'Cleared' ? $row->cheque_status_date : null,
                    'reference' => $row->reference_number, 'description' => $row->disbursement?->recipient ?: ($row->disbursement?->purpose ?: 'Unknown payee'), 'linked_record' => $row->disbursement?->dv_number ?: 'Fund Request #'.$row->cash_disbursement_id,
                    'linked_url' => $row->disbursement ? route('disbursements.show', $row->disbursement) : null, 'direction' => 'outgoing', 'type' => 'Outgoing', 'instrument' => $row->instrument_type,
                    'instrument_label' => $row->instrumentTypeLabel(), 'amount' => (float) $row->amount, 'status' => $status];
            });
        return $incoming->concat($outgoing)
            ->filter(fn (array $row) => $row['date'] && $row['date']->betweenIncluded($start, $end))
            ->filter(fn (array $row) => ! $status || $status === 'all' || strtolower($row['status']) === strtolower($status))
            ->filter(fn (array $row) => ! $instrument || $instrument === 'all' || $row['instrument'] === $instrument)
            ->filter(fn (array $row) => ! $direction || $direction === 'all' || $row['direction'] === $direction)
            ->filter(fn (array $row) => ! $search || str_contains(strtolower(implode(' ', array_filter([$row['reference'], $row['description'], $row['linked_record'], $row['instrument_label']]))), strtolower($search)))
            ->sortByDesc('date')->values();
    }

    private function chequeSummary(Collection $rows, ?string $status = null, array $statuses = []): array
    {
        $matching = $status ? $rows->where('status', $status) : $rows->whereIn('status', $statuses);
        return ['amount' => (float) $matching->sum('amount'), 'count' => $matching->count()];
    }

    private function fundRequests(Carbon $start, Carbon $end, ?string $status, ?string $search): Collection
    {
        return CashDisbursement::query()->with('requester:id,name')->whereBetween('requested_date', [$start->toDateString(), $end->toDateString()])
            ->when($status && $status !== 'all', fn ($q) => $q->where('status', $status))->orderByDesc('requested_date')->get()
            ->map(fn (CashDisbursement $row) => ['date' => $row->requested_date, 'reference' => $row->dv_number ?: 'FR-'.$row->id, 'description' => ($row->purpose ?: 'Fund request').' — '.($row->requester?->name ?: 'Unknown requester'), 'type' => $row->status, 'amount' => (float) $row->amount, 'status' => $row->payment_status ?: $row->status])
            ->filter(fn (array $row) => ! $search || str_contains(strtolower($row['reference'].' '.$row['description'].' '.$row['type'].' '.$row['status']), strtolower(trim($search))))
            ->values();
    }

    private function donations(Carbon $start, Carbon $end, ?string $status, ?string $search): Collection
    {
        return Contribution::query()->with('donor:id,full_name')->whereBetween('received_at', [$start, $end])
            ->when($status && $status !== 'all', fn ($q) => $q->where('status', $status))->orderByDesc('received_at')->get()
            ->map(fn (Contribution $row) => ['date' => $row->received_at, 'reference' => $row->official_receipt_number ?: $row->reference_number, 'description' => ($row->donor?->full_name ?: 'Unknown donor').' — '.ucfirst($row->type), 'type' => $row->payment_method, 'amount' => (float) $row->amount, 'status' => $row->status])
            ->filter(fn (array $row) => ! $search || str_contains(strtolower($row['reference'].' '.$row['description'].' '.$row['type'].' '.$row['status']), strtolower(trim($search))))
            ->values();
    }
}
