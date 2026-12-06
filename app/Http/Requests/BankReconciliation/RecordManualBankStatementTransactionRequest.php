<?php

namespace App\Http\Requests\BankReconciliation;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordManualBankStatementTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', BankLedgerEntry::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'statement_id' => ['required', 'string', 'max:255', Rule::unique('bank_ledger_entries', 'statement_id')],
            'transaction_date' => ['required', 'date'],
            'transaction_type' => ['required', Rule::in(['deposit', 'withdrawal'])],
            'description' => ['required', 'string', 'max:500'],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }
}
