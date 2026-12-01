<?php

namespace App\Http\Requests\Disbursements;

use App\Models\CashDisbursement;
use Illuminate\Foundation\Http\FormRequest;

class UploadSignedVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('uploadSignedVoucher', $this->route('disbursement')) ?? false;
    }

    public function rules(): array
    {
        return [
            'signed_voucher' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'physical_certification_confirmed' => ['accepted'],
            'certification_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'certification_notes' => trim((string) $this->input('certification_notes')) ?: null,
        ]);
    }
}
