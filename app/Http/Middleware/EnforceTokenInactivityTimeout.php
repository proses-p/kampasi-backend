<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnforceTokenInactivityTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        $presentedToken = $request->bearerToken() ?? $request->header('X-Kampasi-Token');
        if (! is_string($presentedToken) || trim($presentedToken) === '') {
            return $next($request);
        }

        $presentedToken = trim(preg_replace('/^Bearer\s+/i', '', $presentedToken) ?? '');
        if ($presentedToken === '') {
            return $next($request);
        }

        $token = PersonalAccessToken::findToken($presentedToken);
        if (! $token instanceof PersonalAccessToken) {
            return $next($request);
        }

        $lastActivity = $token->last_used_at ?? $token->created_at;
        $timeoutMinutes = (int) config('kampasi.session_inactivity_minutes', 30);

        if ($lastActivity && $lastActivity->diffInMinutes(now()) >= $timeoutMinutes) {
            $token->delete();

            return new JsonResponse([
                'message' => sprintf(
                    'Your session has expired due to %d minutes of inactivity. Please sign in again.',
                    $timeoutMinutes,
                ),
                'code' => 'SESSION_INACTIVE_EXPIRED',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
