<?php

namespace ProcessMaker\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use ProcessMaker\Services\ScriptMicroserviceCallbackRegistry;
use Symfony\Component\HttpFoundation\Response;

class VerifyScriptMicroserviceCallback
{
    public function __construct(private ScriptMicroserviceCallbackRegistry $registry)
    {
    }

    /**
     * Reject script microservice callbacks that do not carry a valid, unused callback key.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $context = $this->registry->consume(
            $request->input('metadata.' . ScriptMicroserviceCallbackRegistry::METADATA_KEY)
        );

        if (!$context) {
            Log::warning('Rejected script microservice callback with an invalid or reused callback key', [
                'user_id' => $request->user()?->id,
                'ip' => $request->ip(),
            ]);

            abort(403, 'Invalid script microservice callback.');
        }

        $request->attributes->set(ScriptMicroserviceCallbackRegistry::REQUEST_ATTRIBUTE, $context);

        return $next($request);
    }
}
