<?php

namespace Tests\Unit;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use ProcessMaker\Events\ScriptResponseEvent;
use ProcessMaker\Jobs\CompleteActivity;
use ProcessMaker\Models\ProcessRequestToken;
use ProcessMaker\Models\User;
use ProcessMaker\Services\ScriptMicroserviceCallbackRegistry;
use ProcessMaker\Services\ScriptMicroserviceService;
use Tests\TestCase;

class ScriptMicroserviceServiceTest extends TestCase
{
    protected ScriptMicroserviceService $service;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ScriptMicroserviceService();
        $this->user = User::factory()->create();
    }

    public function testHandlePreviewSuccess()
    {
        Event::fake();

        $request = new Request();
        $request->merge([
            'status' => 'success',
            'output' => ['result' => 'test output'],
        ]);

        $this->service->handle($request, $this->previewContext());

        Event::assertDispatched(ScriptResponseEvent::class, function ($event) {
            return $event->userId === $this->user->id
                && $event->status === 200
                && $event->response['output'] === ['result' => 'test output']
                && $event->nonce === 'test-nonce';
        });
    }

    public function testHandlePreviewError()
    {
        Event::fake();

        $request = new Request();
        $request->merge([
            'status' => 'error',
            'exception' => 'TestException',
            'error_message' => 'Test error message',
            'error' => [
                'code' => 'Test error code',
                'file' => 'Test error file',
                'line' => 'Test line number',
                'trace' => 'Test trace',
            ],
        ]);

        $this->service->handle($request, $this->previewContext());

        Event::assertDispatched(ScriptResponseEvent::class, function ($event) {
            return $event->userId === $this->user->id
                && $event->status === 500
                && $event->response['exception'] === 'TestException'
                && $event->response['message'] === [
                    'code' => 'Test error code',
                    'file' => 'Test error file',
                    'line' => 'Test line number',
                    'trace' => 'Test trace',
                ]
                && $event->nonce === 'test-nonce';
        });
    }

    public function testHandlePreviewIgnoresUserAndNonceFromBody()
    {
        Event::fake();
        $victim = User::factory()->create();

        $request = new Request();
        $request->merge([
            'status' => 'success',
            'output' => ['result' => 'test output'],
            'metadata' => [
                'nonce' => 'attacker-nonce',
                'current_user' => $victim->id,
            ],
        ]);

        $this->service->handle($request, $this->previewContext());

        Event::assertDispatched(ScriptResponseEvent::class, function ($event) {
            return $event->userId === $this->user->id && $event->nonce === 'test-nonce';
        });
        Event::assertNotDispatched(ScriptResponseEvent::class, function ($event) use ($victim) {
            return $event->userId === $victim->id;
        });
    }

    public function testHandleScriptTaskSuccess()
    {
        Queue::fake();
        $token = $this->createScriptTaskToken();

        $request = new Request();
        $request->merge([
            'status' => 'success',
            'output' => ['result' => 'task output'],
        ]);

        $this->service->handle($request, $this->scriptTaskContext($token));

        Queue::assertPushedOn($this->bpmnQueue(), CompleteActivity::class, function ($job) use ($token) {
            return $job->definitionsId === $token->process_id
                && $job->instanceId === $token->process_request_id
                && $job->tokenId === $token->id
                && $job->data === ['result' => 'task output'];
        });
    }

    public function testHandleScriptTaskIgnoresIdsFromBody()
    {
        Queue::fake();
        $token = $this->createScriptTaskToken();
        $otherToken = $this->createScriptTaskToken();

        $request = new Request();
        $request->merge([
            'status' => 'success',
            'output' => ['approved' => true],
            'metadata' => [
                'script_task' => [
                    'definition_id' => $otherToken->process_id,
                    'instance_id' => $otherToken->process_request_id,
                    'token_id' => $otherToken->id,
                ],
            ],
        ]);

        $this->service->handle($request, $this->scriptTaskContext($token));

        Queue::assertPushed(CompleteActivity::class, 1);
        Queue::assertPushed(CompleteActivity::class, fn ($job): bool => $job->tokenId === $token->id);
    }

    public function testHandleScriptTaskError()
    {
        Queue::fake();
        $token = $this->createScriptTaskToken();

        $request = new Request();
        $request->merge([
            'status' => 'error',
            'output' => ['error' => 'Task failed'],
        ]);

        $this->service->handle($request, $this->scriptTaskContext($token));

        Queue::assertNotPushed(CompleteActivity::class);
    }

    public function testHandleScriptTaskIgnoresNonScriptTaskToken()
    {
        Queue::fake();
        $token = $this->createScriptTaskToken(['element_type' => 'task']);

        $request = new Request();
        $request->merge(['status' => 'success', 'output' => ['approved' => true]]);

        $this->service->handle($request, $this->scriptTaskContext($token));

        Queue::assertNotPushed(CompleteActivity::class);
    }

    public function testHandleScriptTaskIgnoresInactiveToken()
    {
        Queue::fake();
        $token = $this->createScriptTaskToken(['status' => 'COMPLETED']);

        $request = new Request();
        $request->merge(['status' => 'success', 'output' => ['result' => 'late']]);

        $this->service->handle($request, $this->scriptTaskContext($token));

        Queue::assertNotPushed(CompleteActivity::class);
    }

    public function testHandleScriptTaskIgnoresMismatchedInstance()
    {
        Queue::fake();
        $token = $this->createScriptTaskToken();
        $context = $this->scriptTaskContext($token);
        $context['instance_id'] = $token->process_request_id + 1000;

        $request = new Request();
        $request->merge(['status' => 'success', 'output' => ['result' => 'x']]);

        $this->service->handle($request, $context);

        Queue::assertNotPushed(CompleteActivity::class);
    }

    private function previewContext(): array
    {
        return [
            'type' => ScriptMicroserviceCallbackRegistry::TYPE_PREVIEW,
            'user_id' => $this->user->id,
            'nonce' => 'test-nonce',
        ];
    }

    private function scriptTaskContext(ProcessRequestToken $token): array
    {
        return [
            'type' => ScriptMicroserviceCallbackRegistry::TYPE_SCRIPT_TASK,
            'token_id' => $token->id,
            'instance_id' => $token->process_request_id,
            'definition_id' => $token->process_id,
        ];
    }

    private function createScriptTaskToken(array $attributes = []): ProcessRequestToken
    {
        return ProcessRequestToken::factory()->create(array_merge([
            'element_type' => 'scriptTask',
            'status' => 'ACTIVE',
        ], $attributes));
    }

    private function bpmnQueue(): string
    {
        return app('currentTenant') ? 'tenant-' . app('currentTenant')->id . '-bpmn' : 'bpmn';
    }
}
