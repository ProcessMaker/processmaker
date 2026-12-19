<?php

use Laravel\Octane\Contracts\OperationTerminated;
use Laravel\Octane\Events\RequestHandled;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\RequestTerminated;
use Laravel\Octane\Events\TaskReceived;
use Laravel\Octane\Events\TaskTerminated;
use Laravel\Octane\Events\TickReceived;
use Laravel\Octane\Events\TickTerminated;
use Laravel\Octane\Events\WorkerErrorOccurred;
use Laravel\Octane\Events\WorkerStarting;
use Laravel\Octane\Events\WorkerStopping;
use Laravel\Octane\Listeners\CloseMonologHandlers;
use Laravel\Octane\Listeners\CollectGarbage;
use Laravel\Octane\Listeners\DisconnectFromDatabases;
use Laravel\Octane\Listeners\EnsureUploadedFilesAreValid;
use Laravel\Octane\Listeners\EnsureUploadedFilesCanBeMoved;
use Laravel\Octane\Listeners\FlushOnce;
use Laravel\Octane\Listeners\FlushTemporaryContainerInstances;
use Laravel\Octane\Listeners\FlushUploadedFiles;
use Laravel\Octane\Listeners\ReportException;
use Laravel\Octane\Listeners\StopWorkerIfNecessary;
use Laravel\Octane\Octane;
use ProcessMaker\Models\AnonymousUser;

$multitenancyEnabled = filter_var(env('MULTITENANCY', false), FILTER_VALIDATE_BOOL);

