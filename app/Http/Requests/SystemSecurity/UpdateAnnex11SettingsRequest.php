<?php

namespace App\Http\Requests\SystemSecurity;

use App\Models\SecurityActivityEvent;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAnnex11SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('updateSecuritySettings', SecurityActivityEvent::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'telephone_number' => ['nullable', 'string', 'max:100'],
            'bank_branch' => ['nullable', 'string', 'max:150'],
            'current_account_number' => ['nullable', 'string', 'max:100'],
            'city_municipal_accountant' => ['nullable', 'string', 'max:150'],
        ];
    }
}
