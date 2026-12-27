<?php

namespace App\Http\Controllers\API\Integrations\DailyReport\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    public function show(): JsonResponse
    {
        $serverTime = now()->setTimezone((string) config('app.timezone', 'Asia/Jakarta'))->toIso8601String();

        try {
            DB::select('SELECT 1');
        } catch (\Throwable) {
            return response()->json([
                'status' => 'degraded',
                'service' => 'finance-daily-report-api',
                'server_time' => $serverTime,
            ], 503);
        }

        return response()->json([
            'status' => 'ok',
            'service' => 'finance-daily-report-api',
            'server_time' => $serverTime,
        ], 200);
    }
}
