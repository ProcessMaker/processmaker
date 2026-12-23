<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application. Just store away!
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many filesystem "disks" as you wish, and you
    | may even configure multiple disks of the same driver. Defaults have
    | been set up for each driver as an example of the required values.
    |
    | Supported Drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [ // used throught the system
            'driver' => 'local',
            'root' => storage_path('app'),
            'throw' => false,
        ],

        'imports' => [ // does not appear to be used any more
            'driver' => 'local',
            'root' => storage_path('app/imports'),
        ],

        'keys' => [ // does not appear to be used any more
            'driver' => 'local',
            'root' => env('KEYS_PATH') ? base_path(env('KEYS_PATH')) : storage_path('keys'),
        ],

        'mailtemplates' => [
            'driver' => 'local',
            'root' => env('MAILTEMPLATES_PATH') ? base_path(env('MAILTEMPLATES_PATH')) : storage_path('mailTemplates'),
        ],

        'process_templates' => [ // unit tests
            'driver' => 'local',
            'root' => env('PROCESS_TEMPLATES_PATH') ? base_path(env('PROCESS_TEMPLATES_PATH')) : database_path('processes/templates'),
        ],

        'public' => [ // used throught the system
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL') . '/storage',
            'visibility' => 'public',
            'throw' => false,
        ],

        's3' => [ // DownloadSecurityLog
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
        ],

        'profile' => [
            'driver' => 'local',
            'root' => storage_path('app/public/profile'),
            'url' => env('APP_URL') . '/storage/profile',
            'visibility' => 'public',
        ],

        'data_sources' => [
            'driver' => 'local',
            'root' => storage_path('app/public/data_sources'),
            'url' => env('APP_URL') . '/storage/data_sources',
            'visibility' => 'public',
        ],

        'settings' => [
            'driver' => 'local',
            'root' => storage_path('app/public/setting'),
            'url' => env('APP_URL') . '/storage/setting',
            'visibility' => 'public',
        ],

        'private_settings' => [ // package-auth
            'driver' => 'local',
            'root' => storage_path('app/private/settings'),
            'visibility' => 'private',
        ],

        'web_services' => [ // package-data-sources, SoapConfigBuilder.php in core
            'driver' => 'local',
            'root' => storage_path('app/private/web_services'),
            'visibility' => 'private',
        ],

        'tmp' => [ // package-webentry, package-ai
            'driver' => 'local',
            'root' => storage_path('app/public/tmp'),
            'url' => env('APP_URL') . '/storage/tmp',
            'visibility' => 'public',
        ],

        'samlidp' => [
            'driver' => 'local',
            'root' => storage_path() . '/samlidp',
        ],

        'decision_tables' => [ // package-decision-engine
            'driver' => 'local',
            'root' => storage_path('decision-tables'),
            'url' => env('APP_URL') . '/storage/decision-tables',
            'visibility' => 'private',
        ],

        'lang' => [
            'driver' => 'local',
            'root' => lang_path(),
        ],

        // Others declared in packages
        // - translations - package-translations
        // - 'filesystems.disks.install' configured on the fly

        'saved_search_advanced_configuration' => [
            'driver' => 'local',
            'root' => storage_path('saved_search_advanced_configuration'),
            'url' => env('APP_URL') . '/storage/saved_search_advanced_configuration',
            'visibility' => 'private',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Public Storage Route Allowlist
    |--------------------------------------------------------------------------
    |
    | Only these first-path segments may be served by StorageController at
    | /storage/{path}. Everything else (especially numeric media IDs used for
    | request uploads) must use authenticated download routes.
    |
    */
    'public_storage_prefixes' => [
        'profile',
        'setting',
        'tmp',
        'data_sources',
        'vendor',
    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Intentionally empty. Request uploads must not be reachable through a
    | public/storage symlink. Intentionally public files are served by
    | StorageController with the allowlist above.
    |
    */
    'links' => [],

];
