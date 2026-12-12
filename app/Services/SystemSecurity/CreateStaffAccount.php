<?php

namespace App\Services\SystemSecurity;

use App\Models\Role;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use App\Support\Workspaces\WorkspaceContext;
use App\Support\Workspaces\WorkspaceAuthorizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateStaffAccount
{
    /**
     * @return array{user: User, temporaryPassword: string}
     */
    public function handle(array $data, User $actor): array
    {
        $staffRole = Role::STAFF;
        abort_unless(app(WorkspaceAuthorizer::class)->canManageStaffRole($actor, $staffRole), 403);
        // Keep generated credentials within the same 8–15 character policy
        // used by the mandatory password-change form.
        $temporaryPassword = Str::random(15);

        $user = DB::transaction(function () use ($data, $actor, $temporaryPassword): User {
            $role = Role::query()->firstOrCreate(
                ['name' => Role::STAFF],
                config('auth_defaults.roles.'.Role::STAFF)
            );

            $user = User::query()->create([
                'role_id' => $role->id,
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'name' => $data['first_name'].' '.$data['last_name'],
                'email' => $data['email'],
                'password' => Hash::make($temporaryPassword),
                'must_change_password' => true,
                'status' => config('auth_defaults.user_status'),
            ]);

            $workspace = app(WorkspaceContext::class)->get();
            if ($workspace !== null) {
                $workspace->memberships()->create([
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                    'status' => 'active',
                    'created_by' => $actor->id,
                ]);
            }

            SecurityActivityEvent::query()->create([
                'user_id' => $user->id,
                'actor_id' => $actor->id,
                'action' => 'staff_account_created',
                'summary' => sprintf('%s created staff account %s', $actor->name, $user->email),
                'metadata' => ['role' => $role->name],
                'ip_address' => request()->ip(),
                'occurred_at' => now(),
            ]);

            return $user;
        });

        return ['user' => $user, 'temporaryPassword' => $temporaryPassword];
    }
}
