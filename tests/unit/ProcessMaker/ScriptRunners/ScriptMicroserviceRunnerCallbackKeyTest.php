<?php

namespace Tests\Unit\ProcessMaker\ScriptRunners;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use ProcessMaker\Models\Script;
use ProcessMaker\Models\User;
use ProcessMaker\ScriptRunners\ScriptMicroserviceRunner;
use ProcessMaker\Services\ScriptMicroserviceCallbackRegistry;
use Tests\TestCase;

class ScriptMicroserviceRunnerCallbackKeyTest extends TestCase
{
    private User $user;

    private Script $script;

    protected function setUp(): void
    {
        parent::setUp();

        config(['script-runner-microservice.base_url' => 'https://microservice.test']);
        Cache::put('keycloak.access_token', 'access-token');
        Cache::put('script-runner-microservice.script-runner.php', ['language' => 'php']);

        $this->user = User::factory()->create();
        Cache::put('script-runner-' . $this->user->id, 'api-token');
        $this->script = Script::factory()->create(['language' => 'php']);

        Http::fake([
            'https://microservice.test/requests/create' => Http::response(['status' => 'success', 'output' => []]),
        ]);
    }

    public function testScriptTaskRunSendsKeyBoundToTheRun(): void
    {
        $scriptTask = ['script_id' => $this->script->id, 'definition_id' => 11, 'instance_id' => 22, 'token_id' => 33];

        $this->runScript(['script_task' => $scriptTask, 'callback_key' => 'caller-supplied']);

        $metadata = $this->sentMetadata();
        $this->assertNotSame('caller-supplied', $metadata['callback_key']);
        $this->assertSame([
            'type' => ScriptMicroserviceCallbackRegistry::TYPE_SCRIPT_TASK,
            'token_id' => 33,
            'instance_id' => 22,
            'definition_id' => 11,
        ], app(ScriptMicroserviceCallbackRegistry::class)->consume($metadata['callback_key']));
    }

    public function testPreviewRunSendsKeyBoundToTheUserAndNonce(): void
    {
        $this->runScript(['nonce' => 'abc', 'current_user' => $this->user->id]);

        $this->assertSame([
            'type' => ScriptMicroserviceCallbackRegistry::TYPE_PREVIEW,
            'user_id' => $this->user->id,
            'nonce' => 'abc',
        ], app(ScriptMicroserviceCallbackRegistry::class)->consume($this->sentMetadata()['callback_key']));
    }

    public function testRunWithoutCallbackContextSendsNoKey(): void
    {
        $this->runScript(['callback_key' => 'caller-supplied']);

        $this->assertArrayNotHasKey('callback_key', $this->sentMetadata());
    }

    private function runScript(array $metadata): void
    {
        (new ScriptMicroserviceRunner($this->script))
            ->run('<?php return [];', [], [], 60, $this->user, 0, $metadata);
    }

    private function sentMetadata(): array
    {
        $metadata = null;
        Http::assertSent(function ($request) use (&$metadata) {
            if (!str_ends_with($request->url(), '/requests/create')) {
                return false;
            }
            $metadata = $request->data()['metadata'];

            return true;
        });

        return $metadata;
    }
}
