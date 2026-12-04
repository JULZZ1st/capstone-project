<?php

namespace App\Http\Requests\Cashbook;

use Illuminate\Foundation\Http\FormRequest;

class ReviewCashbookRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->hasRole('admin') ?? false; }
    public function rules(): array { return ['remarks' => ['nullable', 'string', 'max:5000']]; }
}
