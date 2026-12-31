<?php

namespace Tests\Jobs;

use Facades\ProcessMaker\InboxRules\ApplyAction;
use Facades\ProcessMaker\InboxRules\MatchingTasks;
use Illuminate\Support\Facades\Notification;
use ProcessMaker\Jobs\SmartInboxExistingTasks;
use ProcessMaker\Models\InboxRule;
use ProcessMaker\Models\Process;
use ProcessMaker\Models\ProcessRequest;
use ProcessMaker\Models\ProcessRequestToken;
use ProcessMaker\Models\User;
use ProcessMaker\Notifications\ApplyActionNotification;
use Tests\TestCase;

class SmartInboxExistingTasksTest extends TestCase
{
    public function testJobIsCalledToExistingTasksFromInboxRule()
    {
        $task = ProcessRequestToken::factory()->create();
        $inboxRule = InboxRule::factory()->create();

        MatchingTasks::shouldReceive('get')
        ->once()
        ->with(\Mockery::on(fn ($arg) => $arg instanceof InboxRule && optional($arg)->id === $inboxRule->id))
        ->andReturn(collect([$task]));

        ApplyAction::shouldReceive('applyActionOnTask')
            ->once()
            ->with(
                \Mockery::on(function ($arg1) use ($task) {
                    return $arg1 instanceof ProcessRequestToken && $arg1->id === $task->id;
                }),
                \Mockery::on(function ($arg2) use ($inboxRule) {
                    return $arg2 instanceof InboxRule && $arg2->id === $inboxRule->id;
                })
            );

        SmartInboxExistingTasks::dispatch($inboxRule->id);
    }

    public function testJobContinuesAfterAnIneligibleSelfServiceClaim(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $process = Process::factory()->create([
            'bpmn' => file_get_contents(base_path('tests/Fixtures/single_task_with_screen.bpmn')),
        ]);
        $caseAttributes = ['process_id' => $process->id, 'callable_id' => 'ProcessId'];
        $taskAttributes = [
            'process_id' => $process->id,
            'element_id' => 'node_2',
            'element_type' => 'task',
            'status' => 'ACTIVE',
            'is_self_service' => true,
            'user_id' => null,
        ];
        $ineligibleTask = ProcessRequestToken::factory()->create($taskAttributes + [
            'process_request_id' => ProcessRequest::factory()->create($caseAttributes)->id,
            'self_service_groups' => ['users' => [], 'groups' => []],
        ]);
        $eligibleTask = ProcessRequestToken::factory()->create($taskAttributes + [
            'process_request_id' => ProcessRequest::factory()->create($caseAttributes)->id,
            'self_service_groups' => ['users' => [$owner->id], 'groups' => []],
        ]);
        $rule = InboxRule::factory()->create([
            'user_id' => $owner->id,
            'reassign_to_user_id' => $owner->id,
        ]);

        MatchingTasks::partialMock()->shouldReceive('get')
            ->once()
            ->with(\Mockery::on(fn (InboxRule $ruleToApply) => $ruleToApply->is($rule)))
            ->andReturn(collect([$ineligibleTask, $eligibleTask]));

        (new SmartInboxExistingTasks($rule->id))->handle();

        $this->assertNull($ineligibleTask->refresh()->user_id);
        $this->assertTrue((bool) $ineligibleTask->is_self_service);
        Notification::assertSentTo($owner, ApplyActionNotification::class);
        $this->assertSame($owner->id, $eligibleTask->refresh()->user_id);
        $this->assertFalse((bool) $eligibleTask->is_self_service);
    }
}
