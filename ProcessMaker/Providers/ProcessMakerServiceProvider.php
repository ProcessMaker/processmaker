<?php

namespace ProcessMaker\Providers;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Listener;
use Illuminate\Support\Arr;
use Illuminate\Support\Env;
use Illuminate\Support\Facades;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\SystemProcessCounter;
use Laravel\Horizon\WorkerCommandString;
use Laravel\Octane\Events\RequestTerminated;
use Laravel\Passport\Client as PassportClient;
use Lavary\Menu\Menu;
use OpenApi\Analysers\AttributeAnnotationFactory;
use OpenApi\Analysers\DocBlockAnnotationFactory;
use OpenApi\Analysers\ReflectionAnalyser;
use ProcessMaker\Cache\Settings\SettingCacheManager;
use ProcessMaker\Cache\Settings\SettingMemoryCache;
use ProcessMaker\Console\Commands\HorizonListen;
use ProcessMaker\Console\Migration\ExtendedMigrateCommand;
use ProcessMaker\Contracts\ConditionalRedirectServiceInterface;
use ProcessMaker\Events\ActivityAssigned;
use ProcessMaker\Events\ScreenBuilderStarting;
use ProcessMaker\Events\TenantResolved;
use ProcessMaker\Exception\MultitenancyAccessedLandlord;
use ProcessMaker\Exception\MultitenancyNoTenantFound;
use ProcessMaker\Helpers\PmHash;
use ProcessMaker\Http\Middleware\Etag\HandleEtag;
use ProcessMaker\ImportExport\Extension;
use ProcessMaker\ImportExport\SignalHelper;
use ProcessMaker\Jobs\SmartInbox;
use ProcessMaker\LicensedPackageManifest;
use ProcessMaker\Managers;
use ProcessMaker\Managers\MenuManager;
use ProcessMaker\Managers\ScreenCompiledManager;
use ProcessMaker\Models;
use ProcessMaker\Multitenancy\Tenant;
use ProcessMaker\Observers;
use ProcessMaker\Octane\ResetRequestState;
use ProcessMaker\PolicyExtension;
use ProcessMaker\Providers\PermissionServiceProvider;
use ProcessMaker\Repositories\SettingsConfigRepository;
use ProcessMaker\Services\ConditionalRedirectService;
use ProcessMaker\Services\SmartExtractConfiguration;
use RuntimeException;
use Spatie\Multitenancy\Events\MadeTenantCurrentEvent;
use Spatie\Multitenancy\Events\TenantNotFoundForRequestEvent;
use Spatie\Multitenancy\TenantCollection;

/**
 * Provide our ProcessMaker specific services.
 */
class ProcessMakerServiceProvider extends ServiceProvider
{
    // Track the start time for service providers boot
    private static $bootStart;

    // Track the boot time for service providers
    private static $bootTime;

    // Track the boot time for each package
    private static $packageBootTiming = [];

    // Track the query time for each request
    private static $queryTime = 0;

    // Track the landlord values for multitenancy
    private static $landlordValues = null;

    public function boot(): void
    {
        // Track the start time for service providers boot
        self::$bootStart = microtime(true);

        // Vite hot file must not be public/hot — that file is reserved for Mix HMR
        // and would make mix('js/...') URLs point at the Vite dev server (404).
        Vite::useHotFile(storage_path('vite.hot'));

        // Set the current tenant
        $this->setCurrentTenantForConsoleCommands();

        $this->app->singleton(Menu::class, function ($app) {
            return new MenuManager();
        });

        static::bootObservers();

        static::extendValidators();

        static::extendDrivers();

        static::forceHttps();

        $this->setupFactories();

        parent::boot();

        Route::pushMiddlewareToGroup('api', HandleEtag::class);

        $this->checkConfigCache();

        // Register Octane listeners if Octane is enabled
        $this->registerOctaneListeners();

        // Re-check settings L1 epoch at the start of each queued job
        $this->registerSettingsCacheJobListeners();

        // Hook after service providers boot
        self::$bootTime = (microtime(true) - self::$bootStart) * 1000; // Convert to milliseconds
    }

