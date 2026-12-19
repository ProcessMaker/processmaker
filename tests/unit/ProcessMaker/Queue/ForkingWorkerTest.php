<?php

declare(strict_types=1);

namespace Tests\Unit\ProcessMaker\Queue;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\WorkerOptions;
use ProcessMaker\Queue\ForkingWorker;
use ProcessMaker\Support\ForkIsolation;
use ReflectionMethod;
use Tests\TestCase;

class ForkingWorkerTestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public string $marker)
    {
    }

    public function handle(): void
    {
        file_put_contents($this->marker, (string) getmypid());

        if (!class_exists('ForkingWorkerTestTenantClass', false)) {
            eval('class ForkingWorkerTestTenantClass {}');
        }
    }
}

class ForkingWorkerTest extends TestCase
{
    public function test_queue_worker_binding_uses_forking_worker(): void
    {
        $this->assertInstanceOf(ForkingWorker::class, app('queue.worker'));
    }

    public function test_fork_isolation_discards_child_class_loads(): void
    {
        if (!function_exists('pcntl_fork')) {
            $this->markTestSkipped('Fork isolation requires pcntl.');
        }

        config(['app.multitenancy' => true]);

        if (!ForkIsolation::enabled()) {
            $this->markTestSkipped('Fork isolation could not be enabled.');
        }

        $marker = tempnam(sys_get_temp_dir(), 'fork-worker-');
        @unlink($marker);

        $job = new ForkingWorkerTestJob($marker);

        $payload = json_encode([
            'uuid' => (string) str()->uuid(),
            'displayName' => ForkingWorkerTestJob::class,
            'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'maxTries' => null,
            'maxExceptions' => null,
            'failOnTimeout' => false,
            'backoff' => null,
            'timeout' => null,
            'retryUntil' => null,
            'data' => [
                'commandName' => ForkingWorkerTestJob::class,
                'command' => serialize($job),
            ],
        ]);

        $queueJob = new SyncJob($this->app, $payload, 'sync', 'default');
        $worker = app('queue.worker');
        $options = new WorkerOptions(
            backoff: 0,
            memory: 128,
            timeout: 15,
            sleep: 0,
            maxTries: 1,
            force: true,
        );

        $parentPid = getmypid();
        $runJob = new ReflectionMethod($worker, 'runJob');
        $runJob->invoke($worker, $queueJob, 'sync', $options);

        $this->assertFileExists($marker);
        $childPid = (int) file_get_contents($marker);
        @unlink($marker);

        $this->assertNotSame($parentPid, $childPid);
        $this->assertFalse(class_exists('ForkingWorkerTestTenantClass', false));
    }

    public function test_timeout_handler_accepts_horizon_string_timeout(): void
    {
        if (!function_exists('pcntl_alarm') || !function_exists('pcntl_signal')) {
            $this->markTestSkipped('pcntl is required.');
        }

        config(['app.multitenancy' => true]);

        if (!ForkIsolation::enabled()) {
            $this->markTestSkipped('Fork isolation could not be enabled.');
        }

        $worker = app('queue.worker');
        $options = new WorkerOptions(
            backoff: 0,
            memory: 128,
            timeout: '3600',
            sleep: 0,
            maxTries: 1,
            force: true,
        );

        $register = new ReflectionMethod($worker, 'registerTimeoutHandler');
        $register->invoke($worker, 'redis', 'default', null, $options);

        $remaining = pcntl_alarm(0);
        $this->assertGreaterThan(0, $remaining);
    }
}
