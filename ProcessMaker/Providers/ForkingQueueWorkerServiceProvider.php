<?php

declare(strict_types=1);

namespace ProcessMaker\Providers;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Queue\Worker as QueueWorker;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;
use ProcessMaker\Queue\ForkingWorker;

/**
 * Rebinds queue.worker to ForkingWorker after Illuminate's deferred provider.
 *
 * Declared as a deferred provider for queue.worker so it wins the deferred
 * service map and rebinds even when QueueServiceProvider loads first via
 * another queue abstract.
 */
class ForkingQueueWorkerServiceProvider extends ServiceProvider implements DeferrableProvider
{
    public function register(): void
    {
        $this->app->singleton('queue.worker', fn ($app) => $this->makeWorker($app));

        $this->app->alias('queue.worker', QueueWorker::class);
        $this->app->alias('queue.worker', ForkingWorker::class);
    }

    /**
     * @param  \Illuminate\Contracts\Foundation\Application  $app
     */
    protected function makeWorker($app): ForkingWorker
    {
        return new ForkingWorker(
            $app['queue'],
            $app['events'],
            $app[ExceptionHandler::class],
            $this->isDownForMaintenanceCallback($app),
            $this->resetScopeCallback($app)
        );
    }

    /**
     * @param  \Illuminate\Contracts\Foundation\Application  $app
     */
    protected function isDownForMaintenanceCallback($app): callable
    {
        return function () use ($app) {
            return $app->isDownForMaintenance();
        };
    }

    /**
     * @param  \Illuminate\Contracts\Foundation\Application  $app
     */
    protected function resetScopeCallback($app): callable
    {
        return function () use ($app) {
            $this->resetWorkerScope($app);
        };
    }

    /**
     * Mirror Illuminate\Queue\QueueServiceProvider worker scope reset.
     *
     * @param  \Illuminate\Contracts\Foundation\Application  $app
     */
    protected function resetWorkerScope($app): void
    {
        if (method_exists($app['log'], 'flushSharedContext')) {
            $app['log']->flushSharedContext();
        }

        if (method_exists($app['log'], 'withoutContext')) {
            $app['log']->withoutContext();
        }

        if (method_exists($app['db'], 'getConnections')) {
            foreach ($app['db']->getConnections() as $connection) {
                $connection->resetTotalQueryDuration();
                $connection->allowQueryDurationHandlersToRunAgain();

                if (QueueWorker::$flushStickyConnections) {
                    $connection->forgetRecordModificationState();
                }
            }
        }

        $app->forgetScopedInstances();

        Facade::clearResolvedInstances();

        memory_reset_peak_usage();
    }

    /**
     * @return array<int, string>
     */
    public function provides(): array
    {
        return [
            'queue.worker',
            QueueWorker::class,
            ForkingWorker::class,
        ];
    }
}
