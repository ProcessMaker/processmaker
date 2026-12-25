<?php

namespace ProcessMaker\Cache;

use Illuminate\Cache\CacheManager;
use ProcessMaker\Cache\Monitoring\CacheMetricsInterface;

interface CacheFactoryInterface
{
    /**
     * Create a new cache instance with metrics monitoring
     */
    public static function create(CacheManager $cacheManager, CacheMetricsInterface $metrics): CacheInterface;
}
