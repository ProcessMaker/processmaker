<?php

namespace Tests\Feature\Api;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use ProcessMaker\Models\Setting;
use Tests\Feature\Shared\RequestHelper;
use Tests\TestCase;

class SettingFileUploadTest extends TestCase
{
    use RequestHelper;

    public function testItUploadsAFileUsingTheSettingRules(): void
    {
        Storage::fake('private_settings');
        $this->createFileSetting([
            'allowed_extensions' => ['txt'],
            'mime_types_allowed' => ['text/plain'],
        ]);

        $response = $this->uploadFile(
            UploadedFile::fake()->create('document.txt', 1, 'text/plain')
        );

        $response->assertOk();
        Storage::disk('private_settings')->assertExists(Setting::query()->latest('id')->first()->key);
    }

    public function testItRejectsAnExtensionNotAllowedByTheSetting(): void
    {
        $this->createFileSetting([
            'allowed_extensions' => ['txt'],
            'mime_types_allowed' => ['text/plain'],
        ]);

        $response = $this->uploadFile(
            UploadedFile::fake()->create('document.pdf', 1, 'application/pdf')
        );

        $response->assertStatus(422)
            ->assertJson(['message' => 'The file extension is not allowed for this setting.']);
    }

    public function testItRejectsAMimeTypeNotAllowedByTheSetting(): void
    {
        $this->createFileSetting([
            'allowed_extensions' => ['txt'],
            'mime_types_allowed' => ['text/plain'],
        ]);

        $response = $this->uploadFile(
            UploadedFile::fake()->create('document.txt', 1, 'application/json')
        );

        $response->assertStatus(422)
            ->assertJson(['message' => 'The file MIME type is not allowed for this setting.']);
    }

    public function testItRejectsAGloballyDangerousExtension(): void
    {
        $this->createFileSetting([
            'allowed_extensions' => ['php'],
            'mime_types_allowed' => ['text/plain'],
        ]);

        $response = $this->uploadFile(
            UploadedFile::fake()->create('document.php', 1, 'text/plain')
        );

        $response->assertStatus(422)
            ->assertJson(['message' => 'The file extension is not allowed for settings.']);
    }

    public function testItRejectsAGloballyDangerousMimeType(): void
    {
        $this->createFileSetting([
            'allowed_extensions' => ['txt'],
            'mime_types_allowed' => ['application/x-php'],
        ]);

        $response = $this->uploadFile(
            UploadedFile::fake()->create('document.txt', 1, 'application/x-php')
        );

        $response->assertStatus(422)
            ->assertJson(['message' => 'The file MIME type is not allowed for settings.']);
    }

    public function testItRejectsASettingWithADangerousStorageName(): void
    {
        $response = $this->actingAs($this->user, 'api')->postJson(
            route('api.settings.store'),
            [
                'key' => 'tests.file.php',
                'name' => 'Test file',
                'group' => 'Tests',
                'format' => 'file',
                'config' => null,
                'hidden' => false,
                'ui' => [
                    'allowed_extensions' => ['txt'],
                    'mime_types_allowed' => ['text/plain'],
                ],
            ],
        );

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['key']);
    }

    public function testItRejectsAFileSettingWithoutValidationRules(): void
    {
        $this->createFileSetting(['is_public' => false]);

        $response = $this->uploadFile(
            UploadedFile::fake()->create('document.txt', 1, 'text/plain')
        );

        $response->assertStatus(422)
            ->assertJson(['message' => 'The file setting is missing allowed_extensions.']);
    }

    private function createFileSetting(array $ui, ?string $key = null): Setting
    {
        return Setting::create([
            'key' => $key ?? 'tests.file.' . uniqid(),
            'name' => 'Test file',
            'group' => 'Tests',
            'format' => 'file',
            'config' => null,
            'hidden' => false,
            'readonly' => false,
            'ui' => $ui,
        ]);
    }

    private function uploadFile(UploadedFile $file)
    {
        $setting = Setting::query()->latest('id')->first();

        return $this->actingAs($this->user, 'api')->post(
            route('api.settings.upload-file'),
            ['setting_key' => $setting->key, 'file' => $file],
        );
    }
}
