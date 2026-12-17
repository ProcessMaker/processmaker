<?php

declare(strict_types=1);

namespace ProcessMaker\Support;

use FFI;
use Illuminate\Contracts\Foundation\Application;
use Throwable;

/**
 * Helpers for isolating tenant work in a forked child process.
 *
 * PHP cannot unload classes or reliably undo tenant-specific bindings/events, so
 * each request/job runs in a child whose memory is discarded on exit. Connections
 * must be disconnected in the parent before fork so the child opens its own and
 * closing them on child exit does not poison the parent.
 */
final class ForkIsolation
{
    public static function enabled(): bool
    {
        if (!function_exists('pcntl_fork')) {
            return false;
        }

        return filter_var(config('app.multitenancy', false), FILTER_VALIDATE_BOOL);
    }

    /**
     * Whether forking is enabled based on process environment (pre-boot).
     */
    public static function enabledFromEnvironment(): bool
    {
        if (!function_exists('pcntl_fork')) {
            return false;
        }

        $value = $_ENV['OCTANE_FORK_REQUESTS']
            ?? $_SERVER['OCTANE_FORK_REQUESTS']
            ?? $_ENV['MULTITENANCY']
            ?? $_SERVER['MULTITENANCY']
            ?? false;

        return filter_var($value, FILTER_VALIDATE_BOOL);
    }

    public static function disconnect(Application $app): void
    {
        if ($app->bound('db')) {
            foreach ($app->make('db')->getConnections() as $connection) {
                $connection->disconnect();
            }
        }

        if ($app->bound('redis')) {
            $app->make('redis')->disconnect();
        }
    }

    /**
     * Exit the forked child without running PHP destructors / shutdown handlers.
     *
     * Inherited RoadRunner relays, PDO, and Redis clients can block in
     * destructors and leave the parent stuck forever in pcntl_waitpid().
     *
     * @return never
     */
    public static function exitChild(int $status = 0): void
    {
        if (class_exists(FFI::class)) {
            try {
                FFI::cdef('void _exit(int status);', 'libc.so.6')->_exit($status);
            } catch (Throwable) {
                // Fall through to SIGKILL / exit.
            }
        }

        if (function_exists('posix_kill')) {
            // Exit code becomes signal-based; prefer FFI _exit above.
            posix_kill(getmypid(), SIGKILL);
        }

        exit($status);
    }
}
