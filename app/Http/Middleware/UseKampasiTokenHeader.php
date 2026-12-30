<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseKampasiTokenHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->header('X-Kampasi-Token');

        if (is_string($token) && $token !== '' && ! $request->bearerToken()) {
            $request->headers->set('Authorization', 'Bearer '.$token);
            $request->server->set('HTTP_AUTHORIZATION', 'Bearer '.$token);
        }

        return $next($request);
    }
}
