<?php

declare(strict_types=1);

namespace ProcessMaker\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthenticateBrowserApi
{
    public function handle(Request $request, Closure $next): mixed
    {
        $isBrowserRequest = $request->header('X-ProcessMaker-Web-Session') === 'true';

        if ($isBrowserRequest && Auth::guard('web')->check()) {
            Auth::shouldUse('web');

            return $next($request);
        }

        if (Auth::guard('api')->check()) {
            Auth::shouldUse('api');

            return $next($request);
        }

        throw new AuthenticationException('Unauthenticated.', ['api']);
    }
}
