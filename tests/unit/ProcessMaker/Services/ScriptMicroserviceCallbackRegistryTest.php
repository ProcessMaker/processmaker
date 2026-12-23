<?php

namespace Tests\Unit\ProcessMaker\Services;

use Illuminate\Support\Facades\Cache;
use ProcessMaker\Services\ScriptMicroserviceCallbackRegistry;
use Tests\TestCase;

class ScriptMicroserviceCallbackRegistryTest extends TestCase
{
    private ScriptMicroserviceCallbackRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = app(ScriptMicroserviceCallbackRegistry::class);
    }

    public function testConsumeReturnsContextOnceAndDeletesIt(): void
    {
        $context = [
            'type' => ScriptMicroserviceCallbackRegistry::TYPE_SCRIPT_TASK,
            'token_id' => 10,
            'instance_id' => 20,
            'definition_id' => 30,
        ];
        $key = $this->registry->issue($context);

        $this->assertSame($context, $this->registry->consume($key));
        $this->assertNull($this->registry->consume($key));
    }

    public function testConsumeRejectsInvalidKeys(): void
    {
        $this->assertNull($this->registry->consume(null));
        $this->assertNull($this->registry->consume(123));
        $this->assertNull($this->registry->consume('short'));
        $this->assertNull($this->registry->consume(str_repeat('a', 63)));
        $this->assertNull($this->registry->consume(str_repeat('a', 65)));
    }

    public function testConsumeReturnsNullWhenAnotherCallerHoldsTheLock(): void
    {
        $context = [
            'type' => ScriptMicroserviceCallbackRegistry::TYPE_PREVIEW,
            'user_id' => 1,
            'nonce' => 'abc',
        ];
        $key = $this->registry->issue($context);
        $cacheKey = 'script-microservice-callback.' . hash('sha256', $key);
        $lock = Cache::lock($cacheKey . ':consume', 10);

        $this->assertTrue($lock->get());

        try {
            $this->assertNull($this->registry->consume($key));
        } finally {
            $lock->release();
        }

        $this->assertSame($context, $this->registry->consume($key));
    }
}