    public function register(): void
    {
        if (config('app.server_timing.enabled')) {
            // Listen to query events and accumulate query execution time
            DB::listen(function ($query) {
                self::$queryTime += $query->time;
            });
        }

        // Register our permission services
        $this->app->register(PermissionServiceProvider::class);

        $this->app->scoped(SmartExtractConfiguration::class);

        $this->app->singleton(Managers\PackageManager::class, function () {
            return new Managers\PackageManager();
        });

        $this->app->singleton(Managers\LoginManager::class, function () {
            return new Managers\LoginManager();
        });

        /*
         * Maps our Index Manager as a singleton. The Index Manager is used
         * to manage customizations to the search indexer.
         */
        $this->app->singleton(Managers\IndexManager::class, function () {
            return new Managers\IndexManager();
        });

        $this->app->make(Managers\IndexManager::class)
                  ->add('Requests', Models\ProcessRequest::class);

        $this->app->make(Managers\IndexManager::class)
                  ->add('Tasks', Models\ProcessRequestToken::class);

        /*
         * Maps our Modeler Manager as a singleton. The Modeler Manager is used
         * to manage customizations to the Process Modeler.
         */
        $this->app->singleton(Managers\ModelerManager::class, function ($app) {
            return new Managers\ModelerManager();
        });

        /*
         * Maps our Screen Builder Manager as a singleton. The Screen Builder Manager is used
         * to manage customizations to the Screen Builder.
         */
        $this->app->singleton(Managers\ScreenBuilderManager::class, function ($app) {
            return new Managers\ScreenBuilderManager();
        });

        /*
         * Maps our Script Builder Manager as a singleton. The Script builder Manager is used
         * to manage customizations to the Process Script Builder.
         */
        $this->app->singleton(Managers\ScriptBuilderManager::class, function ($app) {
            return new Managers\ScriptBuilderManager();
        });

        $this->app->singleton(PmHash::class, function () {
            return new PmHash();
        });

        $this->app->singleton(Models\RequestDevice::class, function () {
            return new Models\RequestDevice();
        });

        /*
         * Maps our Docker Manager as a singleton. The Docker Manager is used
         * to manage docker execution over the application.
         */
        $this->app->singleton(Managers\DockerManager::class, function ($app) {
            return new Managers\DockerManager();
        });

        $this->app->singleton(Managers\GlobalScriptsManager::class, function ($app) {
            return new Managers\GlobalScriptsManager();
        });

        $this->app->singleton(Models\AnonymousUser::class, function ($app) {
            return Models\AnonymousUser::where('username', '=', Models\AnonymousUser::ANONYMOUS_USERNAME)
                                       ->firstOrFail();
        });

        $this->app->singleton(PolicyExtension::class, function ($app) {
            return new PolicyExtension();
        });

        // Define the Import/Export Extension object as a singleton
        $this->app->singleton(Extension::class);

        // Define the SignalHelper object as a singleton
        $this->app->singleton(SignalHelper::class);

        // Register app-level events
        static::registerEvents();

        // Miscellaneous vendor customization
        static::configureVendors();

        $this->app->singleton(PackageManifest::class, fn () => new LicensedPackageManifest(
            new Filesystem, $this->app->basePath(), $this->app->getCachedPackagesPath()
        ));

        $this->app->extend(MigrateCommand::class, function () {
            return new ExtendedMigrateCommand(
                app('migrator'),
                app('events')
            );
        });

        // Register the compiled screen service
        $this->app->singleton('compiledscreen', function ($app) {
            return new ScreenCompiledManager();
        });

        $this->app->singleton('setting.cache', function ($app) {
            if ($app['config']->get('cache.stores.cache_settings')) {
                return new SettingCacheManager($app->make('cache'));
            } else {
                throw new RuntimeException('Cache configuration is missing.');
            }
        });

        $this->app->extend('config', function ($originalConfig) {
            return new SettingsConfigRepository($originalConfig->all());
        });

        $this->app->singleton('currentTenant', function () {
            return null;
        });

        $this->app->instance('tenant-resolved', false);

        /**
         * Conditional Redirect Service
         * This service is used to evaluate the conditional redirect property of a process request token.
         */
        $this->app->bind(ConditionalRedirectServiceInterface::class, ConditionalRedirectService::class);
    }

