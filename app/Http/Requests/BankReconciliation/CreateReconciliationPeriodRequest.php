<?php

namespace App\Http\Requests\BankReconciliation;

use App\Models\BankReconciliation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class CreateReconciliationPeriodRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $month = $this->input('period_month');
        $year = $this->input('period_year');

        if (filter_var($month, FILTER_VALIDATE_INT) !== false && filter_var($year, FILTER_VALIDATE_INT) !== false
            && $month >= 1 && $month <= 12 && $year >= 2000 && $year <= 2100) {
            $start = sprintf('%04d-%02d-01', (int) $year, (int) $month);
            $this->merge([
                'period_start' => $start,
                'period_end' => date('Y-m-t', strtotime($start)),
            ]);
        }

        if ($this->input('statement_source') === 'digital' && $this->hasFile('statement') && blank($this->input('bank_ending_balance'))) {
            $endingBalance = $this->extractCsvEndingBalance();
            if ($endingBalance !== null) $this->merge(['bank_ending_balance' => $endingBalance]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->can('prepare', BankReconciliation::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'bank_account' => ['nullable', 'string', 'max:255'],
            'period_month' => ['nullable', 'integer', 'between:1,12'],
            'period_year' => ['nullable', 'integer', 'between:2000,2100'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'opening_balance' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'opening_balance_explanation' => ['nullable', 'string', 'max:5000'],
            'bank_ending_balance' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'statement_source' => ['required', Rule::in(['digital', 'scanned'])],
            'statement' => [
                'required', 'file',
                Rule::when($this->input('statement_source') === 'scanned', ['mimes:pdf']),
                Rule::when($this->input('statement_source') !== 'scanned', ['mimes:csv,xlsx,txt']),
                'max:10240',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'statement.mimes' => 'Unsupported statement format. Convert legacy .xls files to .xlsx or .csv before uploading.',
        ];
    }

    private function extractCsvEndingBalance(): ?string
    {
        $file = $this->file('statement');
        if ($file === null || strtolower($file->getClientOriginalExtension()) !== 'csv') return null;
        $handle = fopen($file->getRealPath(), 'rb');
        if ($handle === false) return null;
        try {
            $headers = fgetcsv($handle);
            if ($headers === false) return null;
            $headers = array_map(fn ($header) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $header))), $headers);
            $key = collect(['ending_balance', 'bank_ending_balance', 'closing_balance', 'ending bank balance'])->first(fn ($candidate) => in_array($candidate, $headers, true));
            if ($key === null) return null;
            $index = array_search($key, $headers, true);
            $values = [];
            while (($row = fgetcsv($handle)) !== false) {
                $value = trim((string) ($row[$index] ?? ''));
                if ($value !== '') $values[] = str_replace(',', '', $value);
            }
            if ($values === [] || count(array_unique($values)) !== 1 || ! is_numeric($values[0])) return null;
            return number_format((float) $values[0], 2, '.', '');
        } finally {
            fclose($handle);
        }
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->hasAny(['bank_account', 'period_start', 'period_end', 'opening_balance'])) {
                return;
            }

            $start = Carbon::parse($this->input('period_start'));
            $end = Carbon::parse($this->input('period_end'));
            if (! $start->isStartOfMonth() || ! $end->isLastOfMonth() || ! $start->isSameMonth($end)) {
                $validator->errors()->add('period_start', 'A reconciliation period must cover the complete calendar month, from the 1st through the last day.');
                return;
            }

            $bankAccount = $this->input('bank_account') ?: config('bank_reconciliation.bank_accounts.0');
            $hasConfirmedPrevious = BankReconciliation::query()
                ->whereIn('status', ['locked', 'approved_locked'])
                ->whereNotNull('bank_ending_balance')
                ->where(function ($query) use ($bankAccount) {
                    $query->where('bank_account', $bankAccount);
                    if ($bankAccount === config('bank_reconciliation.bank_accounts.0')) {
                        $query->orWhereNull('bank_account');
                    }
                })
                ->whereDate('period_end', '<', $this->input('period_start'))
                ->exists();

            $hasPreviousDraft = BankReconciliation::query()
                ->where('status', 'draft')
                ->where(function ($query) use ($bankAccount) {
                    $query->where('bank_account', $bankAccount);
                    if ($bankAccount === config('bank_reconciliation.bank_accounts.0')) {
                        $query->orWhereNull('bank_account');
                    }
                })
                ->whereDate('period_end', '<', $this->input('period_start'))
                ->exists();

            if ($hasPreviousDraft) {
                $validator->errors()->add('period_start', 'Complete and submit the previous Draft period before starting a new period for this account.');
                return;
            }

            if (! $hasConfirmedPrevious && ! filled($this->input('opening_balance_explanation'))) {
                $validator->errors()->add('opening_balance_explanation', 'Explain the source of the starting balance when no confirmed previous period exists.');
            }
        });
    }
}
