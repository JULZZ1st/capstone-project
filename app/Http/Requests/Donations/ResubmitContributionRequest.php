<?php

namespace App\Http\Requests\Donations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ResubmitContributionRequest extends FormRequest
{
    protected $errorBag = 'correctionDocuments';

    public function authorize(): bool
    {
        return $this->user()?->can('resubmit', $this->route('contribution')) ?? false;
    }

    public function rules(): array
    {
        return [
            'official_receipt_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'correction_documents' => ['required', 'array', 'max:5', 'array:official_receipt,certificate_of_acceptance,deed_of_donation,bank_transfer_proof,supporting_evidence'],
            'correction_documents.official_receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'correction_documents.certificate_of_acceptance' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'correction_documents.deed_of_donation' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'correction_documents.bank_transfer_proof' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'correction_documents.supporting_evidence' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $files = collect($this->file('correction_documents', []))->filter();

            if ($files->isEmpty()) {
                $validator->errors()->add('correction_documents', 'Upload at least one corrected or missing document before resubmitting.');
            }
        });
    }

    protected function getRedirectUrl(): string
    {
        return route('donations.show', $this->route('contribution'));
    }
}
