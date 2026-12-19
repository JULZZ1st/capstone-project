<?php

namespace App\Http\Controllers;

use App\Support\ActionIndicators\ActionIndicatorService;
use Illuminate\Http\JsonResponse;

class ActionIndicatorController extends Controller
{
    public function __invoke(ActionIndicatorService $indicators): JsonResponse
    {
        return response()->json([
            'indicators' => $indicators->forUser(request()->user()),
        ], 200, ['Cache-Control' => 'private, no-store, max-age=0']);
    }
}
