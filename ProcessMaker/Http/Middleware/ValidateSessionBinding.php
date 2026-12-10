<?php

declare(strict_types=1);

namespace ProcessMaker\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use ProcessMaker\Managers\SessionBindingManager;
use ProcessMaker\Models\User;
use Symfony\Component\HttpFoundation\Response;

class ValidateSessionBinding
{
    public function __construct(
        private readonly SessionBindingManager $sessionBinding
    ) {
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::check()) {
            return $next($request);
        }

        $this->sessionBinding->ensureContext($request);

        if ($this->sessionBinding->contextMatches($request)) {
            return $next($request);
        }

        return $this->terminateSessionAndRedirect($request);
    }

    private function terminateSessionAndRedirect(Request $request): Response
    {
        $message = __('Your session is no longer valid on this device.');

        if ($request->hasSession()) {
            $userSessionToken = $request->session()->get('user_session');

            if ($userSessionToken && Auth::user() instanceof User) {
                Auth::user()->sessions()
                    ->where('token', $userSessionToken)
                    ->update(['is_active' => false]);
            }

            $request->session()->forget(SessionBindingManager::SESSION_CONTEXT_KEY);
            $request->session()->forget('user_session');
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::logout();

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 401);
        }

        return redirect()
            ->route('login')
            ->with('login-error', $message);
    }
}