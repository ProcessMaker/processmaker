<?php

namespace ProcessMaker\Contracts;

use ProcessMaker\Nayra\Contracts\Bpmn\TokenInterface;
use ProcessMaker\Nayra\Contracts\Engine\ExecutionInstanceInterface;

interface CaseRepositoryInterface
{
    /**
     * Store a new case started.
     */
    public function create(ExecutionInstanceInterface $instance): void;

    /**
     * Update the case started.
     */
    public function update(ExecutionInstanceInterface $instance, TokenInterface $token): void;

    /**
     * Update the status of a case started.
     */
    public function updateStatus(ExecutionInstanceInterface $instance): void;
}
