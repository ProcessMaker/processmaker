<?php

namespace Tests\Repositories;

use Illuminate\Support\Arr;
use ProcessMaker\Cache\Settings\SettingCacheFactory;
use ProcessMaker\Models\Setting;
use Tests\TestCase;

class SettingsConfigRepositoryTest extends TestCase
{
    public function testDotNotation()
    {
        Setting::create([
            'key' => 'test',
            'config' => '{"dot":{"notation":"the value"}}',
            'format' => 'array',
        ]);

        $this->assertEquals('the value', config('test.dot.notation'));
    }

    public function testDoesNotMemoizeSettingsIntoConfigItems()
    {
        Setting::create([
            'key' => 'abe_imap_username',
            'config' => 'abe-imap-1@example.test',
            'format' => 'text',
        ]);

        $this->assertEquals('abe-imap-1@example.test', config('abe_imap_username'));

        // Settings must not be copied into the Laravel config $items bag. That bag
        // is process-wide under Octane and would leak across tenants.
        $this->assertFalse(Arr::has(app('config')->all(), 'abe_imap_username'));

        Setting::where('key', 'abe_imap_username')->update(['config' => 'abe-imap-2@example.test']);
        SettingCacheFactory::getSettingsCache()->clear();

        // Without an $items memo, clearing L1/Redis is enough to see the new value.
        $this->assertEquals('abe-imap-2@example.test', config('abe_imap_username'));
    }

    public function testSettingCacheRemainsTheHotPath()
    {
        // "collections.<id>.obfuscate" is a key generated in "Records" model in collection package
        Setting::create([
            'key' => 'collections.6.obfuscate',
            'config' => 'foo',
            'format' => 'text',
        ]);

        $this->assertEquals('foo', config('collections.6.obfuscate'));

        Setting::where('key', 'collections.6.obfuscate')->update(['config' => 'bar']);

        // DB changed but settings cache still has the prior value.
        $this->assertEquals('foo', config('collections.6.obfuscate'));

        SettingCacheFactory::getSettingsCache()->clear();

        $this->assertEquals('bar', config('collections.6.obfuscate'));
    }
}
