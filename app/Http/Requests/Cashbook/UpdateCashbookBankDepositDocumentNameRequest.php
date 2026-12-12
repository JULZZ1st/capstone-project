<?php

namespace App\Http\Requests\Cashbook;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCashbookBankDepositDocumentNameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['admin', 'staff']) ?? false;
    }

    public function rules(): array
    {
        return [
            'original_name' => [
                'required', 'string', 'max:255',
                'not_regex:/[\\\\\/]/',
                'not_regex:/[\\x00-\\x1F\\x7F]/',
            ],
        ];
    }
}
