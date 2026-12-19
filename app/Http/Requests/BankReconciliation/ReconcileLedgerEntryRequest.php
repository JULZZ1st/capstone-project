<?php

namespace App\Http\Requests\BankReconciliation;

use App\Models\BankLedgerEntry;
use App\Models\CashbookBankDeposit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use App\Support\Workspaces\WorkspaceValidationRules;

class ReconcileLedgerEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reconcile', BankLedgerEntry::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'bank_ledger_entry_id' => ['required', 'integer', WorkspaceValidationRules::exists('bank_ledger_entries')->where('status', 'unmatched')],
            'contribution_id' => [
                'nullable',
                'integer',
                'required_without:cashbook_bank_deposit_id',
                WorkspaceValidationRules::exists('contributions')
                    ->where('type', 'cash')
                    ->where('status', 'verified')
                    ->whereNull('voided_at')
                    ->whereIn('payment_method', config('donations.electronic_payment_methods')),
            ],
            'cashbook_bank_deposit_id' => [
                'nullable',
                'integer',
                'required_without:contribution_id',
                WorkspaceValidationRules::exists('cashbook_bank_deposits'),
            ],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) return;
            $entry = BankLedgerEntry::query()->find($this->integer('bank_ledger_entry_id'));
            if ($this->filled('cashbook_bank_deposit_id')) {
                $deposit = CashbookBankDeposit::query()->with('bankLedgerEntry')->find($this->integer('cashbook_bank_deposit_id'));
                $cashbookLedger = $deposit?->bankLedgerEntry;
                if (! $entry || ! $deposit || ! $cashbookLedger) {
                    $validator->errors()->add('cashbook_bank_deposit_id', 'The selected Cashbook deposit has no authoritative bank ledger entry.');
                    return;
                }
                if (! in_array($entry->transaction_type, ['deposit', null], true)) {
                    $validator->errors()->add('bank_ledger_entry_id', 'Only deposit transactions can be matched to Cashbook deposits.');
                }
                if ($entry->status !== 'unmatched' || ($cashbookLedger->status !== 'unmatched' && (int) $cashbookLedger->id !== (int) $entry->id)) {
                    $validator->errors()->add('bank_ledger_entry_id', 'This Cashbook deposit or bank transaction has already been matched.');
                }
                if ($entry && bccomp((string) $entry->amount, (string) $deposit->amount, 2) !== 0) {
                    $validator->errors()->add('cashbook_bank_deposit_id', 'The bank deposit amount must exactly match the Cashbook deposit amount.');
                }
                if ($entry && $entry->transaction_date?->toDateString() !== $deposit->deposit_date?->toDateString()) {
                    $validator->errors()->add('cashbook_bank_deposit_id', 'The bank transaction date must exactly match the Cashbook deposit date.');
                }
                if ($entry && ($entry->bank_account ?? config('bank_reconciliation.bank_accounts.0')) !== ($deposit->bank_account ?? config('bank_reconciliation.bank_accounts.0'))) {
                    $validator->errors()->add('cashbook_bank_deposit_id', 'The bank transaction belongs to a different bank account.');
                }
                return;
            }
            $contribution = \App\Models\Contribution::query()->find($this->integer('contribution_id'));
            if (! $entry || ! in_array($entry->transaction_type, ['deposit', null], true)) {
                $validator->errors()->add('bank_ledger_entry_id', 'Only deposit transactions can be matched to contributions.');
            }
            if ($entry && $contribution && bccomp((string) $entry->amount, (string) $contribution->amount, 2) !== 0) {
                $validator->errors()->add('contribution_id', 'The bank deposit amount must exactly match the contribution amount.');
            }
            if ($entry && $contribution && $contribution->reconciliationDate()?->gt($entry->transaction_date->endOfDay())) {
                $validator->errors()->add('contribution_id', 'A bank deposit cannot be matched to a future-dated contribution.');
            }
        }];
    }
}
