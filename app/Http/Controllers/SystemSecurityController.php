<?php

namespace App\Http\Controllers;

use App\Http\Requests\SystemSecurity\SystemSecurityIndexRequest;
use App\Http\Requests\SystemSecurity\UpdateAnnex11SettingsRequest;
use App\Models\SecurityActivityEvent;
use App\Models\SystemSetting;
use App\Services\SystemSecurity\SystemSecurityDashboardQuery;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class SystemSecurityController extends Controller
{
    public function index(SystemSecurityIndexRequest $request, SystemSecurityDashboardQuery $query): View|JsonResponse
    {
        $filters = $request->validated();

        if ($request->ajax()) {
            return response()->json([
                'html' => view('system-security.partials.activity-results', [
                    'activityEvents' => $query->activityEvents($filters),
                ])->render(),
            ]);
        }

        return view('staff-account-management', $query->get($filters));
    }

    public function updateAnnex11Settings(UpdateAnnex11SettingsRequest $request): RedirectResponse
    {
        Gate::authorize('updateSecuritySettings', SecurityActivityEvent::class);
        $values = $request->validated();

        foreach ($values as $key => $value) {
            $setting = SystemSetting::query()->firstOrNew(['key' => 'annex11.'.$key]);
            $setting->value = filled($value) ? trim((string) $value) : null;
            $setting->save();
        }

        SecurityActivityEvent::query()->create([
            'actor_id' => $request->user()->id,
            'action' => 'annex11_settings_updated',
            'summary' => $request->user()->name.' updated the Annex 11 identity and signatory settings.',
            'metadata' => ['keys' => array_keys($values), 'workspace_id' => app(WorkspaceContext::class)->requireId()],
            'occurred_at' => now(),
        ]);

        return back()->with('success', 'Annex 11 settings updated.');
    }
}
