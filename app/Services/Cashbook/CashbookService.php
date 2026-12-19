<?php

namespace App\Services\Cashbook;

use App\Models\CashDisbursementPayment;
use App\Models\CashbookAdjustingEntry;
use App\Models\CashbookBankDeposit;
use App\Models\CashbookCertification;
use App\Models\Contribution;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CashbookService
{
    public function availableLocalCash(mixed $date): float
    {
        return (float) $this->sourceRows(Carbon::parse($date)->endOfDay())->sum('local_delta');
    }

    public function availableBankCash(mixed $date, ?string $bankAccount = null): float
    {
        return (float) $this->sourceRows(Carbon::parse($date)->endOfDay(), $bankAccount)->sum('bank_delta');
    }

    public function availableCashDonationSources(mixed $date): Collection
    {
        $through = Carbon::parse($date)->endOfDay();

        return Contribution::query()->with('donor:id,full_name')->where('type', 'cash')->where('status', 'verified')->where('payment_method', 'cash')->whereNull('voided_at')->whereDate('received_at', '<=', $through->toDateString())->get()->map(function (Contribution $contribution) use ($through): array {
            $allocated = (float) CashbookBankDeposit::query()->where('source_contribution_id', $contribution->id)->whereDate('deposit_date', '<=', $through->toDateString())->sum('amount');
            $remaining = max(0, (float) $contribution->amount - $allocated);

            return ['id' => $contribution->id, 'reference' => $contribution->reference_number ?: 'CONTRIBUTION-'.$contribution->id, 'donor' => $contribution->donor?->full_name ?: 'Unknown donor', 'received_at' => $contribution->received_at, 'amount' => (float) $contribution->amount, 'allocated' => $allocated, 'remaining' => $remaining];
        })->filter(fn (array $source): bool => $source['remaining'] > 0)->values();
    }

    public function remainingCashDonationAmount(int $contributionId, mixed $date): float
    {
        $contribution = Contribution::query()->whereKey($contributionId)->where('type', 'cash')->where('status', 'verified')->where('payment_method', 'cash')->whereNull('voided_at')->first();
        if (! $contribution) return 0;

        $allocated = (float) CashbookBankDeposit::query()->where('source_contribution_id', $contribution->id)->whereDate('deposit_date', '<=', Carbon::parse($date)->toDateString())->sum('amount');
        return max(0, (float) $contribution->amount - $allocated);
    }

    public function build(?int $year = null, ?int $month = null, ?string $bankAccount = null): array
    {
        $year ??= now()->year;
        $month ??= now()->month;
        $timezone = config('cashbook.timezone', 'Asia/Manila');
        $start = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        return $this->buildRange($start, $end, $year, $month, 'monthly', $bankAccount);
    }

    public function buildDaily(string $date, ?string $bankAccount = null): array
    {
        $timezone = config('cashbook.timezone', 'Asia/Manila');
        $start = Carbon::parse($date, $timezone)->startOfDay();
        return $this->buildRange($start, $start->copy()->endOfDay(), $start->year, $start->month, 'daily', $bankAccount);
    }

    public function buildYearly(int $year, ?string $bankAccount = null): array
    {
        $timezone = config('cashbook.timezone', 'Asia/Manila');
        $start = Carbon::create($year, 1, 1, 0, 0, 0, $timezone)->startOfYear();
        $months = collect(range(1, 12))->map(fn (int $month): array => $this->build($year, $month, $bankAccount))->map(fn (array $month): array => [
            'month' => $month['month'], 'month_label' => $month['period_label'],
            'beginning_balance' => $month['beginning_balance'], 'total_cash_in' => $month['total_cash_in'],
            'total_cash_out' => $month['total_cash_out'], 'ending_balance' => $month['ending_balance'],
        ]);
        $last = $this->build($year, 12, $bankAccount);

        return [
            'mode' => 'yearly', 'year' => $year, 'month' => null, 'period_label' => (string) $year,
            'period_start' => $start, 'period_end' => $start->copy()->endOfYear(),
            'period_ended' => $start->copy()->endOfYear()->lessThanOrEqualTo(Carbon::today($timezone)),
            'certification_today' => Carbon::today($timezone), 'barangay_name' => $last['barangay_name'],
            'treasurer_name' => $last['treasurer_name'], 'rows' => collect(), 'months' => $months,
            'beginning_balance' => (float) $months->first()['beginning_balance'],
            'total_cash_in' => (float) $months->sum('total_cash_in'), 'total_cash_out' => (float) $months->sum('total_cash_out'),
            'ending_balance' => (float) $last['ending_balance'], 'ending_local_balance' => $last['ending_local_balance'],
            'ending_bank_balance' => $last['ending_bank_balance'], 'certification' => null,
        ];
    }

    public function buildReport(int $year, int $month, string $periodType = 'monthly', ?string $date = null, ?string $bankAccount = null): array
    {
        return match ($periodType) {
            'daily' => $this->buildDaily($date ?: Carbon::create($year, $month, 1)->toDateString(), $bankAccount),
            'yearly' => $this->buildYearly($year, $bankAccount),
            default => $this->build($year, $month, $bankAccount),
        };
    }

    private function buildRange(Carbon $start, Carbon $end, int $year, int $month, string $mode, ?string $bankAccount = null): array
    {
        $timezone = config('cashbook.timezone', 'Asia/Manila');
        $today = Carbon::today($timezone);
        $allRows = $this->sourceRows($end, $bankAccount);
        $openingRows = $allRows->filter(fn (array $row): bool => $row['date']->lt($start));
        $rows = $allRows->filter(fn (array $row): bool => $row['date']->betweenIncluded($start, $end))
            ->sortBy([['date', 'asc'], ['reference', 'asc']])->values();

        $localOpening = (float) $openingRows->sum('local_delta');
        $bankOpening = (float) $openingRows->sum('bank_delta');
        $localBalance = $localOpening;
        $bankBalance = $bankOpening;

        $rows = $rows->map(function (array $row) use (&$localBalance, &$bankBalance): array {
            $localBalance += $row['local_delta'];
            $bankBalance += $row['bank_delta'];
            return [...$row, 'local_balance' => $localBalance, 'bank_balance' => $bankBalance, 'combined_balance' => $localBalance + $bankBalance];
        });

        return [
            'mode' => $mode, 'year' => $year, 'month' => $month, 'period_label' => $mode === 'daily' ? $start->format('F j, Y') : $start->format('F Y'),
            'period_start' => $start, 'period_end' => $end,
            'period_ended' => $end->lessThanOrEqualTo($today), 'certification_today' => $today,
            'barangay_name' => config('cashbook.barangay_name') ?: (config('disbursements.barangay.location_barangay') ?: config('dashboard.barangay_name')),
            'treasurer_name' => config('cashbook.treasurer_name', 'Barangay Treasurer'),
            'rows' => $rows,
            'beginning_balance' => $localOpening + $bankOpening,
            'beginning_local_balance' => $localOpening, 'beginning_bank_balance' => $bankOpening,
            'total_cash_in' => (float) $rows->sum('external_inflow'),
            'total_cash_out' => (float) $rows->sum('external_outflow'),
            'ending_balance' => $localBalance + $bankBalance,
            'ending_local_balance' => $localBalance, 'ending_bank_balance' => $bankBalance,
            'local_collections' => (float) $rows->sum('local_collection'),
            'local_deposits' => (float) $rows->sum('local_deposit'),
            'bank_deposits' => (float) $rows->sum('bank_deposit'),
            'bank_outflows' => (float) $rows->sum('bank_outflow'),
            'certification' => CashbookCertification::query()->where('year', $year)->where('month', $month)->first(),
            'unsupported_sections' => config('cashbook.unsupported_sections'),
        ];
    }

    private function sourceRows(Carbon $through, ?string $bankAccount = null): Collection
    {
        $rows = collect();

        Contribution::query()->with(['donor:id,full_name', 'ledgerEntry'])->where('type', 'cash')->where('status', 'verified')->whereNull('voided_at')
            ->whereDate('received_at', '<=', $through->toDateString())->get()->each(function (Contribution $entry) use ($rows, $bankAccount): void {
                $account = $this->donationAccount($entry);
                if ($account === null) return;
                $date = $entry->received_at;
                $source = 'Verified donation';
                if (in_array($entry->payment_method, ['check', 'cheque', 'pdc'], true)) {
                    if ($entry->cheque_status !== 'Cleared' && $entry->ledgerEntry?->status !== 'reconciled') return;
                    $date = $entry->cheque_status_date ?: $entry->ledgerEntry?->transaction_date ?: $entry->check_date ?: $entry->received_at;
                    $source = 'Cleared incoming cheque';
                } elseif ($entry->payment_method === 'bank_transfer') {
                    $date = $entry->bank_deposit_date ?: $entry->received_at;
                }
                $isBank = $account === 'bank';
                if ($isBank && $bankAccount !== null && (($entry->reconciliation_bank_account ?: $entry->registered_bank_account ?: config('bank_reconciliation.bank_accounts.0')) !== $bankAccount)) return;
                $amount = (float) $entry->amount;
                $rows->push($this->row($date ?? now(), $entry->reference_number ?: 'CONTRIBUTION-'.$entry->id,
                    ($source === 'Cleared incoming cheque' ? 'Cleared cheque - ' : 'Verified cash donation - ').($entry->donor?->full_name ?? 'Unknown donor'), $isBank ? 0 : $amount, 0, 0,
                    $isBank ? $amount : 0, 0, $source, $entry->id, $account, $amount, 0));
            });

        CashDisbursementPayment::query()->with('disbursement:id,purpose,status,voided_at')->whereDate('payment_date', '<=', $through->toDateString())->when($bankAccount !== null, function ($query) use ($bankAccount): void {
            $primary = config('bank_reconciliation.bank_accounts.0');
            $query->where(function ($query) use ($bankAccount, $primary): void {
                $query->where('payment_method', 'cash')
                    ->orWhere(function ($query) use ($bankAccount, $primary): void {
                        $query->whereIn('payment_method', ['bank_transfer', 'check', 'cheque', 'pdc'])
                            ->where(function ($query) use ($bankAccount, $primary): void {
                                $query->where('bank_account', $bankAccount);
                                if ($bankAccount === $primary) {
                                    $query->orWhereNull('bank_account');
                                }
                            });
                    });
            });
        })
            ->whereHas('disbursement', fn ($query) => $query->where('status', 'approved')->whereNull('voided_at'))
            ->get()->each(function (CashDisbursementPayment $entry) use ($rows): void {
                $isBank = in_array($entry->payment_method, ['bank_transfer', 'check'], true); $amount = (float) $entry->amount;
                $rows->push($this->row($entry->payment_date, $entry->reference_number ?: 'DISBURSEMENT-'.$entry->cash_disbursement_id,
                    'Released fund request - '.($entry->disbursement?->purpose ?? 'Disbursement'), 0, $isBank ? 0 : $amount, 0,
                    0, $isBank ? $amount : 0, 'Released disbursement', $entry->cash_disbursement_id, $isBank ? 'bank' : 'local', 0, $amount));
            });

        CashbookBankDeposit::query()->whereDate('deposit_date', '<=', $through->toDateString())->when($bankAccount !== null, fn ($query) => $query->where('bank_account', $bankAccount))->get()->each(function (CashbookBankDeposit $entry) use ($rows): void {
            $amount = (float) $entry->amount;
            $rows->push($this->row($entry->deposit_date, $entry->reference_number, 'Deposit of Local Treasury collections - '.($entry->remarks ?: 'Bank deposit'), 0, 0, $amount, $amount, 0, 'Internal bank deposit transfer', $entry->id, 'transfer', 0, 0));
        });

        CashbookAdjustingEntry::query()->whereDate('transaction_date', '<=', $through->toDateString())->when($bankAccount !== null, fn ($query) => $query->forBankAccount($bankAccount))->when($this->hideDevelopmentEntries(), fn ($query) => $query->whereNotIn('reference_number', config('cashbook.development_references', [])))->get()->each(function (CashbookAdjustingEntry $entry) use ($rows): void {
            $amount = (float) $entry->amount; $inflow = $entry->isInflow() ? $amount : 0; $outflow = $entry->isInflow() ? 0 : $amount;
            $rows->push($this->row($entry->transaction_date, $entry->reference_number, $entry->description.' - '.$entry->explanation, 0, 0, 0, $inflow, $outflow, 'Bank adjustment', $entry->id, 'bank', $inflow, $outflow));
        });

        return $rows->sortBy([['date', 'asc'], ['reference', 'asc']])->values();
    }

    private function donationAccount(Contribution $entry): ?string
    {
        if ($entry->payment_method === 'cash') return 'local';
        if (in_array($entry->payment_method, ['bank_transfer', 'check', 'cheque', 'pdc'], true)) return 'bank';
        return filled($entry->reconciliation_bank_account) || filled($entry->registered_bank_account) ? 'bank' : null;
    }

    private function hideDevelopmentEntries(): bool
    {
        $configured = config('cashbook.hide_development_entries');
        return $configured === null ? app()->environment(['local', 'testing']) : (bool) $configured;
    }

    private function row(mixed $date, string $reference, string $particulars, float $localCollection, float $localOutflow, float $localDeposit, float $bankDeposit, float $bankOutflow, string $source, int $sourceId, string $account, float $externalInflow, float $externalOutflow): array
    {
        return ['date' => $date instanceof Carbon ? $date : Carbon::parse($date), 'particulars' => $particulars, 'reference' => $reference,
            'local_collection' => $localCollection, 'local_outflow' => $localOutflow, 'local_cash_outflow' => $localOutflow, 'local_deposit' => $localDeposit, 'bank_deposit' => $bankDeposit, 'bank_outflow' => $bankOutflow,
            'particulars' => $localOutflow > 0 ? $particulars.' - Local cash outflow '.number_format($localOutflow, 2) : $particulars,
            'local_delta' => $localCollection - $localDeposit - $localOutflow, 'bank_delta' => $bankDeposit - $bankOutflow,
            'external_inflow' => $externalInflow, 'external_outflow' => $externalOutflow, 'source' => $source, 'source_id' => $sourceId, 'account' => $account];
    }
}
