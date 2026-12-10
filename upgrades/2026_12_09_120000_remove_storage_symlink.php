<?php

use Illuminate\Support\Facades\File;
use ProcessMaker\Upgrades\UpgradeMigration as Upgrade;

class RemoveStorageSymlink extends Upgrade
{
    /**
     * Run any validations/pre-run checks to ensure the environment, settings,
     * packages installed, etc. are right correct to run this upgrade.
     *
     * @return void
     */
    public function preflightChecks()
    {
        //
    }

    /**
     * Remove public/storage symlinks so request uploads cannot be served as
     * static files. Intentionally public assets are served by StorageController.
     *
     * Do not call storage:unlink here: filesystems.links is empty by design, so
     * that command would be a no-op. Remove the links explicitly instead.
     *
     * @return void
     */
    public function up()
    {
        $publicStorage = public_path('storage');

        if (is_link($publicStorage)) {
            File::delete($publicStorage);

            return;
        }

        if (!is_dir($publicStorage)) {
            return;
        }

        foreach (glob($publicStorage . '/tenant_*') ?: [] as $tenantLink) {
            if (is_link($tenantLink)) {
                File::delete($tenantLink);
            }
        }
    }

    /**
     * Reverse the upgrade migration.
     *
     * Not restored automatically: recreating the symlink would reopen public
     * access to request files. Use StorageController for public assets.
     *
     * @return void
     */
    public function down()
    {
        //
    }
}
