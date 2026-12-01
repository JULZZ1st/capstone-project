<?php

namespace App\Http\Requests\SystemSecurity;

use App\Http\Requests\Concerns\ReadsScalarInput;
use App\Models\SecurityActivityEvent;
use App\Models\Role;
use App\Support\Workspaces\WorkspaceAuthorizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class UpdateStaffAccountRequest extends FormRequest
{
    use ReadsScalarInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $target = $this->route('user');

        return $user !== null
            && $target !== null
            && $user->can('updateSecuritySettings', SecurityActivityEvent::class)
            && (string) $this->input('role') === (string) $target->roleName()
            && app(WorkspaceAuthorizer::class)->canManageMember($user, $target);
    }

    public function rules(): array
    {
        $userId = $this->route('user')?->id;
        $emailRule = config('auth_defaults.email.validate_dns') ? 'email:rfc,dns' : 'email:rfc';

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', $emailRule, 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'role' => ['required', 'string', Rule::in([Role::ADMIN, Role::STAFF])],
            'status' => ['nullable', 'string', Rule::in([config('auth_defaults.user_status'), 'deactivated'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'first_name' => trim((string) $this->scalarInput('first_name')),
            'last_name' => trim((string) $this->scalarInput('last_name')),
            'email' => Str::lower(trim((string) $this->scalarInput('email'))),
        ]);
    }
}