    /**
     * Register app-level events.
     */
    protected static function registerEvents(): void
    {
        // Listen to the events for our core screen
        // types and add our javascript
        Event::listen(ScreenBuilderStarting::class, function ($event) {
            // Add any extensions to form builder
            // and renderer from packages
            $event->manager->addPackageScripts($event->type);

            switch ($event->type) {
                case 'FORM':
                    $event->manager->addScript(mix('js/processes/screen-builder/typeForm.js'));

                    break;

                case 'DISPLAY':
                    $event->manager->addScript(mix('js/processes/screen-builder/typeDisplay.js'));

                    break;
            }
        });

        // Log Notifications
        Event::listen(NotificationSent::class, function ($event) {
            $id = $event->notifiable->id;
            $notifiable = get_class($event->notifiable);
            $notification = get_class($event->notification);

            Log::debug("Sent Notification to {$notifiable} #{$id}: {$notification}");
        });

        // Log Broadcasts (messages sent to laravel-echo-server and redis)
        Event::listen(BroadcastNotificationCreated::class, function ($event) {
            $channels = implode(', ', $event->broadcastOn());

            Log::debug('Broadcasting Notification ' . $event->broadcastType() . 'on channel(s) ' . $channels);
        });

        // Fire job when task is assigned to a user
        Event::listen(ActivityAssigned::class, function ($event) {
            $task_id = $event->getProcessRequestToken()->id;
            // Dispatch the SmartInbox job with the processRequestToken as parameter
            SmartInbox::dispatch($task_id);
        });

        Event::listen(MadeTenantCurrentEvent::class, function ($event) {
            event(new TenantResolved($event->tenant));
        });

        Event::listen(TenantNotFoundForRequestEvent::class, function ($event) {
            if (config('app.multitenancy') === false || self::actuallyRunningInConsole()) {
                // This is expected if multitenancy is disabled.
                // Artisan commands such as route:cache are sometimes run with
                // APP_RUNNING_IN_CONSOLE=false so package boot logic that skips
                // console mode still runs. Those commands still trigger this
                // event, and we must not abort them.

                // Call the TenantResolved event with null to continue loading the app.
                event(new TenantResolved(null));
            } else {
                // Multitenancy is enabled, but no tenant was found.
                // Check if we are attempting to access the landlord directly (by comparing app.url)
                // If so, show thelandlord landing page.
                $requestHost = $event->request->getHost();
                $appHost = parse_url(config('app.url'), PHP_URL_HOST);
                if ($appHost === $requestHost) {
                    throw new MultitenancyAccessedLandlord();
                }

                // Otherwise, show a 404 page.
                throw new MultitenancyNoTenantFound();
            }
        });

        Event::listen(function (CommandStarting $event) {
            if ($event->command === 'l5-swagger:generate') {
                // Set the analyser to use the legacy DocBlockAnnotationFactory. This must
                // be set here because this config value is not serializable and cannot be cached.
                config(['l5-swagger.defaults.scanOptions.analyser' => new ReflectionAnalyser([
                    new AttributeAnnotationFactory(),
                    new DocBlockAnnotationFactory(),
                ])]);
            }
        });
    }

    /**
     * Bind and boot model observers.
     */
    protected static function bootObservers(): void
    {
        Models\User::observe(Observers\UserObserver::class);

        Models\Setting::observe(Observers\SettingObserver::class);

        Models\Process::observe(Observers\ProcessObserver::class);

        Models\ProcessRequest::observe(Observers\ProcessRequestObserver::class);

        Models\ProcessRequestToken::observe(Observers\ProcessRequestTokenObserver::class);

        Models\ProcessCollaboration::observe(Observers\ProcessCollaborationObserver::class);

        // Due to this change https://github.com/laravel/passport/blob/ea020190123953426a439f0267c6cfa478f6e6e7/src/Guards/TokenGuard.php#L146
        // user ID is now required for bearer tokens clients. Any user will work here, the token itself
        // is what's associated with the real user. For now, we'll use the first administrator user.
        PassportClient::creating(function (PassportClient $client): void {
            if (!$client->personal_access_client || $client->user_id !== null) {
                return;
            }

            $adminUserId = Models\User::query()
                ->where('is_administrator', true)
                ->orderBy('id')
                ->value('id');

            if ($adminUserId !== null) {
                $client->user_id = $adminUserId;
            }
        });
    }

