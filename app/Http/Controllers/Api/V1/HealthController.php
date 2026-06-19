<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Liveness/health probe for the API platform (not the organisation-health
 * dashboard — that lives behind auth in the dashboard module).
 */
class HealthController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => [
                'status' => 'ok',
                'app' => config('app.name'),
                'api_version' => 'v1',
                'time' => now()->toIso8601String(),
            ],
        ]);
    }
}
