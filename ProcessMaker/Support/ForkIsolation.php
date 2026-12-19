<?php

declare(strict_types=1);

namespace ProcessMaker\Support;

use FFI;
use Illuminate\Contracts\Foundation\Application;
use RuntimeException;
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
     * Wait for a forked child, retrying if a signal interrupts waitpid().
     */
    public static function waitForChild(int $pid): int
    {
        $status = 0;

        while (true) {
            $result = pcntl_waitpid($pid, $status);

            if ($result === $pid) {
                return $status;
            }

            if ($result === -1 && function_exists('pcntl_get_last_error')
                && pcntl_get_last_error() === PCNTL_EINTR) {
                continue;
            }

            throw new RuntimeException(sprintf(
                'Failed waiting for forked child %d (waitpid=%s, errno=%s).',
                $pid,
                (string) $result,
                function_exists('pcntl_get_last_error') ? (string) pcntl_get_last_error() : 'unknown'
            ));
        }
    }

    /**
     * Exit the forked child without running PHP destructors / shutdown handlers.
     *
     * Inherited RoadRunner relays, PDO, and Redis clients can block in
     * destructors and leave the parent stuck forever in pcntl_waitpid().
     * The exit status must be preserved so the parent can tell success from
     * failure. SIGKILL is not used: it looks like a crash.
     *
     * @return never
     */
    public static function exitChild(int $status = 0): void
    {
        self::exitViaLibc($status);

        // Alpine images may not load FFI. Replacing the process skips PHP
        // destructors and still reports a normal wait status to the parent.
        if (function_exists('pcntl_exec') && is_executable('/bin/sh')) {
            pcntl_exec('/bin/sh', ['-c', 'exit ' . (int) $status]);
        }

        exit($status);
    }

    /**
     * @return never|void
     */
    private static function exitViaLibc(int $status): void
    {
        if (!class_exists(FFI::class)) {
            return;
        }

        foreach (self::libcCandidates() as $library) {
            try {
                FFI::cdef('void _exit(int status);', $library)->_exit($status);
            } catch (Throwable) {
                // Try the next libc soname (glibc vs musl).
            }
        }
    }

    /**
     * @return array<int, string|null>
     */
    private static function libcCandidates(): array
    {
        // null uses the libc already linked into the PHP process, which works
        // on both glibc and Alpine/musl when FFI is loaded.
        return [
            null,
            'libc.so.6',
            'libc.musl-x86_64.so.1',
            'libc.musl-aarch64.so.1',
            'ld-musl-x86_64.so.1',
            'ld-musl-aarch64.so.1',
        ];
    }
}
