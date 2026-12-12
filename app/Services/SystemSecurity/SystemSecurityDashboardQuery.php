<?php

namespace App\Services\SystemSecurity;

use App\Models\SecurityActivityEvent;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

class SystemSecurityDashboardQuery
{
    public function get(array $filters): array
    {
        return [
            'personnel' => $this->personnel(
                $filters['staff_search'] ?? null,
                $filters['staff_role'] ?? null,
                $filters['staff_status'] ?? null,
            ),
            'createdStaff' => session('created_staff_id')
                ? User::query()->find(session('created_staff_id'))
                : null,
            'activityEvents' => $this->activityEvents($filters),
            'actionOptions' => $this->actionOptions(),
            'filters' => $filters,
            'annex11Settings' => collect(['telephone_number', 'bank_branch', 'current_account_number', 'city_municipal_accountant'])
                ->mapWithKeys(fn (string $key) => [$key => SystemSetting::query()->where('key', 'annex11.'.$key)->value('value')])
                ->all(),
        ];
    }

    private function personnel(?string $search, ?string $role, ?string $status): Collection
    {
        return User::query()
            ->select(['id', 'role_id', 'first_name', 'last_name', 'name', 'email', 'status', 'last_login_at'])
            ->selectRaw('temporary_password_encrypted IS NOT NULL as has_temporary_password_record')
            ->with([
                'role:id,name,display_name',
                'workspaceMemberships' => fn ($query) => $query
                    ->select(['id', 'user_id', 'workspace_id', 'status'])
                    ->where('workspace_id', app(WorkspaceContext::class)->requireId()),
            ])
            ->whereHas('role', fn ($query) => $query->whereIn('name', ['admin', 'staff']))
            ->when($role, fn ($query, string $role) => $query->whereHas('role', fn ($roleQuery) => $roleQuery->where('name', $role)))
            ->when($status, fn ($query, string $status) => $query->where('status', $status))
            ->where(function ($query): void {
                $query->whereHas('role', fn ($role) => $role->where('name', 'admin'))
                    ->orWhereHas('workspaceMemberships', function ($membership): void {
                        $membership->where('workspace_id', app(WorkspaceContext::class)->requireId())
                            ->whereIn('status', ['active', 'deactivated']);
                    });
            })
            ->when($search, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderByRaw("case when status = ? then 0 else 1 end", [config('auth_defaults.user_status')])
            ->orderBy('role_id')
            ->orderBy('name')
            ->get();
    }

    public function activityEvents(array $filters): LengthAwarePaginator
    {
        $query = SecurityActivityEvent::query()
            ->select(['id', 'user_id', 'actor_id', 'action', 'summary', 'metadata', 'ip_address', 'occurred_at'])
            ->with([
                'user:id,name,email,role_id',
                'user.role:id,name,display_name',
                'actor:id,name,email,role_id',
                'actor.role:id,name,display_name',
            ])
            ->action($filters['action'] ?? null)
            ->search($filters['search'] ?? null)
            ->when($filters['date_from'] ?? null, fn ($query, string $date) => $query->whereDate('occurred_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, string $date) => $query->whereDate('occurred_at', '<=', $date));

        // Middleware keeps the generic request audit record. When a business service
        // recorded the same event, hide only the redundant display row; the records
        // remain stored and available through the underlying audit table.
        $genericActions = ['system_action_succeeded', 'system_action_failed'];
        $driver = DB::connection()->getDriverName();
        $secondsApart = match ($driver) {
            'mysql' => "TIMESTAMPDIFF(SECOND, security_activity_events.occurred_at, related_activity.occurred_at)",
            'pgsql' => "EXTRACT(EPOCH FROM (related_activity.occurred_at - security_activity_events.occurred_at))",
            default => "(strftime('%s', related_activity.occurred_at) - strftime('%s', security_activity_events.occurred_at))",
        };

        return $query
            ->where(function ($query) use ($genericActions, $secondsApart): void {
                $query->whereNotIn('action', $genericActions)
                    // Keep explicitly seeded/manual generic audit records visible;
                    // middleware-generated duplicates always carry request metadata.
                    ->orWhereNull('metadata')
                    ->orWhereNotExists(function ($related) use ($genericActions, $secondsApart): void {
                        $related->select(DB::raw('1'))
                            ->from('security_activity_events as related_activity')
                            ->whereColumn('related_activity.actor_id', 'security_activity_events.actor_id')
                            ->whereNotIn('related_activity.action', $genericActions)
                            ->whereRaw("ABS({$secondsApart}) <= 5");
                    });
            })
            ->latest('occurred_at')
            ->paginate(config('system_security.pagination.activity_events'))
            ->withQueryString();
    }

    private function actionOptions(): Collection
    {
        return SecurityActivityEvent::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->mapWithKeys(fn (string $action) => [$action => str($action)->replace('_', ' ')->title()->toString()]);
    }
}
