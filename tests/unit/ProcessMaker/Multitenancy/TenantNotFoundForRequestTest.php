<?php

declare(strict_types=1);

namespace Tests\Unit\ProcessMaker\Multitenancy;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use ProcessMaker\Events\TenantResolved;
use ProcessMaker\Exception\MultitenancyAccessedLandlord;
use ProcessMaker\Exception\MultitenancyNoTenantFound;
use Spatie\Multitenancy\Events\TenantNotFoundForRequestEvent;
use Tests\TestCase;

class TenantNotFoundForRequestTest extends TestCase
{
    private mixed $originalOctaneServer = null;

    private mixed $originalOctaneEnv = null;

    private string|false $originalOctaneGetenv = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalOctaneServer = $_SERVER['LARAVEL_OCTANE'] ?? null;
        $this->originalOctaneEnv = $_ENV['LARAVEL_OCTANE'] ?? null;
        $this->originalOctaneGetenv = getenv('LARAVEL_OCTANE');

        config([
            'app.multitenancy' => true,
            'app.url' => 'http://landlord.test',
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreOctaneFlag();

        parent::tearDown();
    }

    public function test_cli_without_octane_continues_when_no_tenant_is_found(): void
    {
        $this->clearOctaneFlag();

        $resolved = [];
        Event::listen(TenantResolved::class, function (TenantResolved $event) use (&$resolved) {
            $resolved[] = $event->tenant;
        });

        event(new TenantNotFoundForRequestEvent(Request::create('http://unknown.test/login')));

        $this->assertSame([null], $resolved);
    }

    public function test_octane_http_aborts_unknown_host(): void
    {
        $this->markAsOctane();

        $this->expectException(MultitenancyNoTenantFound::class);

        event(new TenantNotFoundForRequestEvent(Request::create('http://unknown.test/login')));
    }

    public function test_octane_http_aborts_landlord_host(): void
    {
        $this->markAsOctane();

        $this->expectException(MultitenancyAccessedLandlord::class);

        event(new TenantNotFoundForRequestEvent(Request::create('http://landlord.test/login')));
    }

    public function test_octane_http_continues_when_multitenancy_is_disabled(): void
    {
        $this->markAsOctane();
        config(['app.multitenancy' => false]);

        $resolved = [];
        Event::listen(TenantResolved::class, function (TenantResolved $event) use (&$resolved) {
            $resolved[] = $event->tenant;
        });

        event(new TenantNotFoundForRequestEvent(Request::create('http://unknown.test/login')));

        $this->assertSame([null], $resolved);
    }

    private function markAsOctane(): void
    {
        $_SERVER['LARAVEL_OCTANE'] = '1';
        $_ENV['LARAVEL_OCTANE'] = '1';
        putenv('LARAVEL_OCTANE=1');
    }

    private function clearOctaneFlag(): void
    {
        unset($_SERVER['LARAVEL_OCTANE'], $_ENV['LARAVEL_OCTANE']);
        putenv('LARAVEL_OCTANE');
    }

    private function restoreOctaneFlag(): void
    {
        if ($this->originalOctaneServer === null) {
            unset($_SERVER['LARAVEL_OCTANE']);
        } else {
            $_SERVER['LARAVEL_OCTANE'] = $this->originalOctaneServer;
        }

        if ($this->originalOctaneEnv === null) {
            unset($_ENV['LARAVEL_OCTANE']);
        } else {
            $_ENV['LARAVEL_OCTANE'] = $this->originalOctaneEnv;
        }

        if ($this->originalOctaneGetenv === false) {
            putenv('LARAVEL_OCTANE');
        } else {
            putenv('LARAVEL_OCTANE=' . $this->originalOctaneGetenv);
        }
    }
}
