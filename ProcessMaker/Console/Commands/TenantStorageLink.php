<?php

namespace ProcessMaker\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class TenantStorageLink extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenants:storage-link';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Remove tenant public/storage symlinks (files are served via StorageController)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $tenant = app('currentTenant');

        if (!$tenant) {
            $this->error('This command must be run within a tenant context using tenants:artisan');

            return 1;
        }

        $this->removeStorageLink($tenant->id);

        return 0;
    }

    /**
     * Remove the tenant public storage symlink if present.
     *
     * Symlinks bypass StorageController and would expose request uploads.
     */
    protected function removeStorageLink($tenantId): void
    {
        $publicPath = public_path('storage/tenant_' . $tenantId);

        if (!File::exists($publicPath) && !is_link($publicPath)) {
            $this->info("No storage symlink for tenant {$tenantId}.");

            return;
        }

        if (is_link($publicPath)) {
            File::delete($publicPath);
            $this->info("Removed storage symlink for tenant {$tenantId}.");

            return;
        }

        $this->warn("public/storage/tenant_{$tenantId} exists but is not a symlink; leaving it alone.");
    }
}
