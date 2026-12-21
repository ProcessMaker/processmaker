<?php

use Illuminate\Support\Facades\Log;
use ProcessMaker\Cache\Screens\ScreenCacheFactory;
use ProcessMaker\Models\Screen;
use Tests\TestCase;

class HasScreenFieldsTest extends TestCase
{
    public function testNestedScreensDoNotHideOtherScreenFields()
    {
        $empty = Screen::factory()->create(['config' => [['items' => []]]]);
        $child = Screen::factory()->create(['config' => [['items' => [
            ['component' => 'FormInput', 'config' => ['name' => 'child_input']],
        ]]]]);
        $missingId = 2147483647;
        $parent = Screen::factory()->create(['config' => [['items' => [
            ['component' => 'FormNestedScreen', 'config' => []],
            ['component' => 'FormInput', 'config' => ['name' => 'first_input']],
            ['component' => 'FormNestedScreen', 'config' => ['screen' => null]],
            ['component' => 'FormNestedScreen', 'config' => ['screen' => '']],
            ['component' => 'FormNestedScreen', 'config' => ['screen' => $missingId]],
            ['component' => 'FormNestedScreen', 'config' => ['screen' => $empty->id]],
            ['component' => 'FormNestedScreen', 'config' => ['screen' => $child->id]],
            ['component' => 'FormInput', 'config' => ['name' => 'last_input']],
        ]]]]);

        Log::spy();

        $this->assertSame(['first_input', 'child_input', 'last_input'], $parent->fields->pluck('field')->all());
        Log::shouldHaveReceived('warning')->once()->with(
            'Nested Screen reference could not be resolved while retrieving screen fields',
            ['screen_id' => $parent->id, 'nested_screen_id' => $missingId]
        );
    }

    public function testLoadScreenFields()
    {
        $screenCache = ScreenCacheFactory::getScreenCache();
        $screen = Screen::factory()->create([
            'id' => 1,
            'config' => [
                [
                    'items' => [
                        [
                            'component' => 'FormInput',
                            'config' => [
                                'name' => 'field1',
                                'label' => 'Field 1',
                                'dataFormat' => 'string',
                            ],
                        ],
                        [
                            'component' => 'FormInput',
                            'config' => [
                                'name' => 'field2',
                                'label' => 'Field 2',
                                'dataFormat' => 'string',
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $expectedFields = [
            [
                'label' => 'Field 1',
                'field' => 'field1',
                'sortable' => true,
                'default' => false,
                'format' => 'string',
                'mask' => null,
                'isSubmitButton' => false,
                'encryptedConfig' => null,
            ],
            [
                'label' => 'Field 2',
                'field' => 'field2',
                'sortable' => true,
                'default' => false,
                'format' => 'string',
                'mask' => null,
                'isSubmitButton' => false,
                'encryptedConfig' => null,
            ],
        ];
        $key = $screenCache->createKey([
            'process_id' => 0,
            'process_version_id' => 0,
            'language' => 'all',
            'screen_id' => (int) $screen->id,
            'screen_version_id' => 0,
        ]) . '_fields';
        $screenCache->set($key, null);

        $fields = json_decode(json_encode($screen->fields), true);

        $cacheFields = json_decode(json_encode($screenCache->get($key)), true);

        $this->assertEquals($expectedFields, $fields);
        $this->assertEquals($expectedFields, $cacheFields);
    }

    public function testLoadScreenFieldsFromCache()
    {
        $screenCache = ScreenCacheFactory::getScreenCache();
        $screen = Screen::factory()->create([
            'id' => 1,
            'config' => [
                [
                    'items' => [
                        [
                            'component' => 'FormInput',
                            'config' => [
                                'name' => 'field1',
                                'label' => 'Field 1',
                                'dataFormat' => 'string',
                            ],
                        ],
                        [
                            'component' => 'FormInput',
                            'config' => [
                                'name' => 'field2',
                                'label' => 'Field 2',
                                'dataFormat' => 'string',
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $expectedFields = [
            [
                'label' => 'Field 1 (cached)',
                'field' => 'field1',
                'sortable' => true,
                'default' => false,
                'format' => 'string',
                'mask' => null,
                'isSubmitButton' => false,
                'encryptedConfig' => null,
            ],
            [
                'label' => 'Field 2 (cached)',
                'field' => 'field2',
                'sortable' => true,
                'default' => false,
                'format' => 'string',
                'mask' => null,
                'isSubmitButton' => false,
                'encryptedConfig' => null,
            ],
        ];
        $key = $screenCache->createKey([
            'process_id' => 0,
            'process_version_id' => 0,
            'language' => 'all',
            'screen_id' => (int) $screen->id,
            'screen_version_id' => 0,
        ]) . '_fields';
        $screenCache->set($key, $expectedFields);

        $fields = json_decode(json_encode($screen->fields), true);

        $cacheFields = json_decode(json_encode($screenCache->get($key)), true);

        $this->assertEquals($expectedFields, $fields);
        $this->assertEquals($expectedFields, $cacheFields);
    }
}
