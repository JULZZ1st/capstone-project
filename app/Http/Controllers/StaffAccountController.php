<?php

namespace App\Http\Controllers;

use App\Http\Requests\SystemSecurity\CreateStaffAccountRequest;
use App\Http\Requests\SystemSecurity\DeactivateStaffAccountRequest;
use App\Http\Requests\SystemSecurity\UpdateStaffAccountRequest;
use App\Models\User;
use App\Services\SystemSecurity\CreateStaffAccount;
use App\Services\SystemSecurity\DeactivateStaffAccount;
use App\Services\SystemSecurity\UpdateStaffAccount;
use App\Services\SystemSecurity\ToggleStaffAccountStatus;
use App\Support\Workspaces\WorkspaceAuthorizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StaffAccountController extends Controller
{
    public function store(CreateStaffAccountRequest $request, CreateStaffAccount $creator): RedirectResponse
    {
        $result = $creator->handle($request->validated(), $request->user());
        $user = $result['user'];

        return redirect()
            ->route('system-security.index')
            ->with('success', sprintf('Staff account %s created.', $user->email))
            ->with('created_staff_id', $user->id);
    }

    public function update(UpdateStaffAccountRequest $request, User $user, UpdateStaffAccount $updater): RedirectResponse
    {
        $updater->handle($user, $request->validated(), $request->user());

        return redirect()
            ->route('system-security.index')
            ->with('success', 'Staff account updated.');
    }

    public function deactivate(DeactivateStaffAccountRequest $request, User $user, DeactivateStaffAccount $deactivator): RedirectResponse
    {
        $deactivator->handle($user, $request->user());

        return redirect()
            ->route('system-security.index')
            ->with('success', 'Staff account deactivated.');
    }

    public function toggleStatus(DeactivateStaffAccountRequest $request, User $user, ToggleStaffAccountStatus $toggler): RedirectResponse
    {
        $updated = $toggler->handle($user, $request->user());

        return redirect()
            ->route('system-security.index')
            ->with('success', sprintf('Staff account %s.', $updated->status === config('auth_defaults.user_status') ? 'reactivated' : 'deactivated'));
    }

    public function temporaryPassword(Request $request, User $user): JsonResponse
    {
        abort_unless(app(WorkspaceAuthorizer::class)->canManageMember($request->user(), $user), 403);

        $password = $user->must_change_password && $user->hasTemporaryPassword()
            ? $user->temporary_password
            : null;

        return response()->json([
            'available' => $password !== null,
            'password' => $password,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }
}
