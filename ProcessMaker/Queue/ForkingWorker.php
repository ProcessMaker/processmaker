<?php

declare(strict_types=1);

namespace ProcessMaker\Queue;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Queue\WorkerStopReason;
use ProcessMaker\Support\ForkIsolation;
use RuntimeException;
use Throwable;

/**
 * Queue worker that runs each reserved job in a forked child process.
 *
 * Used under multitenancy so tenant-specific class loads / bindings die with the
 * child. The parent waits, repairs a finished child's reservation when needed, and
 * routes SIGALRM to the child instead of killing the long-lived worker.
 */
class ForkingWorker extends Worker
{
    protected ?int $childPid = null;

    protected bool $jobHandledByTimeout = false;

    protected function shouldFork(): bool
    {
        return ForkIsolation::enabled();
    }

    /**
     * @inheritdoc
     */
    protected function runJob($job, $connectionName, WorkerOptions $options)
    {
        if (!$this->shouldFork()) {
            return parent::runJob($job, $connectionName, $options);
        }

        $this->jobHandledByTimeout = false;

        ForkIsolation::disconnect(app());

        $pid = pcntl_fork();

        if ($pid === -1) {
            return parent::runJob($job, $connectionName, $options);
        }

        if ($pid === 0) {
            $this->runJobInChild($job, $connectionName, $options);
        }

        return $this->awaitForkedJob($job, $connectionName, $options, $pid);
    }

    /**
     * Run the reserved job in the forked child, then exit without parent cleanup.
     *
     * @return never
     */
    protected function runJobInChild($job, $connectionName, WorkerOptions $options): void
    {
        $this->childPid = null;
        ForkIsolation::prepareChild();

        try {
            parent::runJob($job, $connectionName, $options);
            ForkIsolation::exitChild(0);
        } catch (Throwable $e) {
            // parent::runJob already reported / released / failed as needed.
            ForkIsolation::exitChild(1);
        }
    }

    /**
     * Wait for the child and repair a stuck reservation if it died mid-job.
     */
    protected function awaitForkedJob($job, $connectionName, WorkerOptions $options, int $pid)
    {
        $this->childPid = $pid;

        $status = ForkIsolation::waitForChild($pid);

        $this->childPid = null;

        if ($this->jobHandledByTimeout) {
            return null;
        }

        if (!$this->childExitedCleanly($status)) {
            $this->repairDeadChildReservation($job, $connectionName, $options, $status);
        }

        return null;
    }

    /**
     * @inheritdoc
     */
    protected function registerTimeoutHandler($connectionName, $queue, $job, WorkerOptions $options)
    {
        if (!$this->shouldFork()) {
            return parent::registerTimeoutHandler($connectionName, $queue, $job, $options);
        }

        pcntl_signal(SIGALRM, function () use ($job, $options, $connectionName, $queue) {
            if ($job) {
                try {
                    $this->notifyJobOfSignal(SIGALRM);
                } catch (Throwable $exception) {
                    $this->exceptions->report($exception);
                }

                $this->markJobAsFailedIfWillExceedMaxAttempts(
                    $job->getConnectionName(), $job, (int) $options->maxTries, $e = $this->timeoutExceededException($job)
                );

                $this->markJobAsFailedIfWillExceedMaxExceptions(
                    $job->getConnectionName(), $job, $e
                );

                $this->markJobAsFailedIfItShouldFailOnTimeout(
                    $job->getConnectionName(), $job, $e
                );

                $this->events->dispatch(new \Illuminate\Queue\Events\JobTimedOut(
                    $job->getConnectionName(), $job, $this->timeoutForJob($job, $options)
                ));

                if ($this->cache && ($job->payload()['countCrashesAsExceptions'] ?? false)) {
                    $this->cache->forget('job-processing:' . $job->uuid());
                }
            }

            // Kill the child running the job; keep this worker process alive.
            if ($this->childPid) {
                $this->jobHandledByTimeout = true;
                posix_kill($this->childPid, SIGKILL);

                return;
            }

            if (!static::$killOnTimeout) {
                throw $e ?? $this->timeoutExceededException($job);
            }

            $this->kill(
                static::$timedOutExitCode ?? static::EXIT_ERROR,
                $options, WorkerStopReason::TimedOut, $connectionName, $queue
            );
        });

        // Horizon CLI options arrive as strings. Laravel's Worker is not
        // strict-typed so pcntl_alarm() coerces them; this class is.
        pcntl_alarm(
            max((int) $this->timeoutForJob($job, $options), 0)
        );
    }

    /**
     * @inheritdoc
     */
    public function kill($status = 0, $options = null, $reason = null, $connectionName = null, $queue = null)
    {
        if ($this->childPid) {
            posix_kill($this->childPid, SIGKILL);
            ForkIsolation::waitForChild($this->childPid);
            $this->childPid = null;
        }

        parent::kill($status, $options, $reason, $connectionName, $queue);
    }

    protected function childExitedCleanly(int $status): bool
    {
        return pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0;
    }

    /**
     * When a child is killed or crashes mid-job, the reservation may still be
     * held. Fail or release from the parent using the same attempt rules as a
     * normal exception path. Exit status 1 means the child already handled it.
     */
    protected function repairDeadChildReservation(
        Job $job,
        string $connectionName,
        WorkerOptions $options,
        int $status
    ): void {
        // Child already ran exception handling (release/fail) then exit(1).
        if (pcntl_wifexited($status) && pcntl_wexitstatus($status) === 1) {
            return;
        }

        ForkIsolation::disconnect(app());

        $exception = new RuntimeException(sprintf(
            'Queue worker child terminated while running job [%s] (status=%s).',
            $job->getJobId(),
            pcntl_wifsignaled($status)
                ? 'signal:' . pcntl_wtermsig($status)
                : (string) pcntl_wexitstatus($status)
        ));

        try {
            $this->markJobAsFailedIfWillExceedMaxAttempts(
                $connectionName, $job, (int) $options->maxTries, $exception
            );

            $this->markJobAsFailedIfWillExceedMaxExceptions(
                $connectionName, $job, $exception
            );

            if (!$job->isDeleted() && !$job->isReleased() && !$job->hasFailed()) {
                $job->release($this->calculateBackoff($job, $options));
            }
        } catch (Throwable $e) {
            $this->exceptions->report($e);
        }

        $this->exceptions->report($exception);
    }
}
