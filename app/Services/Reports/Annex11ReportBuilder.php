<?php

namespace App\Services\Reports;

use App\Models\BankReconciliation;
use App\Models\ReconciliationDiscrepancy;
use Illuminate\Support\Collection;

class Annex11ReportBuilder
{
    private const CHECK_TYPES = ['outstanding_check'];
    private const DEPOSIT_TYPES = ['deposit_in_transit', 'cash_not_deposited'];
    private const DEBIT_MEMO_TYPES = ['bank_charge'];
    private const CREDIT_MEMO_TYPES = ['interest'];
    private const OTHER_ADJUSTMENT_TYPES = ['unmatched_amount', 'recording_error', 'unidentified_transaction', 'other'];

    public function build(int $periodId): array
    {
        $period = BankReconciliation::query()->with([
            'discrepancies.bankLedgerEntry.matchedContribution',
            'discrepancies.bankLedgerEntry.matchedDisbursements.payment',
            'discrepancies.systemRecord',
            'preparer', 'approver',
        ])->findOrFail($periodId);

        $discrepancies = $period->discrepancies;
        $timingUnresolved = $discrepancies->where('classification', 'timing_difference')->where('resolution_status', 'unresolved');
        $accountingSettled = $discrepancies->where('classification', 'accounting_adjustment')->whereIn('resolution_status', ['resolved', 'accounted']);

        $outstandingChecks = $timingUnresolved->whereIn('type', self::CHECK_TYPES);
        $depositsInTransit = $timingUnresolved->whereIn('type', self::DEPOSIT_TYPES);
        $debitMemos = $accountingSettled->whereIn('type', self::DEBIT_MEMO_TYPES);
        $creditMemos = $accountingSettled->whereIn('type', self::CREDIT_MEMO_TYPES);
        $otherAdjustments = $accountingSettled->whereIn('type', self::OTHER_ADJUSTMENT_TYPES);
        $blockingDiscrepancies = $discrepancies->filter(fn (ReconciliationDiscrepancy $item) => $item->needsFurtherAction())->values();

        $bookOpening = (float) ($period->book_opening_balance ?? $period->opening_balance ?? 0);
        $bookUnadjusted = $bookOpening + (float) $period->financial_ledger_cash_in - (float) $period->financial_ledger_cash_out;

        $bankAccount = $period->bank_account;
        $bankProfile = collect(config('bank_reconciliation.bank_profiles', []))->get($bankAccount, []);
        $barangayProfile = config('disbursements.barangay', []);
        $configuration = app(Annex11ExportPolicy::class)->snapshot($period);
        $exportState = app(Annex11ExportPolicy::class)->state($period);
        $setting = fn (string $key): ?string => $configuration[$key] ?? null;
        $telephoneNumber = $setting('telephone_number') ?: ($barangayProfile['tel_no'] ?? null);
        $bankBranch = $setting('bank_branch') ?: ($bankProfile['branch'] ?? null);
        $accountNumber = $setting('current_account_number') ?: ($bankProfile['account_number'] ?? null);
        $accountant = $setting('city_municipal_accountant');

        return [
            'period' => $period,
            'is_draft' => ! $period->isApproved(),
            'configuration_complete' => $exportState['configuration_complete'],
            'configuration_warning' => $exportState['warning'],
            'barangay' => [
                'name' => $barangayProfile['location_barangay'] ?? $barangayProfile['name'] ?? null,
                'tel_no' => $telephoneNumber,
                'city_municipality' => $barangayProfile['city_municipality'] ?? null,
                'province' => $barangayProfile['province'] ?? null,
            ],
            'bank' => [
                'bank_name' => $bankProfile['bank_name'] ?? $bankAccount,
                'branch' => $bankBranch,
                'account_number' => $accountNumber,
            ],
            'report_date' => ($period->approved_at ?: $period->period_end)?->format('F d, Y'),
            'prepared_by' => $accountant,
            'prepared_by_user' => $period->preparer?->name,
            'approved_by' => $period->approver?->name,
            'approved_at' => $period->approved_at,
            'book_unadjusted' => $bookUnadjusted,
            'bank_unadjusted' => $period->bank_ending_balance === null ? null : (float) $period->bank_ending_balance,
            'book_adjusted' => $period->adjusted_book_balance === null ? null : (float) $period->adjusted_book_balance,
            'bank_adjusted' => $period->adjusted_bank_balance === null ? null : (float) $period->adjusted_bank_balance,
            'blocking_discrepancies' => $blockingDiscrepancies,
            'blocking_discrepancy_count' => $blockingDiscrepancies->count(),
            'breakdown' => [
                'bank' => [
                    'unadjusted' => $period->bank_ending_balance === null ? null : (float) $period->bank_ending_balance,
                    'deposits_in_transit' => (float) $depositsInTransit->sum('amount'),
                    'outstanding_checks' => (float) $outstandingChecks->sum('amount'),
                    'adjusted' => $period->adjusted_bank_balance === null ? null : (float) $period->adjusted_bank_balance,
                ],
                'book' => [
                    'unadjusted' => $bookUnadjusted,
                    'credit_memos' => (float) $creditMemos->sum('adjustment_amount'),
                    'debit_memos' => (float) $debitMemos->sum('adjustment_amount'),
                    'other_items' => (float) $otherAdjustments->sum('adjustment_amount'),
                    'adjusted' => $period->adjusted_book_balance === null ? null : (float) $period->adjusted_book_balance,
                ],
            ],
            'schedule' => $discrepancies->sortByDesc('created_at')->values()->map(fn (ReconciliationDiscrepancy $item): array => $this->scheduleRow($item)),
            'lines' => [
                ['label' => 'Check Issued not taken up:', 'header' => true],
                $this->untrackedLine('By the Barangay'),
                $this->bankLine('By the Bank', $outstandingChecks, negate: true),
                ['label' => 'Check Issued Overstated:', 'header' => true],
                $this->untrackedLine('By the Barangay'),
                $this->untrackedLine('By the Bank'),
                ['label' => 'Check Issued Understated', 'header' => true],
                $this->untrackedLine('By the Barangay'),
                $this->untrackedLine('By the Bank'),
                ['label' => 'Deposits not taken up:', 'header' => true],
                $this->untrackedLine('By the Barangay'),
                $this->bankLine('By the Bank', $depositsInTransit, negate: false),
                ['label' => 'Deposits Overstated:', 'header' => true],
                $this->untrackedLine('By the Barangay'),
                $this->untrackedLine('By the Bank'),
                ['label' => 'Deposit Understated:', 'header' => true],
                $this->untrackedLine('By the Barangay'),
                $this->untrackedLine('By the Bank'),
                ['label' => 'Bank Debit/Credit Memos, Not taken up by the Barangay:', 'header' => true],
                $this->bookLine('Debit Memo', $debitMemos, indent: true),
                $this->bookLine('Credit Memo', $creditMemos, indent: true),
                $this->bookLine('Other Reconciling Items', $otherAdjustments, indent: false),
            ],
            'unresolved_amount' => (float) $period->unresolved_discrepancy_amount,
        ];
    }

