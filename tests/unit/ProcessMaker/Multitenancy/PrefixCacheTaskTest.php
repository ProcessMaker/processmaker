<?php

declare(strict_types=1);

namespace Tests\Unit\ProcessMaker\Multitenancy;

use ProcessMaker\Multitenancy\PrefixCacheTask;
use ProcessMaker\Multitenancy\Tenant;
use Tests\TestCase;

class PrefixCacheTaskTest extends TestCase
{
    public function test_forget_current_restores_landlord_cache_prefixes(): void
    {
        $originalCachePrefix = config('cache.prefix');
        $originalSettingsPrefix = config('cache.stores.cache_settings.prefix');

        $task = new PrefixCacheTask();
        $task->makeCurrent($this->fakeTenant(11));

        $this->assertSame('tenant_11:', config('cache.prefix'));
        $this->assertSame('tenant_11:' . $originalSettingsPrefix, config('cache.stores.cache_settings.prefix'));

        $task->forgetCurrent();

        $this->assertSame($originalCachePrefix, config('cache.prefix'));
        $this->assertSame($originalSettingsPrefix, config('cache.stores.cache_settings.prefix'));
    }

    public function test_switching_tenants_does_not_compound_settings_prefix(): void
    {
        $originalSettingsPrefix = config('cache.stores.cache_settings.prefix');
        $task = new PrefixCacheTask();

        $task->makeCurrent($this->fakeTenant(11));
        $task->forgetCurrent();
        $task->makeCurrent($this->fakeTenant(22));

        $this->assertSame('tenant_22:', config('cache.prefix'));
        $this->assertSame('tenant_22:' . $originalSettingsPrefix, config('cache.stores.cache_settings.prefix'));

        $task->forgetCurrent();
    }

    private function fakeTenant(int $id): Tenant
    {
        $tenant = new Tenant();
        $tenant->id = $id;

        return $tenant;
    }
}
