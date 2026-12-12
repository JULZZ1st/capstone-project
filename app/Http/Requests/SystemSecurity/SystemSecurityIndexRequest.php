<?php

namespace App\Http\Requests\SystemSecurity;

use App\Http\Requests\Concerns\ReadsScalarInput;
use App\Models\SecurityActivityEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SystemSecurityIndexRequest extends FormRequest
{
    use ReadsScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', SecurityActivityEvent::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'action' => ['nullable', Rule::exists('security_activity_events', 'action')],
            'search' => ['nullable', 'string', 'max:255'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'staff_search' => ['nullable', 'string', 'max:255'],
            'staff_role' => ['nullable', Rule::in(['admin', 'staff'])],
            'staff_status' => ['nullable', Rule::in([config('auth_defaults.user_status'), 'deactivated'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'action' => $this->nullableTrim('action'),
            'search' => $this->nullableTrim('search'),
            'date_from' => $this->nullableTrim('date_from'),
            'date_to' => $this->nullableTrim('date_to'),
            'staff_search' => $this->nullableTrim('staff_search'),
            'staff_role' => $this->nullableTrim('staff_role'),
            'staff_status' => $this->nullableTrim('staff_status'),
        ]);
    }

    private function nullableTrim(string $key): ?string
    {
        $value = trim((string) $this->scalarInput($key));

        return $value === '' ? null : $value;
    }
}
