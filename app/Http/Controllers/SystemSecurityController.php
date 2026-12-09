<?php

namespace App\Http\Controllers;

use App\Http\Requests\SystemSecurity\SystemSecurityIndexRequest;
use App\Services\SystemSecurity\SystemSecurityDashboardQuery;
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
}
