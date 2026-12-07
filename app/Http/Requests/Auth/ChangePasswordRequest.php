<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\Hash;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->max(15)],
        ];
    }

    protected function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $user = $this->user();
            $currentPassword = (string) $this->input('current_password');

            if ($user !== null && $currentPassword !== '' && ! Hash::check($currentPassword, $user->getAuthPassword())) {
                $validator->errors()->add('current_password', 'The current password is incorrect.');
            }
        });
    }
}
