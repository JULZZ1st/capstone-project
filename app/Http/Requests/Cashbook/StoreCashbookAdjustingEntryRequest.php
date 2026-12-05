<?php

namespace App\Http\Requests\Cashbook;

use App\Models\CashbookAdjustingEntry;
use App\Models\CashbookCertification;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Support\Workspaces\WorkspaceContext;

class StoreCashbookAdjustingEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('staff') ?? false;
    }

    public function rules(): array
    {
        return [
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'bank_account' => ['nullable', 'string', Rule::in(config('bank_reconciliation.bank_accounts', []))],
            'adjustment_type' => ['nullable', Rule::in(['bank_interest', 'bank_charge', 'bank_tax', 'manual'])],
            'reference_number' => ['required', 'string', 'max:100', Rule::unique('cashbook_adjusting_entries', 'reference_number')->where(fn ($query) => $query->where('workspace_id', app(WorkspaceContext::class)->id()))],
            'description' => ['required', 'string', 'max:255'],
            'explanation' => ['required', 'string', 'max:5000'],
            'direction' => ['required', Rule::in(['inflow', 'outflow'])],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'supporting_evidence' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $date = $this->input('transaction_date');
        if (! $this->filled('year') && ! $this->filled('month') && is_string($date) && preg_match('/^(\d{4})-(\d{2})-\d{2}$/', $date, $matches)) {
            $this->merge(['year' => (int) $matches[1], 'month' => (int) $matches[2]]);
        }
    }

    public function withValidator(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $validator->after(function ($validator): void {
            $timezone = config('cashbook.timezone', 'Asia/Manila');
            $year = (int) $this->input('year');
            $month = (int) $this->input('month');
            $dateValue = $this->input('transaction_date');

            if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12 || ! is_string($dateValue) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateValue)) {
                return;
            }

            try {
                $periodStart = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth();
                $periodEnd = $periodStart->copy()->endOfMonth();
                $transactionDate = Carbon::createFromFormat('Y-m-d', $dateValue, $timezone)->startOfDay();
            } catch (\Throwable) {
                return;
            }

            if ($transactionDate->lt($periodStart) || $transactionDate->gt($periodEnd)) {
                $validator->errors()->add('transaction_date', 'The transaction date must be within the selected Cashbook reporting month.');
            }

            if ($transactionDate->gt(Carbon::today($timezone))) {
                $validator->errors()->add('transaction_date', 'The transaction date cannot be in the future.');
            }

            $certification = CashbookCertification::query()->where('year', $year)->where('month', $month)->first();
            if ($certification?->isLocked()) {
                $validator->errors()->add('transaction_date', 'This reporting period is verified and locked. Use the controlled correction workflow before posting a new adjustment.');
            }
        });
    }
}