return [

    /*
    |--------------------------------------------------------------------------
    | Octane Server
    |--------------------------------------------------------------------------
    |
    | This value determines the default "server" that will be used by Octane
    | when starting, restarting, or stopping your server via the CLI. You
    | are free to change this to the supported server of your choosing.
    |
    | Supported: "roadrunner", "swoole", "frankenphp"
    |
    */

    'server' => env('OCTANE_SERVER', 'frankenphp'),

    /*
    |--------------------------------------------------------------------------
    | Force HTTPS
    |--------------------------------------------------------------------------
    |
    | When this configuration value is set to "true", Octane will inform the
    | framework that all absolute links must be generated using the HTTPS
    | protocol. Otherwise your links may be generated using plain HTTP.
    |
    */

    'https' => env('OCTANE_HTTPS', false),

    /*
    |--------------------------------------------------------------------------
    | Octane Listeners
    |--------------------------------------------------------------------------
    |
    | All of the event listeners for Octane's events are defined below. These
    | listeners are responsible for resetting your application's state for
    | the next request. You may even add your own listeners to the list.
    |
    */

    'listeners' => [
        WorkerStarting::class => [
            EnsureUploadedFilesAreValid::class,
            EnsureUploadedFilesCanBeMoved::class,
        ],

        RequestReceived::class => [
            ...Octane::prepareApplicationForNextOperation(),
            ...Octane::prepareApplicationForNextRequest(),
            //
        ],

        RequestHandled::class => [
            //
        ],

        RequestTerminated::class => [
            // FlushUploadedFiles::class,
        ],

        TaskReceived::class => [
            ...Octane::prepareApplicationForNextOperation(),
            //
        ],

        TaskTerminated::class => [
            //
        ],

        TickReceived::class => [
            ...Octane::prepareApplicationForNextOperation(),
            //
        ],

        TickTerminated::class => [
            //
        ],

        OperationTerminated::class => [
            FlushOnce::class,
            FlushTemporaryContainerInstances::class,
            // DisconnectFromDatabases::class,
            // CollectGarbage::class,
        ],

        WorkerErrorOccurred::class => [
            ReportException::class,
            StopWorkerIfNecessary::class,
        ],

        WorkerStopping::class => [
            CloseMonologHandlers::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Warm / Flush Bindings
    |--------------------------------------------------------------------------
    |
    | The bindings listed below will either be pre-warmed when a worker boots
    | or they will be flushed before every new request. Flushing a binding
    | will force the container to resolve that binding again when asked.
    |
    */

    'warm' => [
        ...Octane::defaultServicesToWarm(),
        // AnonymousUser is tenant-scoped; warming it at worker boot queries the
        // default connection before any tenant is resolved (breaks multitenancy).
        ...($multitenancyEnabled ? [] : [
            AnonymousUser::class,
        ]),
        ProcessMaker\ImportExport\Extension::class,
        ProcessMaker\ImportExport\SignalHelper::class,
        ProcessMaker\Managers\MenuManager::class,
        ProcessMaker\Managers\PackageManager::class,
        ProcessMaker\Managers\IndexManager::class,
        ProcessMaker\Managers\ScreenBuilderManager::class,
        ProcessMaker\Managers\ScriptBuilderManager::class,
        ProcessMaker\Managers\DockerManager::class,
        ProcessMaker\Managers\GlobalScriptsManager::class,
        ProcessMaker\Helpers\PmHash::class,
        ProcessMaker\Models\RequestDevice::class,
        ProcessMaker\PolicyExtension::class,
        Illuminate\Foundation\PackageManifest::class,
        'compiledscreen',
        'setting.cache',
        'currentTenant',
    ],

    'flush' => [
        // Services with mutable state that must be recreated per request
        ProcessMaker\Managers\LoginManager::class,
        ProcessMaker\Managers\ModelerManager::class,
        ProcessMaker\Managers\ScreenBuilderManager::class,
        Lavary\Menu\Menu::class,
        ...($multitenancyEnabled ? [
            AnonymousUser::class,
        ] : []),
    ],

    /*
    |--------------------------------------------------------------------------
    | Octane Swoole Tables
    |--------------------------------------------------------------------------
    |
    | While using Swoole, you may define additional tables as required by the
    | application. These tables can be used to store data that needs to be
    | quickly accessed by other workers on the particular Swoole server.
    |
    */

    'tables' => [
        'example:1000' => [
            'name' => 'string:1000',
            'votes' => 'int',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Octane Swoole Cache Table
    |--------------------------------------------------------------------------
    |
    | While using Swoole, you may leverage the Octane cache, which is powered
    | by a Swoole table. You may set the maximum number of rows as well as
    | the number of bytes per row using the configuration options below.
    |
    */

    'cache' => [
        'rows' => 1000,
        'bytes' => 10000,
    ],

    /*
    |--------------------------------------------------------------------------
    | File Watching
    |--------------------------------------------------------------------------
    |
    | The following list of files and directories will be watched when using
    | the --watch option offered by Octane. If any of the directories and
    | files are changed, Octane will automatically reload your workers.
    |
    */

    'watch' => [
        'app',
        'bootstrap',
        'config/**/*.php',
        'database/**/*.php',
        'public/**/*.php',
        'resources/**/*.php',
        'routes',
        'composer.lock',
        '.env',
    ],

    /*
    |--------------------------------------------------------------------------
    | Garbage Collection Threshold
    |--------------------------------------------------------------------------
    |
    | When executing long-lived PHP scripts such as Octane, memory can build
    | up before being cleared by PHP. You can force Octane to run garbage
    | collection if your application consumes this amount of megabytes.
    |
    */

    'garbage' => 50,

    /*
    |--------------------------------------------------------------------------
    | Maximum Execution Time
    |--------------------------------------------------------------------------
    |
    | The following setting configures the maximum execution time for requests
    | being handled by Octane. You may set this value to 0 to indicate that
    | there isn't a specific time limit on Octane request execution time.
    |
    */

    'max_execution_time' => env('OCTANE_MAX_EXECUTION_TIME', 90),

    /*
    |--------------------------------------------------------------------------
    | FrankenPHP / Caddy
    |--------------------------------------------------------------------------
    |
    | Extra env vars for the FrankenPHP process. Start Octane with
    | `--caddyfile=Caddyfile` so php_ini settings are applied.
    | PHPRC / PHP_INI does not change FrankenPHP worker memory (stays 128M).
    |
    */

    'caddy' => [
        'env' => [
            'OCTANE_MEMORY_LIMIT' => env('OCTANE_MEMORY_LIMIT', '512M'),
            'OCTANE_MAX_EXECUTION_TIME' => env('OCTANE_MAX_EXECUTION_TIME', 90),
            'OCTANE_POST_MAX_SIZE' => env('OCTANE_POST_MAX_SIZE', '200M'),
            'OCTANE_UPLOAD_MAX_FILESIZE' => env('OCTANE_UPLOAD_MAX_FILESIZE', '200M'),
            'OCTANE_MAX_INPUT_VARS' => env('OCTANE_MAX_INPUT_VARS', 9000),
            'OCTANE_MAX_INPUT_TIME' => env('OCTANE_MAX_INPUT_TIME', 90),
        ],
    ],
    'health' => [
        'host' => env('OCTANE_HEALTH_HOST', '127.0.0.1'),
        'port' => (int) env('OCTANE_HEALTH_PORT', 8001),
        'endpoint' => env('OCTANE_HEALTH_ENDPOINT', '/health/live'),
        'timeout' => (float) env('OCTANE_HEALTH_TIMEOUT', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | RoadRunner
    |--------------------------------------------------------------------------
    |
    | Custom worker script that forks around each request handle() so tenant
    | class loads / bindings cannot pollute the parent worker process.
    |
    */

    'roadrunner' => [
        'command' => env('OCTANE_ROADRUNNER_COMMAND', 'bin/roadrunner-worker'),
    ],

];
