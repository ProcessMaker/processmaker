<?php

namespace ProcessMaker\Contracts;

use ProcessMaker\Models\ProcessRequestToken;

/**
 * @see \ProcessMaker\Services\ConditionalRedirectService
 * @package ProcessMaker\Contracts
 */
interface ConditionalRedirectServiceInterface
{
    /**
     * Process a set of conditions and return the first that satisfies for an array of data.
     */
    public function resolve(array $conditionalRedirect, array $data): ?array;

    /**
     * Process a set of conditions and return the first that satisfies for a process request token.
     */
    public function resolveForToken(array $conditionalRedirect, ProcessRequestToken $token): ?array;
}
