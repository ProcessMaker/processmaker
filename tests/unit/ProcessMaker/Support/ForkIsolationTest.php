<?php

declare(strict_types=1);

namespace Tests\Unit\ProcessMaker\Support;

use ProcessMaker\Exception\ForkedChildWaitException;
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

    public function test_prepare_child_cancels_inherited_alarm(): void
    {
        if (!function_exists('pcntl_fork') || !function_exists('pcntl_alarm')) {
            $this->markTestSkipped('pcntl is required.');
        }

        pcntl_alarm(30);

        $pid = pcntl_fork();
        $this->assertNotSame(-1, $pid);

        if ($pid === 0) {
            ForkIsolation::prepareChild();
            $remaining = pcntl_alarm(0);
            ForkIsolation::exitChild($remaining === 0 ? 0 : 1);
        }

        pcntl_alarm(0);

        $status = ForkIsolation::waitForChild($pid);

        $this->assertTrue(pcntl_wifexited($status));
        $this->assertSame(0, pcntl_wexitstatus($status));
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

    public function test_wait_for_child_throws_when_wait_fails(): void
    {
        if (!function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is required.');
        }

        $pid = pcntl_fork();
        $this->assertNotSame(-1, $pid);

        if ($pid === 0) {
            ForkIsolation::exitChild(0);
        }

        ForkIsolation::waitForChild($pid);

        $this->expectException(ForkedChildWaitException::class);
        ForkIsolation::waitForChild($pid);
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
