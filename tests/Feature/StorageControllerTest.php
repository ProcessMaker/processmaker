<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use ProcessMaker\Models\ProcessRequest;
use ProcessMaker\Models\User;
use Tests\TestCase;

class StorageControllerTest extends TestCase
{
    public function testAllowsPublicPrefixes(): void
    {
        Storage::disk('public')->put('profile/avatar-test.png', 'avatar-bytes');

        $response = $this->get('/storage/profile/avatar-test.png');

        $response->assertOk();
        $response->assertHeader('Cache-Control');
        $this->assertStringContainsString('avatar-bytes', $response->streamedContent());
    }

    public function testDeniesNumericMediaPaths(): void
    {
        Storage::disk('public')->put('12345/secret.pdf', 'secret-bytes');

        $response = $this->get('/storage/12345/secret.pdf');

        $response->assertForbidden();
    }

    public function testDeniesUnknownPrefixes(): void
    {
        Storage::disk('public')->put('imports/bundle.json', '{}');

        $response = $this->get('/storage/imports/bundle.json');

        $response->assertForbidden();
    }

    public function testRequestMediaOriginalUrlIsAuthenticatedRoute(): void
    {
        $request = ProcessRequest::factory()->create();
        $media = $request
            ->addMediaFromString('file-contents')
            ->usingFileName('photo.jpg')
            ->withCustomProperties(['data_name' => 'photo'])
            ->toMediaCollection();

        $this->assertSame('/files/' . $media->id . '/contents', $media->original_url);
        $this->assertStringNotContainsString('/storage/', $media->getFullUrl());
    }

    public function testProfileMediaUrlRemainsPublicStoragePath(): void
    {
        $user = User::factory()->create();
        $media = $user
            ->addMediaFromString('avatar-bytes')
            ->usingFileName('img.png')
            ->toMediaCollection(User::COLLECTION_PROFILE, User::DISK_PROFILE);

        $this->assertStringContainsString('/storage/profile/' . $media->id . '/', $media->getUrl());
    }
}
