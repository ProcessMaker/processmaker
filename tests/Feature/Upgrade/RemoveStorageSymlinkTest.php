<?php

namespace Tests\Feature\Upgrade;

use Illuminate\Support\Facades\File;
use RemoveStorageSymlink;
use Tests\TestCase;

class RemoveStorageSymlinkTest extends TestCase
{
    private string $publicStorage;

    private string $backupPath;

    private string $targetDir;

    private bool $restored = false;

    protected function setUp(): void
    {
        parent::setUp();

        require_once base_path('upgrades/2026_12_09_120000_remove_storage_symlink.php');

        $this->publicStorage = public_path('storage');
        $this->backupPath = public_path('storage.four-33987-test-bak');
        $this->targetDir = storage_path('framework/testing/storage-symlink-target');

        File::ensureDirectoryExists($this->targetDir);
        $this->stashExistingPublicStorage();
    }

    protected function tearDown(): void
    {
        $this->restorePublicStorage();
        File::deleteDirectory($this->targetDir);
        parent::tearDown();
    }

    public function testRemovesPublicStorageSymlink(): void
    {
        $this->assertFalse(file_exists($this->publicStorage) || is_link($this->publicStorage));

        symlink($this->targetDir, $this->publicStorage);
        $this->assertTrue(is_link($this->publicStorage));

        (new RemoveStorageSymlink())->up();

        $this->assertFalse(is_link($this->publicStorage));
        $this->assertFalse(file_exists($this->publicStorage));
    }

    public function testRemovesTenantStorageSymlinks(): void
    {
        File::ensureDirectoryExists($this->publicStorage);

        $tenantLink = $this->publicStorage . '/tenant_999001';
        symlink($this->targetDir, $tenantLink);
        $this->assertTrue(is_link($tenantLink));

        (new RemoveStorageSymlink())->up();

        $this->assertFalse(is_link($tenantLink));
        $this->assertFalse(file_exists($tenantLink));
    }

    private function stashExistingPublicStorage(): void
    {
        if (file_exists($this->backupPath) || is_link($this->backupPath)) {
            File::delete($this->backupPath);
            if (is_dir($this->backupPath) && !is_link($this->backupPath)) {
                File::deleteDirectory($this->backupPath);
            }
        }

        if (!file_exists($this->publicStorage) && !is_link($this->publicStorage)) {
            return;
        }

        rename($this->publicStorage, $this->backupPath);
    }

    private function restorePublicStorage(): void
    {
        if ($this->restored) {
            return;
        }
        $this->restored = true;

        if (is_link($this->publicStorage)) {
            File::delete($this->publicStorage);
        } elseif (is_dir($this->publicStorage)) {
            // Only remove the directory we created for the tenant-link test.
            $entries = array_values(array_diff(scandir($this->publicStorage) ?: [], ['.', '..']));
            if ($entries === []) {
                File::deleteDirectory($this->publicStorage);
            }
        }

        if (file_exists($this->backupPath) || is_link($this->backupPath)) {
            rename($this->backupPath, $this->publicStorage);
        }
    }
}
