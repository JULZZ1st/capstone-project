<?php

namespace App\Http\Requests\BankReconciliation;

use App\Models\BankLedgerEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateChequeStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', BankLedgerEntry::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['Received', 'Issued', 'Deposited', 'Pending Clearance', 'Cleared', 'Bounced', 'Cancelled'])],
            'status_date' => ['required', 'date'],
            'status_reference' => ['required', 'string', 'max:255'],
            'explanation' => ['required', 'string', 'max:2000'],
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }
}