    /**
     * A row Annex 11 defines but this system has no way to produce (no "by the Barangay"
     * book-side check/deposit correction, no overstated/understated distinction tracked).
     * Rendered with blank cells rather than an invented value.
     */
    private function untrackedLine(string $label): array
    {
        return ['label' => $label, 'indent' => true, 'book' => null, 'bank' => null, 'comment' => null, 'tracked' => false];
    }

    private function bankLine(string $label, Collection $items, bool $negate): array
    {
        $amount = (float) $items->sum('amount');
        $amount = $negate ? -$amount : $amount;

        return [
            'label' => $label,
            'indent' => true,
            'book' => null,
            'bank' => $amount,
            'comment' => $this->comment($items),
            'tracked' => true,
        ];
    }

    private function bookLine(string $label, Collection $items, bool $indent): array
    {
        return [
            'label' => $label,
            'indent' => $indent,
            'book' => (float) $items->sum('adjustment_amount'),
            'bank' => null,
            'comment' => $this->comment($items),
            'tracked' => true,
        ];
    }

    private function comment(Collection $items): ?string
    {
        if ($items->isEmpty()) {
            return null;
        }

        return $items->map(function (ReconciliationDiscrepancy $item): string {
            $reference = filled($item->evidence_reference) ? $item->evidence_reference.' — ' : '';

            $details = [];
            $bankEntry = $item->bankLedgerEntry;
            $contribution = $bankEntry?->matchedContribution;
            $disbursement = $bankEntry?->matchedDisbursements?->first();
            $payment = $disbursement?->payment;
            $chequeNumber = $contribution?->check_number ?: ($payment?->payment_method === 'check' ? $payment->reference_number : null);
            $chequeNumber = $chequeNumber ?: ($item->type === 'outstanding_check' ? $item->evidence_reference : null);
            $date = $contribution?->check_date ?: ($payment?->payment_date ?: $bankEntry?->transaction_date);
            $payee = $disbursement?->recipient ?: ($contribution?->donor?->full_name ?? null);
            if (filled($chequeNumber)) $details[] = 'Cheque No. '.$chequeNumber;
            elseif (filled($item->evidence_reference)) $details[] = 'Reference '.$item->evidence_reference;
            if ($date) $details[] = 'Date '.$date->format('M d, Y');
            if (filled($payee)) $details[] = 'Payee/Donor '.$payee;
            $details[] = 'Amount PHP '.number_format((float) $item->amount, 2);
            $explanation = trim((string) $item->explanation);
            if ($explanation !== '' && ! in_array(strtolower($explanation), ['this is a test', 'test', 'testing'], true)) {
                $details[] = 'Explanation: '.$explanation;
            }

            return $reference.implode(' · ', $details);
        })->implode("\n");
    }

    private function scheduleRow(ReconciliationDiscrepancy $item): array
    {
        $bankEntry = $item->bankLedgerEntry;
        $contribution = $bankEntry?->matchedContribution;
        $disbursement = $bankEntry?->matchedDisbursements?->first();
        $systemRecord = $item->systemRecord;
        $date = $contribution?->check_date ?: ($disbursement?->payment?->payment_date ?: ($bankEntry?->transaction_date ?: ($systemRecord?->payment_date ?: ($systemRecord?->received_at ?: $systemRecord?->requested_date))));
        $reference = $contribution?->check_number ?: ($disbursement?->payment?->reference_number ?: ($bankEntry?->reference_number ?: $item->evidence_reference));
        $party = $disbursement?->recipient ?: ($contribution?->donor?->full_name ?: ($systemRecord?->recipient ?: null));
        $status = in_array($item->resolution_status, ['resolved', 'accounted'], true)
            ? 'Resolved'
            : ($item->admin_review_status === 'accepted' ? 'Accepted' : ($item->admin_review_status === 'correction_requested' ? 'Correction Required' : 'Pending'));

        return [
            'date' => $date,
            'reference' => $reference,
            'type' => $item->typeLabel(),
            'party' => $party,
            'explanation' => $item->explanation,
            'amount' => (float) $item->amount,
            'status' => $status,
            'blocking' => $item->needsFurtherAction(),
        ];
    }
}
