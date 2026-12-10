<?php

declare(strict_types=1);

namespace ProcessMaker\Managers;

use Illuminate\Http\Request;

/**
 * Binds the Laravel session to the client User-Agent to mitigate session cookie replay from other browsers.
 */
class SessionBindingManager
{
    public const SESSION_CONTEXT_KEY = 'session_binding_context';

    public function hasStoredContext(Request $request): bool
    {
        if (!$request->hasSession()) {
            return false;
        }

        $stored = $request->session()->get(self::SESSION_CONTEXT_KEY);

        return is_array($stored) && array_key_exists('user_agent', $stored);
    }

    public function storeContext(Request $request): void
    {
        if (!$request->hasSession()) {
            return;
        }

        $request->session()->put(self::SESSION_CONTEXT_KEY, [
            'user_agent' => (string) $request->userAgent(),
            'ip_address' => $this->clientIp($request),
        ]);
    }

    /**
     * Record binding on first authenticated request when login predates this check.
     */
    public function ensureContext(Request $request): void
    {
        if ($this->hasStoredContext($request)) {
            return;
        }

        $this->storeContext($request);
    }

    public function contextMatches(Request $request): bool
    {
        if (!$request->hasSession()) {
            return true;
        }

        if (!$this->hasStoredContext($request)) {
            return true;
        }

        $stored = $request->session()->get(self::SESSION_CONTEXT_KEY);
        $storedAgent = trim((string) ($stored['user_agent'] ?? ''));
        $requestAgent = trim((string) $request->userAgent());

        if ($storedAgent === '' || $requestAgent === '') {
            return true;
        }

        return hash_equals($storedAgent, $requestAgent);
    }

    public function clientIp(Request $request): string
    {
        return $request->getClientIp() ?? $request->ip() ?? '';
    }
}