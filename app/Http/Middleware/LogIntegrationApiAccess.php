<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class LogIntegrationApiAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::uuid();
        $startedAt = hrtime(true);

        $request->attributes->set('integration_request_id', $requestId);

        $response = $next($request);

        $durationMs = round((hrtime(true) - $startedAt) / 1_000_000, 2);
        $rowCount = $request->attributes->get('integration_row_count');

        $response->headers->set('X-Request-Id', $requestId);

        Log::channel('integration_daily_report')->info('integration_api_access', [
            'request_id' => $requestId,
            'timestamp' => now()->setTimezone((string) config('app.timezone', 'Asia/Jakarta'))->toIso8601String(),
            'method' => $request->method(),
            'path' => '/' . ltrim($request->path(), '/'),
            'status' => $response->getStatusCode(),
            'duration_ms' => $durationMs,
            'row_count' => is_int($rowCount) ? $rowCount : null,
            'ip' => $request->ip(),
            'has_updated_since' => $request->query->has('updated_since') && $request->query('updated_since') !== '',
            'include_deleted' => filter_var($request->query('include_deleted', false), FILTER_VALIDATE_BOOLEAN),
        ]);

        return $response;
    }
}
