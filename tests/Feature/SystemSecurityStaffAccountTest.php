<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SystemSecurityStaffAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_staff_account(): void
    {
        $admin = $this->userWithRole('admin');

        $response = $this->actingAs($admin)
            ->from(route('system-security.index'))
            ->post(route('system-security.users.store'), [
            'first_name' => 'New',
            'last_name' => 'Staff',
            'email' => 'new.staff@example.test',
            'role' => 'staff',
        ]);

        $response->assertRedirect(route('system-security.index'));
        $this->assertDatabaseHas('users', ['email' => 'new.staff@example.test']);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'staff_account_created']);
    }

    public function test_admin_created_account_persists_staff_role(): void
    {
        $admin = $this->userWithRole('admin');

        $response = $this->actingAs($admin)
            ->from(route('system-security.index'))
            ->post(route('system-security.users.store'), [
            'first_name' => 'New',
            'last_name' => 'Member',
            'email' => 'new.staff.member@example.test',
            'role' => 'staff',
        ]);

        $response->assertRedirect(route('system-security.index'));
        $this->assertDatabaseHas('users', [
            'email' => 'new.staff.member@example.test',
            'role_id' => Role::query()->where('name', 'staff')->value('id'),
        ]);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'staff_account_created']);
    }

    public function test_staff_account_creation_always_uses_staff_role(): void
    {
        $admin = $this->userWithRole('admin');

        $response = $this->actingAs($admin)
            ->from(route('system-security.index'))
            ->post(route('system-security.users.store'), [
            'first_name' => 'Second',
            'last_name' => 'Administrator',
            'email' => 'second.admin@example.test',
            'role' => 'admin',
        ]);

        $response->assertRedirect(route('system-security.index'))
            ->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('users', [
            'email' => 'second.admin@example.test',
            'role_id' => Role::query()->where('name', 'staff')->value('id'),
        ]);
    }

    public function test_invalid_staff_account_creation_shows_errors_and_preserves_form_values(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->from(route('system-security.index'))
            ->post(route('system-security.users.store'), [
                '_token' => csrf_token(),
                '_method' => 'POST',
                '_modal' => 'create',
                'first_name' => 'New',
                'last_name' => 'Admin',
                'email' => 'invalid-email',
                'role' => 'admin',
            ])
            ->assertRedirect(route('system-security.index'))
            ->assertSessionHasErrors('email')
            ->assertSessionHas('_old_input.first_name', 'New');

        $this->actingAs($admin)
            ->get(route('system-security.index'))
            ->assertOk()
            ->assertSee('id="create-staff-account-dialog"', false)
            ->assertSee('open', false)
            ->assertSee('The email field must be a valid email address.', false)
            ->assertSee('value="New"', false);
    }

    public function test_created_staff_account_completes_the_temporary_password_flow(): void
    {
        $admin = $this->userWithRole('admin');
        $newPassword = 'Changed123!';

        $email = 'new.staff@example.test';

        $response = $this->actingAs($admin)->post(route('system-security.users.store'), [
            'first_name' => 'New',
            'last_name' => 'Staff',
            'email' => $email,
            'role' => 'staff',
        ]);

        $response->assertRedirect(route('system-security.index'));
        $this->assertDatabaseHas('users', [
            'email' => $email,
            'role_id' => Role::query()->where('name', 'staff')->value('id'),
            'must_change_password' => true,
            'status' => config('auth_defaults.user_status'),
        ]);

        $created = User::query()->where('email', $email)->firstOrFail();
        $temporaryPassword = $response->getSession()->get('created_staff_temporary_password');
        $this->assertIsString($temporaryPassword);
        $this->assertNotSame($temporaryPassword, $created->password);
        $this->assertTrue(password_verify($temporaryPassword, $created->password));
        $response->assertSessionHas('created_staff_id', $created->id);
        $this->actingAs($admin)
            ->get(route('system-security.index'))
            ->assertOk()
            ->assertSee($temporaryPassword, false)
            ->assertSee('Copy Password', false);

        $this->post(route('logout'));
        $this->post(route('login.store'), [
            'email' => $email,
            'password' => $temporaryPassword,
        ])->assertRedirect(route('dashboard', absolute: false));
        $this->get(route('dashboard'))->assertRedirect(route('password.change'));
        $this->post(route('password.change.store'), [
            'current_password' => $temporaryPassword,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseHas('users', ['email' => $email, 'must_change_password' => false]);
        $this->assertDatabaseHas('users', ['email' => $email, 'temporary_password_encrypted' => null]);
        $this->post(route('logout'));
        $this->post(route('login.store'), [
            'email' => $email,
            'password' => $newPassword,
        ])->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_legacy_temporary_password_data_does_not_crash_staff_management(): void
    {
        $admin = $this->userWithRole('admin');
        $staff = $this->userWithRole('staff');
        $staff->forceFill(['temporary_password_encrypted' => 'not-a-valid-laravel-ciphertext'])->save();

        $this->actingAs($admin)
            ->get(route('system-security.index'))
            ->assertOk()
            ->assertSee('Staff Account Management', false)
            ->assertDontSee('not-a-valid-laravel-ciphertext', false);
    }

    public function test_admin_cannot_recover_a_temporary_password_after_account_creation(): void
    {
        $admin = $this->userWithRole('admin');
        $staff = $this->userWithRole('staff', ['must_change_password' => true, 'password' => Hash::make('Temporary123!')]);

        $this->actingAs($admin)
            ->get(route('system-security.index'))
            ->assertOk()
            ->assertSee('Temporary Password')
            ->assertDontSee('Temporary123!', false)
            ->assertDontSee('temporary_password_encrypted', false);

        $this->actingAs($admin)
            ->get(route('system-security.users.temporary-password', $staff))
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('password', null);
    }

    public function test_temporary_password_reveal_is_admin_only_and_reports_unavailable_values(): void
    {
        $admin = $this->userWithRole('admin');
        $staff = $this->userWithRole('staff', ['temporary_password_encrypted' => 'invalid-ciphertext', 'must_change_password' => true]);

        $this->actingAs($this->userWithRole('staff'))
            ->get(route('system-security.users.temporary-password', $staff))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('system-security.users.temporary-password', $staff))
            ->assertOk()
            ->assertExactJson(['available' => false, 'password' => null]);
    }

    public function test_staff_cannot_access_user_management(): void
    {
        $staff = $this->userWithRole('staff');

        $this->actingAs($staff)
            ->get(route('system-security.index'))
            ->assertForbidden();
    }

    public function test_non_admin_cannot_create_staff_account(): void
    {
        $staff = $this->userWithRole('staff');

        $this->actingAs($staff)
            ->post(route('system-security.users.store'), [
                'first_name' => 'New',
                'last_name' => 'Staff',
                'email' => 'new.staff2@example.test',
                'role' => 'staff',
                'password' => 'LongPassword123!',
                'password_confirmation' => 'LongPassword123!',
            ])
            ->assertForbidden();
    }

    public function test_staff_cannot_create_or_assign_an_admin_account(): void
    {
        $staff = $this->userWithRole('staff');

        $this->actingAs($staff)
            ->post(route('system-security.users.store'), [
                'first_name' => 'Unauthorized',
                'last_name' => 'Administrator',
                'email' => 'unauthorized.admin@example.test',
                'role' => 'admin',
                'password' => 'LongPassword123!',
                'password_confirmation' => 'LongPassword123!',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'unauthorized.admin@example.test']);
    }

    public function test_admin_can_edit_staff_account(): void
    {
        $admin = $this->userWithRole('admin');
        $user = User::factory()->create(['role_id' => Role::query()->firstOrCreate(['name'=>'staff'], config('auth_defaults.roles.staff'))->id]);

        $response = $this->actingAs($admin)->patch(route('system-security.users.update', $user), [
            'first_name' => 'Edited',
            'last_name' => 'Name',
            'email' => 'edited@example.test',
            'role' => 'staff',
        ]);

        $response->assertRedirect(route('system-security.index'));
        $this->assertDatabaseHas('users', ['email' => 'edited@example.test']);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'staff_account_updated']);
    }

    public function test_workspace_admin_cannot_modify_another_admin_account(): void
    {
        $admin = $this->userWithRole('admin');
        $otherAdmin = User::factory()->create([
            'role_id' => Role::query()->where('name', 'admin')->value('id'),
        ]);

        $this->actingAs($admin)
            ->patch(route('system-security.users.update', $otherAdmin), [
                'first_name' => 'Edited',
                'last_name' => 'Admin',
                'email' => 'edited-admin@example.test',
                'role' => 'staff',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $otherAdmin->id,
            'email' => $otherAdmin->email,
            'role_id' => Role::query()->where('name', 'admin')->value('id'),
        ]);
        $this->assertDatabaseMissing('security_activity_events', [
            'user_id' => $otherAdmin->id,
            'action' => 'staff_account_updated',
        ]);
    }

    public function test_non_admin_cannot_edit_staff_account(): void
    {
        $staff = $this->userWithRole('staff');
        $user = User::factory()->create(['role_id' => Role::query()->firstOrCreate(['name'=>'staff'], config('auth_defaults.roles.staff'))->id]);

        $this->actingAs($staff)
            ->patch(route('system-security.users.update', $user), [
                'first_name' => 'Edited',
                'last_name' => 'Name',
                'email' => 'edited2@example.test',
                'role' => 'staff',
            ])
            ->assertForbidden();
    }

    public function test_workspace_admin_can_deactivate_staff_but_not_an_admin_account(): void
    {
        $admin = $this->userWithRole('admin');
        $other = $this->userWithRole('staff');

        // Deactivate non-last admin should work
        $response = $this->actingAs($admin)->patch(route('system-security.users.deactivate', $other));

        $response->assertRedirect(route('system-security.index'));
        $this->assertDatabaseHas('security_activity_events', ['action' => 'staff_account_deactivated']);

        // Admin accounts are outside the workspace Admin staff-management scope.
        $this->actingAs($admin)
            ->patch(route('system-security.users.deactivate', $admin))
            ->assertForbidden();
    }

    public function test_deactivated_account_remains_visible_and_can_be_reactivated(): void
    {
        $admin = $this->userWithRole('admin');
        $user = User::factory()->create([
            'role_id' => Role::query()->firstOrCreate(['name' => 'staff'], config('auth_defaults.roles.staff'))->id,
            'status' => 'deactivated',
        ]);

        $indexResponse = $this->actingAs($admin)->get(route('system-security.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee($user->email);
        $indexResponse->assertSee('Deactivated');
        $indexResponse->assertSee('Reactivate');

        $response = $this->actingAs($admin)->patch(route('system-security.users.update', $user), [
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'role' => 'staff',
            'status' => config('auth_defaults.user_status'),
        ]);

        $response->assertRedirect(route('system-security.index'));
        $this->assertDatabaseHas('users', ['id' => $user->id, 'status' => config('auth_defaults.user_status')]);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'staff_account_updated', 'user_id' => $user->id]);
    }

    public function test_non_admin_cannot_deactivate_staff_account(): void
    {
        $staff = $this->userWithRole('staff');
        $user = User::factory()->create(['role_id' => Role::query()->firstOrCreate(['name'=>'staff'], config('auth_defaults.roles.staff'))->id]);

        $this->actingAs($staff)
            ->patch(route('system-security.users.deactivate', $user))
            ->assertForbidden();
    }

    public function test_duplicate_staff_email_is_rejected(): void
    {
        $admin = $this->userWithRole('admin');
        $existing = $this->userWithRole('staff');

        $this->actingAs($admin)->post(route('system-security.users.store'), [
            'first_name' => 'Duplicate',
            'last_name' => 'Email',
            'email' => $existing->email,
            'role' => 'staff',
            'password' => 'LongPassword123!',
            'password_confirmation' => 'LongPassword123!',
        ])->assertSessionHasErrors('email');

        $this->assertSame(1, User::query()->where('email', $existing->email)->count());
    }

    public function test_role_and_status_filters_apply_to_staff_account_table(): void
    {
        $admin = $this->userWithRole('admin');
        $staff = $this->userWithRole('staff');
        $inactive = User::factory()->create([
            'role_id' => Role::query()->where('name', 'staff')->value('id'),
            'email' => 'inactive.staff@example.test',
            'status' => 'deactivated',
        ]);

        $this->actingAs($admin)
            ->get(route('system-security.index', ['staff_role' => 'staff', 'staff_status' => 'deactivated']))
            ->assertOk()
            ->assertSee($inactive->email)
            ->assertDontSee($staff->email)
            ->assertDontSee('<td><span class="text-slate-700">'.$admin->email.'</span></td>', false);
    }

    public function test_admin_can_toggle_staff_status_with_audit_history(): void
    {
        $admin = $this->userWithRole('admin');
        $staff = $this->userWithRole('staff');

        $this->actingAs($admin)
            ->patch(route('system-security.users.toggle-status', $staff))
            ->assertRedirect(route('system-security.index'))
            ->assertSessionHas('success', 'Staff account deactivated.');

        $this->assertDatabaseHas('users', ['id' => $staff->id, 'status' => 'deactivated']);
        $this->assertDatabaseHas('security_activity_events', [
            'user_id' => $staff->id,
            'actor_id' => $admin->id,
            'action' => 'staff_account_deactivated',
        ]);

        $this->actingAs($admin)
            ->patch(route('system-security.users.toggle-status', $staff))
            ->assertRedirect(route('system-security.index'))
            ->assertSessionHas('success', 'Staff account reactivated.');

        $this->assertDatabaseHas('users', ['id' => $staff->id, 'status' => config('auth_defaults.user_status')]);
        $this->assertDatabaseHas('security_activity_events', [
            'user_id' => $staff->id,
            'actor_id' => $admin->id,
            'action' => 'staff_account_reactivated',
        ]);
    }

    public function test_staff_account_actions_and_deactivation_confirmation_are_rendered(): void
    {
        $admin = $this->userWithRole('admin');
        $staff = $this->userWithRole('staff');

        $this->actingAs($admin)
            ->get(route('system-security.index'))
            ->assertOk()
            ->assertSee('View Details')
            ->assertSee('Edit Account')
            ->assertSee('Deactivate Account')
            ->assertSee('Cancel')
            ->assertSee('Confirm Deactivation')
            ->assertSee('Are you sure you want to deactivate this account? This user will no longer be able to log in.');

        $staff->forceFill(['status' => 'deactivated'])->save();

        $this->actingAs($admin)
            ->get(route('system-security.index'))
            ->assertOk()
            ->assertSee('Reactivate Account')
            ->assertSee('Confirm Reactivation');
    }

    public function test_admin_cannot_change_their_own_account_status(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->patch(route('system-security.users.toggle-status', $admin))
            ->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'status' => config('auth_defaults.user_status'),
        ]);
    }

    public function test_staff_cannot_toggle_another_staff_account_status(): void
    {
        $staff = $this->userWithRole('staff');
        $target = $this->userWithRole('staff');

        $this->actingAs($staff)
            ->patch(route('system-security.users.toggle-status', $target))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $target->id, 'status' => config('auth_defaults.user_status')]);
    }

    private function userWithRole(string $role, array $attributes = []): User
    {
        $roleModel = Role::query()->firstOrCreate(
            ['name' => $role],
            ['display_name' => ucfirst($role), 'description' => ucfirst($role).' role']
        );

        return User::factory()->create(array_merge(['role_id' => $roleModel->id], $attributes));
    }
}
