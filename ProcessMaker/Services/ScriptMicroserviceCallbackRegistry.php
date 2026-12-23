<?php

namespace ProcessMaker\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Issues and verifies single-use keys that authenticate callbacks from the script microservice.
 *
 * The key is only sent to the microservice inside the run metadata. The execution context
 * (user, nonce, token ids) is stored server-side, so callback bodies are never trusted for it.
 */
class ScriptMicroserviceCallbackRegistry
{
    public const METADATA_KEY = 'callback_key';

    public const REQUEST_ATTRIBUTE = 'script_microservice_callback';

    public const TYPE_PREVIEW = 'preview';

    public const TYPE_SCRIPT_TASK = 'script_task';

    private const CACHE_PREFIX = 'script-microservice-callback.';

    private const KEY_LENGTH = 64;

    private const MIN_TTL_SECONDS = 86400;

    /**
     * Build the callback context for a run from server-generated metadata, if it expects a callback.
     */
    public function contextFromMetadata(array $metadata): ?array
    {
        if (!empty($metadata['script_task']['token_id'])) {
            return [
                'type' => self::TYPE_SCRIPT_TASK,
                'token_id' => $metadata['script_task']['token_id'],
                'instance_id' => $metadata['script_task']['instance_id'] ?? null,
                'definition_id' => $metadata['script_task']['definition_id'] ?? null,
            ];
        }

        if (!empty($metadata['nonce']) && !empty($metadata['current_user'])) {
            return [
                'type' => self::TYPE_PREVIEW,
                'user_id' => $metadata['current_user'],
                'nonce' => $metadata['nonce'],
            ];
        }

        return null;
    }

    public function issue(array $context, ?int $timeout = null): string
    {
        $key = Str::random(self::KEY_LENGTH);
        $ttl = max(self::MIN_TTL_SECONDS, (int) $timeout + 3600);

        Cache::put($this->cacheKey($key), $context, now()->addSeconds($ttl));

        return $key;
    }

    /**
     * Return the stored context for a key and invalidate it so it cannot be replayed.
     *
     * Cache::pull() is get-then-forget and is not atomic across concurrent requests, so overlapping
     * callbacks with the same key could both pass middleware and complete the same script task twice.
     * A non-blocking lock serializes claim+delete so only one caller can consume a given key.
     */
    public function consume(mixed $key): ?array
    {
        if (!is_string($key) || strlen($key) !== self::KEY_LENGTH) {
            return null;
        }

        $cacheKey = $this->cacheKey($key);
        $lock = Cache::lock($cacheKey . ':consume', 10);

        if (!$lock->get()) {
            return null;
        }

        try {
            $context = Cache::get($cacheKey);
            if (is_array($context)) {
                Cache::forget($cacheKey);
            } else {
                $context = null;
            }

            return $context;
        } finally {
            $lock->release();
        }
    }

    private function cacheKey(string $key): string
    {
        return self::CACHE_PREFIX . hash('sha256', $key);
    }
}
