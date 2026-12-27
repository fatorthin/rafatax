<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDailyReportIntegration
{
    private const MIN_TOKEN_LENGTH = 32;

    public function handle(Request $request, Closure $next): Response
    {
        $requireHttps = (bool) config('services.daily_report_integration.require_https', true);
        if ($requireHttps && ! app()->environment(['local', 'testing']) && ! $request->isSecure()) {
            return response()->json([
                'message' => 'HTTPS is required.',
            ], 403);
        }

        /** @var array<int, string> $allowedIps */
        $allowedIps = config('services.daily_report_integration.allowed_ips', []);
        if (! empty($allowedIps) && ! in_array($request->ip(), $allowedIps, true)) {
            return response()->json([
                'message' => 'Forbidden.',
            ], 403);
        }

        $primaryToken = (string) (config('services.daily_report_integration.token') ?? '');
        if ($primaryToken === '' || strlen($primaryToken) < self::MIN_TOKEN_LENGTH) {
            return response()->json([
                'message' => 'Integration API is not configured.',
            ], 503);
        }

        $candidates = [$primaryToken];

        $previousToken = (string) (config('services.daily_report_integration.previous_token') ?? '');
        if ($previousToken !== '' && strlen($previousToken) >= self::MIN_TOKEN_LENGTH) {
            $candidates[] = $previousToken;
        }

        $providedToken = (string) ($request->bearerToken() ?? '');
        if ($providedToken === '') {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 401);
        }

        $providedHash = hash('sha256', $providedToken);
        $authenticated = false;

        foreach ($candidates as $candidate) {
            if (hash_equals(hash('sha256', $candidate), $providedHash)) {
                $authenticated = true;
            }
        }

        if (! $authenticated) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 401);
        }

        return $next($request);
    }
}
