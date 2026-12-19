<?php

declare(strict_types=1);

namespace Tests\Unit\ProcessMaker\Support;

use ProcessMaker\Support\ForkIsolation;
use Tests\TestCase;

class ForkIsolationTest extends TestCase
{
    public function test_exit_child_preserves_success_status(): void
    {
        $this->assertChildExitStatus(0);
    }

    public function test_exit_child_preserves_failure_status(): void
    {
        $this->assertChildExitStatus(1);
    }

    public function test_wait_for_child_returns_exit_status(): void
    {
        if (!function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is required.');
        }

        $pid = pcntl_fork();
        $this->assertNotSame(-1, $pid);

        if ($pid === 0) {
            ForkIsolation::exitChild(7);
        }

        $status = ForkIsolation::waitForChild($pid);

        $this->assertTrue(pcntl_wifexited($status));
        $this->assertSame(7, pcntl_wexitstatus($status));
    }

    private function assertChildExitStatus(int $expected): void
    {
        if (!function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is required.');
        }

        $pid = pcntl_fork();
        $this->assertNotSame(-1, $pid);

        if ($pid === 0) {
            ForkIsolation::exitChild($expected);
        }

        $status = ForkIsolation::waitForChild($pid);

        $this->assertTrue(
            pcntl_wifexited($status),
            'Child must exit normally so the parent does not treat success as a crash.'
        );
        $this->assertSame($expected, pcntl_wexitstatus($status));
        $this->assertFalse(pcntl_wifsignaled($status));
    }
}