    /**
     * Register and extend existing validators.
     */
    protected static function extendValidators(): void
    {
        // Laravy Menu
        Facades\Blade::directive('lavaryMenuJson', function ($menu) {
            return "<?php echo htmlentities(lavaryMenuJson({$menu}), ENT_QUOTES); ?>";
        });

        // Custom validator for process, scripts, etc.
        // names (just alphanumeric, space, apostrophe
        // or dash characters)
        Facades\Validator::extend('alpha_spaces', function ($attr, $val) {
            return preg_match('/^[\pL\s\-\_\d\.\']+$/u', $val);
        });

        // Custom validator for variable names. Eg: correct var
        // names _myvar, myvar, myvar1, _myvar1. Eg: incorrect
        // variable names 1_myvar, 1myvar, myvar a
        Facades\Validator::extend('valid_variable', function ($attr, $val) {
            $key = explode('.', $attr)[1];

            return preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key);
        });
    }

    /**
     * Setup/configure various vendor services.
     */
    protected static function configureVendors(): void
    {
        // Allow user to view horizon queue dashboard
        Horizon::auth(function ($request) {
            return Facades\Auth::user() instanceof Models\User;
        });
    }

    private function setupFactories(): void
    {
        Factory::guessFactoryNamesUsing(function (string $modelName) {
            $factoryFinder = [
                [
                    '/ProcessMaker\\\\Plugins\\\\(.*?)\\\\Models\\\\(.*)/',
                    fn ($package, $baseName) => 'Database\\Factories\\ProcessMaker\\Plugins\\' . $package . '\\' . $baseName . 'Factory',
                ],
                [
                    '/ProcessMaker\\\\Packages\\\\Connectors\\\\(.*?)\\\\Models\\\\(.*)/',
                    fn ($package, $baseName) => 'Database\\Factories\\ProcessMaker\\Plugins\\' . $package . '\\' . $baseName . 'Factory',
                ],
                [
                    '/ProcessMaker\\\\Package\\\\(.*?)\\\\Models\\\\(.*)/',
                    fn ($package, $baseName) => 'Database\\Factories\\ProcessMaker\\Package\\' . $package . '\\' . $baseName . 'Factory',
                ],
                [
                    '/ProcessMaker\\\\Models\\\\(.*)/',
                    fn ($baseName) => 'Database\\Factories\\ProcessMaker\\Models\\' . $baseName . 'Factory',
                ],
            ];

            $factory = null;
            foreach ($factoryFinder as $matcher) {
                if (preg_match($matcher[0], $modelName, $match)) {
                    $factory = $matcher[1]($match[1], $match[2] ?? null);
                    break;
                }
            }

            return $factory;
        });

        Factory::guessModelNamesUsing(function ($factory) {
            $modelFinder = [
                [
                    '/Database\\\\Factories\\\\ProcessMaker\\\\Plugins\\\\(.*?)\\\\(.*)Factory/',
                    function ($package, $baseName) {
                        $model = 'ProcessMaker\\Plugins\\' . $package . '\\Models\\' . $baseName;
                        if (class_exists($model)) {
                            return $model;
                        } else {
                            return 'ProcessMaker\\Packages\\Connectors\\' . $package . '\\Models\\' . $baseName;
                        }
                    },
                ],
                [
                    '/Database\\\\Factories\\\\ProcessMaker\\\\Package\\\\(.*?)\\\\(.*)Factory/',
                    fn ($package, $baseName) => 'ProcessMaker\\Package\\' . $package . '\\Models\\' . $baseName,
                ],
                [
                    '/Database\\\\Factories\\\\(.*)Factory/',
                    fn ($match) => $match,
                ],
            ];

            $model = null;
            foreach ($modelFinder as $matcher) {
                if (preg_match($matcher[0], get_class($factory), $match)) {
                    $model = $matcher[1]($match[1], $match[2] ?? null);
                    break;
                }
            }

            return $model;
        });
    }

    protected static function extendDrivers(): void
    {
        Facades\Hash::extend('pm', function () {
            return resolve(PmHash::class);
        });
    }

    /**
     * Force HTTPS schema if configured to do so.
     */
    public static function forceHttps(): void
    {
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }
    }

    /**
     * Get the boot time for service providers.
     *
     * @return float|null
     */
    public static function getBootTime(): ?float
    {
        return self::$bootTime;
    }

    /**
     * Reset per-request query timing metrics.
     */
    public static function beginRequestTiming(): void
    {
        self::$queryTime = 0;
    }

    /**
     * Get the query time for the request.
     *
     * @return float
     */
    public static function getQueryTime(): float
    {
        return self::$queryTime;
    }

    /**
     * Set the boot time for service providers.
     *
     * @param string $package
     * @param float $time
     */
    public static function setPackageBootStart(string $package, float $time): void
    {
        if ($time < 0) {
            Log::info("Server Timing: Invalid boot time for package: {$package}, time: {$time}");

            $time = 0;
        }

        self::$packageBootTiming[$package] = [
            'start' => $time,
            'end' => null,
        ];
    }

    /**
     * Set the boot time for service providers.
     *
     *
     * @param float $time
     */
    public static function setPackageBootedTime(string $package, $time): void
    {
        if (!isset(self::$packageBootTiming[$package]) || $time < 0) {
            Log::info("Server Timing: Invalid booted time for package: {$package}, time: {$time}");

            return;
        }

        self::$packageBootTiming[$package]['end'] = $time;
    }

    /**
     * Get the boot time for service providers.
     *
     * @return array
     */
    public static function getPackageBootTiming(): array
    {
        return self::$packageBootTiming;
    }

    /**
     * Reset per-request static state between Octane requests.
     *
     * Octane workers stay alive across requests, so static properties must be
     * cleared to avoid leaking data from one request into the next. Singletons
     * holding mutable state are handled by the 'flush' list in config/octane.php,
     * which Octane applies on its own.
     */
    private function registerOctaneListeners(): void
    {
        if (!class_exists(RequestTerminated::class)) {
            return;
        }

        Event::listen(RequestTerminated::class, ResetRequestState::class);
    }

    /**
     * Reset settings L1 epoch sync scope at the start of each queued job so
     * Horizon/queue:work workers re-check Redis instead of serving a sticky map.
     */
    private function registerSettingsCacheJobListeners(): void
    {
        Queue::before(function () {
            SettingMemoryCache::beginRequest();
        });
    }

    /**
     * Find the tenant based on the environment variable
     */
    private function setCurrentTenantForConsoleCommands(): void
    {
        // See ProcessMaker\Multitenancy\TenantFinder::findForRequest() for disguised console commands (APP_RUNNING_IN_CONSOLE=false)
        // We need to do this in 2 places because laravel-multitenancy skips the tenant finder when running in console
        if (!app()->runningInConsole()) {
            return;
        }

        if (config('app.multitenancy') === false) {
            event(new TenantResolved(null));

            return;
        }

        if ($tenant = Tenant::fromBootstrapper()) {
            $tenant->makeCurrent();

            return;
        }

        $tenantId = Env::get('TENANT');
        if (!$tenantId) {
            event(new TenantResolved(null));

            return;
        }

        $tenant = Tenant::findOrFail($tenantId);
        $tenant->makeCurrent();
    }

    /**
     * Check if we are actually running in a console command.
     *
     * Octane sets APP_RUNNING_IN_CONSOLE=false so HTTP boot matches php-fpm,
     * including package routes that register only when not in console. RoadRunner
     * and Swoole still execute that HTTP worker under the CLI SAPI, so SAPI
     * alone cannot tell Octane HTTP apart from artisan.
     *
     * We also run artisan commands such as route:cache with
     * APP_RUNNING_IN_CONSOLE=false for the same route-registration reason.
     * Those stay classified as console because they are CLI and not Octane.
     *
     * @return bool
     */
    private static function actuallyRunningInConsole(): bool
    {
        if (self::runningInsideOctane()) {
            return false;
        }

        return PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';
    }

    /**
     * Whether this process is an Octane HTTP worker.
     */
    private static function runningInsideOctane(): bool
    {
        $flag = $_SERVER['LARAVEL_OCTANE'] ?? $_ENV['LARAVEL_OCTANE'] ?? getenv('LARAVEL_OCTANE');

        return (string) $flag === '1';
    }

    /**
     * Ensure that config:cache is not run for tenant instances.
     */
    private function checkConfigCache(): void
    {
        // Only if app is running in console
        if (!app()->runningInConsole()) {
            return;
        }

        // Safety check to prevent config:cache from being run for tenant instances.
        if (config('app.multitenancy') && app('currentTenant')) {
            Artisan::command('config:cache', function () {
                throw new \Exception('Cannot cache config for tenant instance. Must be run from landlord instance.');
            });
        }
    }
}
