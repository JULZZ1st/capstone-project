<?php

namespace App\Http\Requests\Cashbook;

use Illuminate\Foundation\Http\FormRequest;

class ReviewCashbookRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->hasRole('admin') ?? false; }
    public function rules(): array
    {
        return [
            'remarks' => [
                $this->routeIs('cashbook.certification.return') ? 'required' : 'nullable',
                'string',
                'max:5000',
            ],
            'review_action' => ['nullable', 'in:verify,return'],
        ];
    }
}
