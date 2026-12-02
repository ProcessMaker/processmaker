<?php

namespace Tests\Repositories;

use ProcessMaker\Cache\Settings\SettingCacheFactory;
use ProcessMaker\Models\Setting;
use ProcessMaker\Repositories\SettingsConfigRepository;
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

    public function testCachesValueSimple()
    {
        // "collections.<id>.obfuscate" is a key generated in "Records" model in collection package
        Setting::create([
            'key' => 'collections.6.obfuscate',
            'config' => 'foo',
            'format' => 'text',
        ]);

        $this->assertEquals('foo', config('collections.6.obfuscate'));

        // Update the setting directly in DB and Redis Cache to simulate external change
        Setting::where('key', 'collections.6.obfuscate')->update(['config' => 'bar']);
        $settingCache = SettingCacheFactory::getSettingsCache();
        $settingCache->clear();

        // Should still return Class cached value, not updated one
        $this->assertEquals('foo', config('collections.6.obfuscate'));
    }

    public function testClearCachedSettingsReloadsUpdatedValue()
    {
        Setting::create([
            'key' => 'abe_imap_username',
            'config' => 'abe-imap-1@example.test',
            'format' => 'text',
        ]);

        $this->assertEquals('abe-imap-1@example.test', config('abe_imap_username'));

        Setting::where('key', 'abe_imap_username')->update(['config' => 'abe-imap-2@example.test']);
        SettingCacheFactory::getSettingsCache()->clear();

        // In-memory memo still has tenant 1's value (Octane worker reuse).
        $this->assertEquals('abe-imap-1@example.test', config('abe_imap_username'));

        SettingsConfigRepository::clearCachedSettingsIfSupported();

        $this->assertEquals('abe-imap-2@example.test', config('abe_imap_username'));
    }
}
