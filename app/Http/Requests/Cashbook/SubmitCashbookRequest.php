<?php

namespace App\Http\Requests\Cashbook;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class SubmitCashbookRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->hasRole('staff') ?? false; }
    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'between:2000,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'certification_date' => ['nullable', 'date'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->hasAny(['year', 'month'])) {
                return;
            }

            $timezone = config('cashbook.timezone', 'Asia/Manila');
            $today = Carbon::today($timezone);
            $periodEnd = Carbon::create((int) $this->input('year'), (int) $this->input('month'), 1, 0, 0, 0, $timezone)->endOfMonth();

            if ($periodEnd->greaterThan($today)) {
                $validator->errors()->add('year', 'This Cashbook remains in Draft until the reporting period ends on '.$periodEnd->format('F j, Y').'.');
                return;
            }

            $certificationDate = $this->filled('certification_date')
                ? Carbon::parse($this->input('certification_date'), $timezone)->startOfDay()
                : $today;
            $periodEndDate = $periodEnd->copy()->startOfDay();

            if ($certificationDate->greaterThan($today)) {
                $validator->errors()->add('certification_date', 'The certification date cannot be in the future.');
            } elseif ($certificationDate->lessThan($periodEndDate)) {
                $validator->errors()->add('certification_date', 'The certification date must be on or after the reporting period end date of '.$periodEnd->format('F j, Y').'.');
            }
        });
    }
}
