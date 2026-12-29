<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use ProcessMaker\Events\ScriptResponseEvent;
use ProcessMaker\Jobs\CompleteActivity;
use ProcessMaker\Models\ProcessRequestToken;
use ProcessMaker\Models\User;
use ProcessMaker\Services\ScriptMicroserviceCallbackRegistry;
use Tests\Feature\Shared\RequestHelper;
use Tests\TestCase;

class ScriptMicroserviceCallbackTest extends TestCase
{
    use RequestHelper;

    private const URL = '/scripts/microservice/execution';

    private ScriptMicroserviceCallbackRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = app(ScriptMicroserviceCallbackRegistry::class);
        $this->user = User::factory()->create(['is_administrator' => false]);
    }

    public function testCallbackWithoutKeyIsRejected(): void
    {
        Queue::fake();
        $token = $this->createScriptTaskToken();

        $response = $this->apiCall('POST', self::URL, [
            'status' => 'success',
            'output' => ['approved' => true],
            'metadata' => ['script_task' => $this->scriptTaskIds($token)],
        ]);

        $response->assertStatus(403);
        Queue::assertNotPushed(CompleteActivity::class);
    }

    public function testCallbackWithUnknownKeyIsRejected(): void
    {
        Queue::fake();
        $token = $this->createScriptTaskToken();

        $response = $this->apiCall('POST', self::URL, [
            'status' => 'success',
            'output' => ['approved' => true],
            'metadata' => [
                'callback_key' => str_repeat('a', 64),
                'script_task' => $this->scriptTaskIds($token),
            ],
        ]);

        $response->assertStatus(403);
        Queue::assertNotPushed(CompleteActivity::class);
    }

    public function testPreviewCallbackWithoutKeyCannotTargetAnotherUser(): void
    {
        Event::fake([ScriptResponseEvent::class]);
        $victim = User::factory()->create();

        $response = $this->apiCall('POST', self::URL, [
            'status' => 'success',
            'output' => ['fake' => 'output'],
            'metadata' => ['nonce' => '123', 'current_user' => $victim->id],
        ]);

        $response->assertStatus(403);
        Event::assertNotDispatched(ScriptResponseEvent::class);
    }

    public function testValidKeyCompletesOnlyTheBoundScriptTask(): void
    {
        Queue::fake();
        $token = $this->createScriptTaskToken();
        $otherToken = $this->createScriptTaskToken();
        $key = $this->registry->issue($this->registry->contextFromMetadata([
            'script_task' => $this->scriptTaskIds($token),
        ]));

        $response = $this->apiCall('POST', self::URL, [
            'status' => 'success',
            'output' => ['result' => 'ok'],
            'metadata' => [
                'callback_key' => $key,
                'script_task' => $this->scriptTaskIds($otherToken),
            ],
        ]);

        $response->assertStatus(200);
        Queue::assertPushed(CompleteActivity::class, 1);
        Queue::assertPushed(CompleteActivity::class, fn ($job): bool => $job->tokenId === $token->id);
    }

    public function testKeyCannotBeReplayed(): void
    {
        Queue::fake();
        $token = $this->createScriptTaskToken();
        $key = $this->registry->issue($this->registry->contextFromMetadata([
            'script_task' => $this->scriptTaskIds($token),
        ]));
        $payload = [
            'status' => 'success',
            'output' => ['result' => 'ok'],
            'metadata' => ['callback_key' => $key],
        ];

        $this->apiCall('POST', self::URL, $payload)->assertStatus(200);
        $this->apiCall('POST', self::URL, $payload)->assertStatus(403);

        Queue::assertPushed(CompleteActivity::class, 1);
    }

    public function testValidPreviewKeyNotifiesTheBoundUser(): void
    {
        Event::fake([ScriptResponseEvent::class]);
        $owner = User::factory()->create();
        $victim = User::factory()->create();
        $key = $this->registry->issue($this->registry->contextFromMetadata([
            'nonce' => 'owner-nonce',
            'current_user' => $owner->id,
        ]));

        $response = $this->apiCall('POST', self::URL, [
            'status' => 'success',
            'output' => ['result' => 'ok'],
            'metadata' => [
                'callback_key' => $key,
                'nonce' => 'attacker-nonce',
                'current_user' => $victim->id,
            ],
        ]);

        $response->assertStatus(200);
        Event::assertDispatched(ScriptResponseEvent::class, function ($event) use ($owner) {
            return $event->userId === $owner->id && $event->nonce === 'owner-nonce';
        });
        Event::assertNotDispatched(ScriptResponseEvent::class, fn ($event): bool => $event->userId === $victim->id);
    }

    private function createScriptTaskToken(): ProcessRequestToken
    {
        return ProcessRequestToken::factory()->create([
            'element_type' => 'scriptTask',
            'status' => 'ACTIVE',
        ]);
    }

    private function scriptTaskIds(ProcessRequestToken $token): array
    {
        return [
            'definition_id' => $token->process_id,
            'instance_id' => $token->process_request_id,
            'token_id' => $token->id,
        ];
    }
}
