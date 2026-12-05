<?php

namespace App\Http\Requests\Cashbook;

use App\Models\CashbookCertification;
use App\Models\Contribution;
use App\Services\Cashbook\CashbookService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Support\Workspaces\WorkspaceContext;

class StoreCashbookBankDepositRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->hasRole('staff') ?? false; }

    public function rules(): array
    {
        return [
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'deposit_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'reference_number' => ['required', 'string', 'max:100', Rule::unique('cashbook_bank_deposits', 'reference_number')->where(fn ($query) => $query->where('workspace_id', app(WorkspaceContext::class)->id()))],
            'bank_account' => ['required', 'string', Rule::in(config('bank_reconciliation.bank_accounts', []))],
            'source_contribution_id' => [
                'required', 'integer',
                Rule::exists('contributions', 'id')->where(fn ($query) => $query->where('workspace_id', app(WorkspaceContext::class)->id())->where('type', 'cash')->where('status', 'verified')->where('payment_method', 'cash')->whereNull('voided_at')),
            ],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'supporting_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $date = $this->input('deposit_date');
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
            $dateValue = $this->input('deposit_date');
            if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12 || ! is_string($dateValue) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateValue)) return;

            try {
                $periodStart = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth();
                $periodEnd = $periodStart->copy()->endOfMonth();
                $depositDate = Carbon::createFromFormat('Y-m-d', $dateValue, $timezone)->startOfDay();
            } catch (\Throwable) {
                return;
            }

            if ($depositDate->lt($periodStart) || $depositDate->gt($periodEnd)) $validator->errors()->add('deposit_date', 'The deposit date must be within the selected Cashbook reporting month.');
            if ($depositDate->gt(Carbon::today($timezone))) $validator->errors()->add('deposit_date', 'The deposit date cannot be in the future.');
            if (CashbookCertification::query()->where('year', $year)->where('month', $month)->first()?->isLocked()) $validator->errors()->add('deposit_date', 'This reporting period is verified and locked. Use the controlled correction workflow before posting a new deposit.');

            $source = Contribution::query()->whereKey($this->input('source_contribution_id'))->where('type', 'cash')->where('status', 'verified')->where('payment_method', 'cash')->whereNull('voided_at')->whereDate('received_at', '<=', $dateValue)->first();
            if (! $source && $this->filled('source_contribution_id')) $validator->errors()->add('source_contribution_id', 'Select a verified cash donation received on or before the deposit date.');
            if ($source && (float) $this->input('amount') > app(CashbookService::class)->remainingCashDonationAmount($source->id, $depositDate)) $validator->errors()->add('amount', 'The deposit exceeds the selected donation’s remaining undeposited amount.');
            if ((float) $this->input('amount') > app(CashbookService::class)->availableLocalCash($depositDate)) $validator->errors()->add('amount', 'The deposit cannot exceed available undeposited Local Treasury cash.');
        });
    }
}
