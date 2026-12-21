<?php

namespace Tests;

use ArrayAccess;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\Constraints\ArraySubset;
use Illuminate\Testing\Exceptions\InvalidArgumentException;
use PDOException;
use ProcessMaker\ImportExport\Importer;
use ProcessMaker\ImportExport\Options;
use ProcessMaker\Jobs\RefreshArtisanCaches;
use ProcessMaker\Models\Process;
use ProcessMaker\Models\User;
use ProcessMaker\Providers\AuthServiceProvider;
use Tests\TestSeeder;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected $connectionsToTransact = ['processmaker'];

    public $withPermissions = false;

    protected $seeder = TestSeeder::class;

    private static array $transactionWarnings = [];

    private static $cacheCleared = false;

    private static $currentNonTransactionalTest = null;

    private static $databaseSnapshotFile = null;

    public $dropViews = true;

    public $skipSetupMethods = ['setUpBeforeClass', 'setUpTheTestEnvironment', 'setUpTraits'];

    public $skipTearDownMethods = ['tearDownAfterClass', 'tearDownTheTestEnvironment', 'tearDownAfterClassUsingTestCase'];

    /**
     * Run additional setUps from traits.
     */
    protected function setUp(): void
    {
        $class = get_class($this);

        if (self::$currentNonTransactionalTest && self::$currentNonTransactionalTest !== $class) {
            // The last test to run was non-transactional, so we need to refresh the database
            $this->restoreDatabaseSnapshot('non-transactional-test');
            self::$currentNonTransactionalTest = null;
        }

        if ($this->connectionsToTransact() === []) {
            self::$currentNonTransactionalTest = $class;
        }

        if (!$this->populateDatabase()) {
            RefreshDatabaseState::$migrated = true;
        }

        parent::setUp();

        // Blade @vite() needs public/build/manifest.json. Feature tests assert
        // status/view only — skip resolving real Vite assets (same idea as Mix
        // not needing a full frontend build for webGet assertions).
        $this->withoutVite();

        // Clear Redis cache before running tests
        foreach (['default', 'cache', 'cache_settings'] as $connection) {
            if (env('TESTING_SETUP_TRACE')) {
                fwrite(STDERR, sprintf(
                    "\033[1;35m[SETUP]\033[0m [%s] Redis flushDb(%s) start\n",
                    date('H:i:s'),
                    $connection
                ));
            }
            Redis::connection($connection)->flushDb();
            if (env('TESTING_SETUP_TRACE')) {
                fwrite(STDERR, sprintf(
                    "\033[1;35m[SETUP]\033[0m [%s] Redis flushDb(%s) done\n",
                    date('H:i:s'),
                    $connection
                ));
            }
        }

        if (!self::$cacheCleared) {
            Artisan::call('optimize:clear');
            self::$cacheCleared = true;
        }

        $this->disableSetContentMiddleware();

        $classMethods = get_class_methods($this);
        foreach (array_diff($classMethods, $this->skipSetupMethods) as $method) {
            $imethod = strtolower($method);
            if (strpos($imethod, 'setup') === 0 && $imethod !== 'setup') {
                $this->$method();
            }
        }

        if (!self::$databaseSnapshotFile) {
            self::$databaseSnapshotFile = $this->takeDatabaseSnapshot('non-transactional-test');
        }

        if ($this->withPermissions === true) {
            $this->initializePermissions();
        }
    }

    public function initializePermissions($runSeeder = true)
    {
        if ($runSeeder) {
            //Run the permission seeder
            (new PermissionSeeder)->run();
        }

        // Reboot our AuthServiceProvider. This is necessary so that it can
        // pick up the new permissions and setup gates for each of them.
        $asp = new AuthServiceProvider(app());
        $asp->boot();
        $asp->defineGates();
    }

    /**
     * Disable middleware that calls setContent() otherwise we can't use assertViewIs()
     */
    private function disableSetContentMiddleware()
    {
        if (class_exists(\ProcessMaker\Package\SavedSearch\Http\Middleware\InjectJavascript::class)) {
            $this->withoutMiddleware(\ProcessMaker\Package\SavedSearch\Http\Middleware\InjectJavascript::class);
        }

        if (class_exists(\ProcessMaker\Package\ProductAnalytics\Http\Middleware\ProductAnalyticsMiddleware::class)) {
            $this->withoutMiddleware(\ProcessMaker\Package\ProductAnalytics\Http\Middleware\ProductAnalyticsMiddleware::class);
        }
    }

    public function setUpMockScriptRunners(): void
    {
        config()->set('script-runners.php.runner', 'MockRunner');
        config()->set('script-runners.lua.runner', 'MockRunner');
        config()->set('script-runners.php-nayra.runner', 'MockRunner');
    }

    /**
     * Run additional tearDowns from traits.
     *
     * Trait tearDown* hooks (e.g. Collections tearDownUsers) must run while the
     * app and DB connections are still alive. Laravel 13.45+ disconnects every
     * connection in tearDownTheTestEnvironment() before flush; running those
     * hooks after parent::tearDown() forces a reconnect against a flushed
     * container, which resolves "config" to the Config facade and errors with
     * "Cannot use object of type Illuminate\Support\Facades\Config as array".
     */
    protected function tearDown(): void
    {
        $classMethods = get_class_methods($this);
        foreach (array_diff($classMethods, $this->skipTearDownMethods) as $method) {
            $imethod = strtolower($method);
            if (strpos($imethod, 'teardown') === 0 && $imethod !== 'teardown') {
                $this->$method();
            }
        }

        parent::tearDown();
    }

    protected function withPersonalAccessClient()
    {
        $clients = app()->make('Laravel\Passport\ClientRepository');
        try {
            $clients->personalAccessClient('users');
        } catch (\RuntimeException $e) {
            Artisan::call('passport:install --no-interaction');
        }
    }

    /**
     * Create a process from a BPMN file and additional process data in PHP.
     *
     * @param string bpmnFile The `bpmnFile` parameter is a string that represents the path of a BPMN file located in the
     * `tests/Fixtures/` directory.
     * @param array attributes The `attributes` parameter is an array that allows you to pass additional data when
     * creating a process from BPMN. By merging this data with the default data obtained from the BPMN file.
     *
     * @return The function `createProcessFromBPMN` is returning a new instance of the `Process` model that is created
     * using the `factory()` method.
     */
    protected function createProcessFromBPMN(string $bpmnFile, array $attributes = []): Process
    {
        $data = [
            'bpmn' => file_get_contents(base_path($bpmnFile)),
        ];

        return Process::factory()->create(array_merge($data, $attributes));
    }

    /**
     * Creates a Process instance from a JSON file.
     *
     * This method reads the specified JSON file, merges the provided attributes,
     * and creates a new Process instance.
     *
     * @param string $jsonFile The path to the JSON file containing the process definition.
     * @param array $attributes Additional attributes to merge into the process definition.
     * @return Process The created Process instance.
     */
    protected function createProcessFromJSON(string $jsonFile, array $attributes = []): Process
    {
        $payload = json_decode(file_get_contents($jsonFile), true);
        $options = new Options([]);
        $importer = new Importer($payload, $options);
        $importer->previewImport();
        $manifest = $importer->doImport();
        $processId = $manifest[$payload['root']]->log['newId'];
        $process = Process::find($processId);
        $process->update($attributes);

        return $process;
    }

    // Copied from Illuminate/Testing/Assert.php
    public function assertArraySubset($subset, $array, bool $checkForIdentity = false, string $msg = ''): void
    {
        if (!(is_array($subset) || $subset instanceof ArrayAccess)) {
            throw InvalidArgumentException::create(1, 'array or ArrayAccess');
        }

        if (!(is_array($array) || $array instanceof ArrayAccess)) {
            throw InvalidArgumentException::create(2, 'array or ArrayAccess');
        }

        $constraint = new ArraySubset($subset, $checkForIdentity);

        $this->assertThat($array, $constraint, $msg);
    }

    private function populateDatabase() : bool
    {
        return (bool) env('POPULATE_DATABASE', true);
    }

    public function takeDatabaseSnapshot($id = null)
    {
        if (!$this->populateDatabase()) {
            return;
        }

        $filename = 'snapshot_' . $id . '.db';

        $snapshotFile = base_path($filename);
        // The snapshot is taken while the test transaction is already open (and may have uncommitted
        // writes from the setUp* hooks). A plain dump runs LOCK TABLES ... READ, which waits forever
        // for that transaction while this process waits for the dump: a deadlock. Use a consistent
        // InnoDB read view instead so the dump never blocks on locks.
        $command = $this->getDumpCommand() . '--single-transaction --skip-lock-tables ' . $this->mysqlConnectionString();
        $command .= ' ' . env('DB_DATABASE') . ' > ' . $snapshotFile;
        exec($command, $output, $return);
        if ($return !== 0) {
            dd("Failed to take database snapshot: $command");
        }

        return $id;
    }

    public function restoreDatabaseSnapshot($id)
    {
        $filename = 'snapshot_' . $id . '.db';

        if (!$this->populateDatabase()) {
            return;
        }

        if (!file_exists(base_path($filename))) {
            throw new \Exception("Database snapshot not found: $filename");
        }
        $command = $this->getMysqlCommand() . $this->mysqlConnectionString();
        $command .= ' ' . env('DB_DATABASE') . ' < ' . base_path($filename);
        if (system($command) === false) {
            dd("Failed to restore database from snapshot: $command");
        }
    }

    private function mysqlConnectionString()
    {
        $user = env('DB_USERNAME');
        $password = env('DB_PASSWORD');
        $host = env('DB_HOSTNAME');
        $port = env('DB_PORT');

        $command = '-u ' . $user;
        if (!empty($password)) {
            $command .= ' -p\'' . $password . '\'';
        }
        if (!empty($host)) {
            $command .= ' -h ' . $host;
        }
        if (!empty($port)) {
            $command .= ' -P ' . $port;
        }

        return $command;
    }

    private function getDumpCommand()
    {
        // Check if mariadb-dump is available (common in Alpine environments)
        $result = \Illuminate\Support\Facades\Process::run('command -v mariadb-dump');

        if ($result->successful()) {
            return 'mariadb-dump ';
        }

        // Fall back to mysqldump
        return 'mysqldump ';
    }

    private function getMysqlCommand()
    {
        // Check if mariadb client is available (common in Alpine environments)
        $result = \Illuminate\Support\Facades\Process::run('command -v mariadb');

        if ($result->successful()) {
            return 'mariadb ';
        }

        // Fall back to mysql
        return 'mysql ';
    }
}
