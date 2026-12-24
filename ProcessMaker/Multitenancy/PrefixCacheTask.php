<?php

namespace ProcessMaker\Multitenancy;

use Spatie\Multitenancy\Contracts\IsTenant;
use Spatie\Multitenancy\Tasks\PrefixCacheTask as SpatiePrefixCacheTask;

class PrefixCacheTask extends SpatiePrefixCacheTask
{
    public function makeCurrent(IsTenant $tenant): void
    {
        $cachePrefix = 'tenant_' . $tenant->getKey() . ':';
        $this->setCachePrefix($cachePrefix);

        $originalSettingsPrefix = config('cache.stores.cache_settings.prefix');
        $tenantSettingsPrefix = 'tenant_' . $tenant->getKey() . ':' . $originalSettingsPrefix;
        config()->set('cache.stores.cache_settings.prefix', $tenantSettingsPrefix);
        $this->storeName = 'cache_settings';
        $this->setCachePrefix($cachePrefix);
    }

    /**
     * Tenant work runs in a forked child that exits afterward, so cache
     * prefixes do not need to be restored to landlord values.
     */
    public function forgetCurrent(): void
    {
    }
}
