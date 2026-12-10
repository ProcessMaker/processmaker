<?php

namespace Tests\Managers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use ProcessMaker\Events\PluginLog;
use ProcessMaker\Managers\PluginManager;
use ProcessMaker\Services\PluginRuntimeReload;
use ProcessMaker\Services\PluginRuntimeSupervisorRestart;
use RuntimeException;
use Tests\TestCase;

class PluginManagerTest extends TestCase
{
    private $pluginsDir;

    private $tempPluginDir;

    private $runtimeReload;

    private $supervisorRestart;

    public function setUpTestPluginManager()
    {
        $this->pluginsDir = storage_path('plugins');
        if (!is_dir($this->pluginsDir)) {
            mkdir($this->pluginsDir, 0755, true);
        }

        config([
            'plugin_manager.supervisorctl_bin' => 'supervisorctl',
            'plugin_manager.supervisorctl_config' => null,
            'plugin_manager.supervisor_restart_target' => 'all',
            'plugin_manager.allow_local_install_path' => true,
        ]);

        $this->runtimeReload = Mockery::spy(PluginRuntimeReload::class);
        app()->instance(PluginRuntimeReload::class, $this->runtimeReload);

        $this->supervisorRestart = Mockery::spy(PluginRuntimeSupervisorRestart::class);
        $this->supervisorRestart->shouldReceive('recycleLocalRuntime')->byDefault()->andReturn(false);
        app()->instance(PluginRuntimeSupervisorRestart::class, $this->supervisorRestart);
    }

    protected function tearDown(): void
    {
        $this->tearDownTestPluginManager();

        parent::tearDown();
    }

    public function tearDownTestPluginManager()
    {
        if (!$this->pluginsDir) {
            return;
        }

        foreach (array_merge($this->temporaryPluginDirs(), $this->leftoverToggleDirs()) as $dir) {
            if (is_link($dir)) {
                unlink($dir);
                continue;
            }

            if (is_dir($dir) && realpath($dir) !== realpath($this->pluginsDir)) {
                $this->deleteDirectory($dir);
            }
        }
    }

    /**
     * Toggle renames the folder by adding or removing a leading underscore.
     * Remove whichever path is left.
     *
     * @return list<string>
     */
    private function temporaryPluginDirs(): array
    {
        if (!$this->tempPluginDir || realpath((string) $this->tempPluginDir) === realpath($this->pluginsDir)) {
            return [
                $this->pluginsDir . '/plugin-one',
                $this->pluginsDir . '/plugin-two',
                $this->pluginsDir . '/valid-plugin',
                $this->pluginsDir . '/_hidden-plugin',
                $this->pluginsDir . '/clone-origin-test',
            ];
        }

        $base = basename($this->tempPluginDir);
        $parent = dirname($this->tempPluginDir);
        $toggled = str_starts_with($base, '_')
            ? $parent . '/' . substr($base, 1)
            : $parent . '/_' . $base;

        return [$this->tempPluginDir, $toggled];
    }

    /**
     * @return list<string>
     */
    private function leftoverToggleDirs(): array
    {
        return array_merge(
            glob($this->pluginsDir . '/supervisor-toggle-*') ?: [],
            glob($this->pluginsDir . '/_supervisor-toggle-*') ?: []
        );
    }

    public function testInstallExistingRepositoryChecksOutRequestedBranchWithoutMain()
    {
        $this->setUpTestPluginManager();

        $repoUrl = 'https://github.com/ProcessMaker/plugin-develop.git';
        $pluginName = 'plugin-develop';
        $pluginPath = $this->pluginsDir . '/' . $pluginName;

        $this->tempPluginDir = $pluginPath;
        mkdir($this->tempPluginDir, 0755, true);
        file_put_contents(
            $this->tempPluginDir . '/composer.json',
            json_encode([
                'name' => 'processmaker/plugin-develop',
                'autoload' => [
                    'psr-4' => [
                        'ProcessMaker\\Plugins\\Develop\\' => 'src/',
                    ],
                ],
            ], JSON_PRETTY_PRINT)
        );

        Process::fake([
            '*--absolute-git-dir*' => $this->cloneAt($this->tempPluginDir),
            '*' => Process::result('', exitCode: 0),
        ]);

        Event::fake([PluginLog::class]);

        $manager = new PluginManager();
        $manager->install($repoUrl, 'develop', null, 1);

        Process::assertRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'fetch', '--all', '--tags']));
        Process::assertRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'checkout', 'develop']));
        Process::assertRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'pull', 'origin', 'develop']));
        Process::assertNotRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'checkout', 'main']));
    }

    public function testReinstallUsesCurrentBranchForGitPull()
    {
        $this->setUpTestPluginManager();

        $pluginName = 'plugin-reinstall-' . uniqid();
        $pluginPath = $this->pluginsDir . '/' . $pluginName;
        $this->tempPluginDir = $pluginPath;

        mkdir($pluginPath, 0755, true);
        mkdir($pluginPath . '/.git', 0755, true);
        file_put_contents(
            $pluginPath . '/composer.json',
            json_encode([
                'name' => 'processmaker/' . $pluginName,
                'autoload' => [
                    'psr-4' => [
                        'ProcessMaker\\Plugins\\Reinstall\\' => 'src/',
                    ],
                ],
            ], JSON_PRETTY_PRINT)
        );

        $this->fakeGit([
            'git rev-parse --absolute-git-dir' => $this->cloneAt($pluginPath),
            'git rev-parse --abbrev-ref HEAD' => Process::result("develop\n"),
        ]);

        Event::fake([PluginLog::class]);

        $manager = new PluginManager();
        $manager->reinstall($pluginName, 1);

        Process::assertRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'rev-parse', '--abbrev-ref', 'HEAD']));
        Process::assertRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'pull', 'origin', 'develop']));
    }

    public function testInstallExistingRepositoryWithTagSkipsBranchCheckoutAndPull()
    {
        $this->setUpTestPluginManager();

        $repoUrl = 'https://github.com/ProcessMaker/plugin-tagged.git';
        $pluginName = 'plugin-tagged';
        $pluginPath = $this->pluginsDir . '/' . $pluginName;

        $this->tempPluginDir = $pluginPath;
        mkdir($this->tempPluginDir, 0755, true);
        file_put_contents(
            $this->tempPluginDir . '/composer.json',
            json_encode([
                'name' => 'processmaker/plugin-tagged',
                'autoload' => [
                    'psr-4' => [
                        'ProcessMaker\\Plugins\\Tagged\\' => 'src/',
                    ],
                ],
            ], JSON_PRETTY_PRINT)
        );

        Process::fake([
            '*--absolute-git-dir*' => $this->cloneAt($this->tempPluginDir),
            '*' => Process::result('', exitCode: 0),
        ]);

        Event::fake([PluginLog::class]);

        $manager = new PluginManager();
        $manager->install($repoUrl, null, 'v1.0.0', 1);

        Process::assertRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'checkout', 'tags/v1.0.0']));
        Process::assertNotRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'checkout', 'main']));
        Process::assertNotRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'pull']));
    }

    public function testInstallClonesRepositoryAndValidatesPlugin()
    {
        $this->setUpTestPluginManager();

        $repoUrl = 'https://github.com/ProcessMaker/plugin-example.git';
        $pluginName = 'plugin-example';
        $pluginPath = $this->pluginsDir . '/' . $pluginName;

        // Create temporary plugin directory with valid composer.json
        $this->tempPluginDir = $pluginPath;
        mkdir($this->tempPluginDir, 0755, true);
        $composerJson = [
            'name' => 'processmaker/plugin-example',
            'description' => 'Test plugin',
            'autoload' => [
                'psr-4' => [
                    'ProcessMaker\\Plugins\\Example\\' => 'src/',
                ],
            ],
        ];
        file_put_contents(
            $this->tempPluginDir . '/composer.json',
            json_encode($composerJson, JSON_PRETTY_PRINT)
        );

        // Fake Process to return successful results
        Process::fake([
            '*--absolute-git-dir*' => $this->cloneAt($this->tempPluginDir),
            '*' => Process::result('', exitCode: 0),
        ]);

        Event::fake([PluginLog::class]);

        $manager = new PluginManager();
        $manager->install($repoUrl, null, null, 1);

        Event::assertDispatched(PluginLog::class, function ($event) {
            return str_contains($event->message, 'installed successfully');
        });
        // Dev packages in a plugin's vendor would shadow core's own (e.g. symfony/console) once autoloaded.
        Process::assertRan(fn ($process) => $this->processRunsGitCommand(
            $process,
            ['composer', 'install', '--no-interaction', '--no-dev']
        ));
        $this->assertRuntimeReloadPublished();
    }

    public function testInstallValidatesComposerJsonNamespace()
    {
        $this->setUpTestPluginManager();

        $repoUrl = 'https://github.com/ProcessMaker/invalid-plugin.git';
        $pluginName = 'invalid-plugin';
        $pluginPath = $this->pluginsDir . '/' . $pluginName;

        // Create temporary plugin directory with invalid composer.json
        $this->tempPluginDir = $pluginPath;
        mkdir($this->tempPluginDir, 0755, true);
        $composerJson = [
            'name' => 'invalid/plugin',
            'autoload' => [
                'psr-4' => [
                    'Invalid\\Namespace\\' => 'src/',
                ],
            ],
        ];
        file_put_contents(
            $this->tempPluginDir . '/composer.json',
            json_encode($composerJson, JSON_PRETTY_PRINT)
        );

        // Fake Process to return successful results
        Process::fake([
            '*--absolute-git-dir*' => $this->cloneAt($this->tempPluginDir),
            '*' => Process::result('', exitCode: 0),
        ]);

        Event::fake([PluginLog::class]);

        $manager = new PluginManager();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Plugin PSR-4 namespace must start with 'ProcessMaker\\Plugins\\'");

        $manager->install($repoUrl);
    }

    public function testInstallRepositoryWithoutCommitsShowsFriendlyMessage(): void
    {
        $this->setUpTestPluginManager();

        $this->tempPluginDir = $this->pluginsDir . '/empty-remote-plugin';
        mkdir($this->tempPluginDir . '/.git', 0755, true);

        $this->fakeGit([
            'git rev-parse --absolute-git-dir' => $this->cloneAt($this->tempPluginDir),
            'git rev-parse --verify HEAD' => Process::result('', 'fatal: Needed a single revision', 128),
        ]);
        Event::fake([PluginLog::class]);

        try {
            (new PluginManager())->install('https://github.com/acme/empty-remote-plugin.git', null, null, 1);
            $this->fail('Install of an empty repository was expected to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame(PluginManager::EMPTY_REPOSITORY_MESSAGE, $exception->getMessage());
        }

        Event::assertDispatched(PluginLog::class, function (PluginLog $event) {
            return str_contains($event->message, 'has no plugin code yet');
        });
    }

    public function testInstallRepositoryWithOnlyReadmeAndLicenseShowsFriendlyMessage(): void
    {
        $this->setUpTestPluginManager();

        $this->tempPluginDir = $this->pluginsDir . '/readme-only-plugin';
        mkdir($this->tempPluginDir . '/.git', 0755, true);

        $this->fakeGit(['git rev-parse --absolute-git-dir' => $this->cloneAt($this->tempPluginDir), 'git ls-files' => Process::result("README.md\nLICENSE\n.gitignore\n", '', 0)]);
        Event::fake([PluginLog::class]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('has no plugin code yet');

        (new PluginManager())->install('https://github.com/acme/readme-only-plugin.git', null, null, 1);
    }

    public function testInstallRepositoryWithCodeButNoComposerJsonKeepsOriginalMessage(): void
    {
        $this->setUpTestPluginManager();

        $this->tempPluginDir = $this->pluginsDir . '/no-composer-plugin';
        mkdir($this->tempPluginDir . '/.git', 0755, true);

        $this->fakeGit(['git rev-parse --absolute-git-dir' => $this->cloneAt($this->tempPluginDir), 'git ls-files' => Process::result("README.md\nsrc/Plugin.php\n", '', 0)]);
        Event::fake([PluginLog::class]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('composer.json not found in plugin');

        (new PluginManager())->install('https://github.com/acme/no-composer-plugin.git', null, null, 1);
    }

    public function testCloneOfEmptyRepositoryFailsBeforeBranchCheckoutAndIsRolledBack(): void
    {
        $this->setUpTestPluginManager();

        $pluginPath = $this->pluginsDir . '/fresh-empty-plugin';
        $this->tempPluginDir = $pluginPath;
        $this->assertDirectoryDoesNotExist($pluginPath);

        // Simulate `git clone` of an empty remote: it succeeds and leaves a .git directory without commits.
        Process::fake(function ($process) {
            if (is_array($process->command) && ($process->command[1] ?? null) === 'clone') {
                mkdir($process->command[3] . '/.git', 0755, true);
            }
            if (is_array($process->command) && implode(' ', $process->command) === 'git rev-parse --verify HEAD') {
                return Process::result('', 'fatal: Needed a single revision', 128);
            }

            return Process::result('', exitCode: 0);
        });
        Event::fake([PluginLog::class]);

        try {
            (new PluginManager())->install('https://github.com/acme/fresh-empty-plugin.git', 'develop', null, 1);
            $this->fail('Install of an empty repository was expected to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame(PluginManager::EMPTY_REPOSITORY_MESSAGE, $exception->getMessage());
        }

        Process::assertNotRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'checkout', 'develop']));
        $this->assertDirectoryDoesNotExist($pluginPath);
    }

    /**
     * Fake every process as successful, except the given commands (keyed by the space-joined command).
     *
     * @param array<string, \Illuminate\Contracts\Process\ProcessResult> $overrides
     */
    private function fakeGit(array $overrides = []): void
    {
        Process::fake(function ($process) use ($overrides) {
            if (is_array($process->command)) {
                $command = implode(' ', $process->command);
                if (isset($overrides[$command])) {
                    return $overrides[$command];
                }
            }

            return Process::result('', exitCode: 0);
        });
    }

    public function testInstallFailureRemovesPluginDirectoryCreatedByTheAttempt(): void
    {
        $this->setUpTestPluginManager();

        $sourceName = 'plugin-rollback-' . uniqid();
        $source = sys_get_temp_dir() . '/' . $sourceName;
        mkdir($source, 0755, true);
        file_put_contents($source . '/composer.json', json_encode([
            'name' => 'invalid/plugin',
            'autoload' => [
                'psr-4' => [
                    'Invalid\\Namespace\\' => 'src/',
                ],
            ],
        ]));

        $pluginPath = $this->pluginsDir . '/' . $sourceName;
        $this->tempPluginDir = $pluginPath;

        Process::fake([
            '*' => Process::result('', exitCode: 0),
        ]);
        Event::fake([PluginLog::class]);

        $manager = new PluginManager();

        try {
            $manager->install($source, null, null, 1);
            $this->fail('Install was expected to fail validation.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('PSR-4', $exception->getMessage());
        } finally {
            $this->deleteDirectory($source);
        }

        $this->assertFalse(is_dir($pluginPath) || is_link($pluginPath));
        Event::assertDispatched(PluginLog::class, function (PluginLog $event) {
            return str_contains($event->message, 'Removing the incomplete plugin directory');
        });
    }

    public function testUninstallRemovesPluginDirectory()
    {
        $this->setUpTestPluginManager();

        $pluginName = 'test-plugin';
        $pluginPath = $this->pluginsDir . '/' . $pluginName;

        // Create temporary plugin directory
        $this->tempPluginDir = $pluginPath;
        mkdir($this->tempPluginDir, 0755, true);
        file_put_contents($this->tempPluginDir . '/test.txt', 'test');

        Event::fake([PluginLog::class]);

        Process::fake([
            '*' => Process::result('', exitCode: 0),
        ]);

        $manager = new PluginManager();
        $manager->uninstall($pluginName, 1);

        $this->assertFalse(is_dir($pluginPath));
        Event::assertDispatched(PluginLog::class, function ($event) {
            return str_contains($event->message, 'uninstalled successfully');
        });
        $this->assertRuntimeReloadPublished();
    }

    public function testUninstallThrowsExceptionForNonExistentPlugin()
    {
        $this->setUpTestPluginManager();

        $manager = new PluginManager();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Plugin not found: non-existent-plugin');

        $manager->uninstall('non-existent-plugin');
    }

    public function testListReturnsInstalledPlugins()
    {
        $this->setUpTestPluginManager();

        // Create test plugin directories
        $plugin1Path = $this->pluginsDir . '/plugin-one';
        $plugin2Path = $this->pluginsDir . '/plugin-two';
        $this->tempPluginDir = $this->pluginsDir;

        mkdir($plugin1Path, 0755, true);
        mkdir($plugin2Path, 0755, true);

        $composerJson1 = [
            'name' => 'test/plugin-one',
            'description' => 'First test plugin',
            'autoload' => [
                'psr-4' => [
                    'ProcessMaker\\Plugins\\One\\' => 'src/',
                ],
            ],
        ];

        $composerJson2 = [
            'name' => 'test/plugin-two',
            'description' => 'Second test plugin',
            'autoload' => [
                'psr-4' => [
                    'ProcessMaker\\Plugins\\Two\\' => 'src/',
                ],
            ],
        ];

        file_put_contents(
            $plugin1Path . '/composer.json',
            json_encode($composerJson1, JSON_PRETTY_PRINT)
        );
        file_put_contents(
            $plugin2Path . '/composer.json',
            json_encode($composerJson2, JSON_PRETTY_PRINT)
        );

        // Mock git commands to return null (no git repo)
        Process::fake([
            '*' => Process::result(''),
        ]);

        $manager = new PluginManager();
        $plugins = $manager->list();

        $this->assertCount(2, $plugins);
        $this->assertEquals('plugin-one', $plugins[0]['name']);
        $this->assertEquals('First test plugin', $plugins[0]['description']);
        $this->assertEquals('plugin-two', $plugins[1]['name']);
        $this->assertEquals('Second test plugin', $plugins[1]['description']);
    }

    public function testListIncludesDisabledPlugins()
    {
        $this->setUpTestPluginManager();

        $validPluginPath = $this->pluginsDir . '/valid-plugin';
        $hiddenPluginPath = $this->pluginsDir . '/_hidden-plugin';
        $this->tempPluginDir = $this->pluginsDir;

        mkdir($validPluginPath, 0755, true);
        mkdir($hiddenPluginPath, 0755, true);

        $composerJson = [
            'name' => 'test/plugin',
            'description' => 'Test plugin',
            'autoload' => [
                'psr-4' => [
                    'ProcessMaker\\Plugins\\Test\\' => 'src/',
                ],
            ],
        ];

        file_put_contents(
            $validPluginPath . '/composer.json',
            json_encode($composerJson, JSON_PRETTY_PRINT)
        );
        file_put_contents(
            $hiddenPluginPath . '/composer.json',
            json_encode($composerJson, JSON_PRETTY_PRINT)
        );

        Process::fake();

        $manager = new PluginManager();
        $plugins = $manager->list();
        $pluginsByName = collect($plugins)->keyBy('name');

        $this->assertCount(2, $plugins);
        $this->assertEquals('Enabled', $pluginsByName['valid-plugin']['enabled']);
        $this->assertEquals('Disabled', $pluginsByName['hidden-plugin']['enabled']);
    }

    public function testArtisanEnvironmentIncludesCurrentTenant()
    {
        config(['app.multitenancy' => true]);
        $this->app->instance('currentTenant', (object) ['id' => 7]);

        $method = new \ReflectionMethod(PluginManager::class, 'artisanEnvironment');
        $environment = $method->invoke(new PluginManager());

        $this->assertSame(['TENANT' => '7'], $environment);
    }

    public function testToggleRebuildsRouteCacheAndRestartsSupervisor()
    {
        $this->setUpTestPluginManager();

        $pluginName = 'toggle-plugin';
        $pluginPath = $this->pluginsDir . '/' . $pluginName;
        $this->tempPluginDir = $this->pluginsDir . '/_' . $pluginName;
        mkdir($pluginPath, 0755, true);

        Process::fake([
            '*' => Process::result('', exitCode: 0),
        ]);

        $manager = new PluginManager();
        $enabled = $manager->toggle($pluginName);

        $this->assertFalse($enabled);
        $this->assertFalse(is_dir($pluginPath));
        $this->assertTrue(is_dir($this->pluginsDir . '/_' . $pluginName));

        $this->assertProcessRanCommand('route:cache');
        $this->assertRuntimeReloadPublished();
    }

    public function testToggleEnableRestartsSupervisor()
    {
        $this->setUpTestPluginManager();

        $pluginName = 'toggle-plugin';
        $disabledPath = $this->pluginsDir . '/_' . $pluginName;
        $this->tempPluginDir = $this->pluginsDir . '/' . $pluginName;
        mkdir($disabledPath, 0755, true);

        Process::fake([
            '*' => Process::result('', exitCode: 0),
        ]);

        $manager = new PluginManager();
        $enabled = $manager->toggle($pluginName);

        $this->assertTrue($enabled);
        $this->assertTrue(is_dir($this->pluginsDir . '/' . $pluginName));
        $this->assertRuntimeReloadPublished();
    }

    public function testScheduleSupervisorRestartUsesConfigFileWhenSet(): void
    {
        config([
            'plugin_manager.supervisorctl_bin' => 'supervisorctl',
            'plugin_manager.supervisorctl_config' => '/tmp/processmaker-supervisord.conf',
            'plugin_manager.supervisor_restart_target' => 'all',
            'plugin_manager.supervisor_restart_delay' => 5,
        ]);

        Process::fake([
            '*' => Process::result('', exitCode: 0),
        ]);

        $this->assertTrue((new PluginRuntimeSupervisorRestart())->scheduleSupervisorRestart());
        $this->assertSupervisorRestartRan('/tmp/processmaker-supervisord.conf');
    }

    public function testLocalInstallReplacesLeftoverSymlinkWithCopy(): void
    {
        $this->setUpTestPluginManager();

        $pluginName = 'local-symlink-plugin-' . uniqid();
        $sourceDir = sys_get_temp_dir() . '/' . $pluginName;
        $pluginPath = $this->pluginsDir . '/' . $pluginName;

        mkdir($sourceDir, 0755, true);
        mkdir($sourceDir . '/src', 0755, true);
        file_put_contents($sourceDir . '/composer.json', json_encode([
            'name' => 'processmaker/' . $pluginName,
            'autoload' => [
                'psr-4' => [
                    'ProcessMaker\\Plugins\\SymlinkTest\\' => 'src/',
                ],
            ],
        ], JSON_PRETTY_PRINT));
        file_put_contents($sourceDir . '/source-only.marker', 'source');

        $this->assertTrue(symlink($sourceDir, $pluginPath));
        $this->assertTrue(is_link($pluginPath));

        Process::fake([
            '*' => Process::result('', exitCode: 0),
        ]);
        Event::fake([PluginLog::class]);

        $manager = new PluginManager();
        $manager->install($sourceDir, null, null, 1);

        $this->assertFalse(is_link($pluginPath));
        $this->assertTrue(is_dir($pluginPath));
        $this->assertFileExists($pluginPath . '/source-only.marker');

        if (is_dir($pluginPath)) {
            $this->deleteDirectory($pluginPath);
        }
        if (is_dir($sourceDir)) {
            $this->deleteDirectory($sourceDir);
        }
    }

    public function testRunCommandLogsSuccessfulOutputOnce()
    {
        Process::fake([
            '*' => Process::result("Routes cached successfully.\n", exitCode: 0),
        ]);
        Event::fake([PluginLog::class]);

        $method = new \ReflectionMethod(PluginManager::class, 'runCommand');
        $method->invoke(new PluginManager(), 'route:cache', 'test-plugin', 1);

        Event::assertDispatchedTimes(PluginLog::class, 1);
        Event::assertDispatched(PluginLog::class, function (PluginLog $event) {
            return str_contains($event->message, 'Plugin route:cache command output');
        });
    }

    public function testStripEmbeddedCredentialsFromHttpUrlRemovesTokenUserinfo()
    {
        $manager = new PluginManager();
        $method = new \ReflectionMethod($manager, 'stripEmbeddedCredentialsFromHttpUrl');
        $method->setAccessible(true);

        $this->assertSame(
            'https://github.com/org/repo.git',
            $method->invoke($manager, 'https://ghp_xxx@github.com/org/repo.git')
        );
        $this->assertSame(
            'https://github.com/org/repo.git',
            $method->invoke($manager, 'https://user:secret@github.com/org/repo.git')
        );
    }

    public function testRedactHttpUserInfoFromString()
    {
        $dirty = 'clone failed for https://ghp_xxx@github.com/org/repo.git';
        $this->assertSame(
            'clone failed for https://github.com/org/repo.git',
            PluginManager::redactHttpUserInfoFromString($dirty)
        );
    }

    public function testCloneRepositorySetsStrippedOriginAfterSuccess()
    {
        $this->setUpTestPluginManager();

        $dest = $this->pluginsDir . '/clone-origin-test';
        mkdir($dest, 0755, true);

        Process::fake([
            '*' => Process::result('', exitCode: 0),
        ]);

        $manager = new PluginManager();
        $method = new \ReflectionMethod($manager, 'cloneRepository');
        $method->setAccessible(true);

        $authUrl = 'https://ghp_xxx@github.com/org/repo.git';
        $canonical = 'https://github.com/org/repo.git';

        $method->invoke($manager, $authUrl, $dest, 'repo', null, $canonical);

        // The credential left the URL: it is sent as a header scoped to the origin, through the environment.
        Process::assertRan(fn ($process) => is_array($process->command)
            && $process->command === ['git', 'clone', $canonical, $dest]
            && ($process->environment['GIT_CONFIG_KEY_0'] ?? null) === 'http.https://github.com/.extraHeader'
            && ($process->environment['GIT_CONFIG_VALUE_0'] ?? null) === 'Authorization: Basic ' . base64_encode('ghp_xxx:'));
        Process::assertRan(fn ($process) => is_array($process->command)
            && $process->command === ['git', 'remote', 'set-url', 'origin', $canonical]);
        Process::assertNotRan(fn ($process) => $this->commandContains($process, 'ghp_xxx'));
    }

    public function testInstallWithUiCredentialsKeepsTheTokenOutOfEveryCommandLine(): void
    {
        $this->setUpTestPluginManager();

        $pluginPath = $this->pluginsDir . '/new-private-plugin';
        $this->tempPluginDir = $pluginPath;
        $this->assertDirectoryDoesNotExist($pluginPath);

        $this->fakeGit();
        Event::fake([PluginLog::class]);

        try {
            (new PluginManager())->install(
                'https://gitlab.example.com:8443/acme/new-private-plugin.git',
                'develop',
                null,
                1,
                'deploy',
                's3cret-token',
            );
        } catch (RuntimeException) {
            // The fake clone leaves no plugin to validate: only how git was called matters here.
        }

        $clone = ['git', 'clone', 'https://gitlab.example.com:8443/acme/new-private-plugin.git', $pluginPath];
        Process::assertRan(fn ($process) => $this->processRunsGitCommand($process, $clone)
            && ($process->environment['GIT_CONFIG_COUNT'] ?? null) === '1'
            && ($process->environment['GIT_CONFIG_KEY_0'] ?? null) === 'http.https://gitlab.example.com:8443/.extraHeader'
            && ($process->environment['GIT_CONFIG_VALUE_0'] ?? null) === 'Authorization: Basic ' . base64_encode('deploy:s3cret-token')
            && ($process->environment['GIT_TERMINAL_PROMPT'] ?? null) === '0');
        Process::assertNotRan(fn ($process) => $this->commandContains($process, 's3cret-token')
            || $this->commandContains($process, base64_encode('deploy:s3cret-token')));
    }

    public function testUpdatingAnExistingCloneAuthenticatesFetchAndPullWithoutWritingTheTokenToTheRemote(): void
    {
        $this->setUpTestPluginManager();

        $pluginPath = $this->pluginsDir . '/plugin-private-update';
        $this->tempPluginDir = $pluginPath;
        mkdir($pluginPath, 0755, true);
        file_put_contents($pluginPath . '/composer.json', json_encode([
            'name' => 'processmaker/plugin-private-update',
            'autoload' => ['psr-4' => ['ProcessMaker\\Plugins\\PrivateUpdate\\' => 'src/']],
        ]));

        $this->fakeGit(['git rev-parse --absolute-git-dir' => $this->cloneAt($pluginPath)]);
        Event::fake([PluginLog::class]);

        (new PluginManager())->install(
            'https://github.com/acme/plugin-private-update.git',
            'develop',
            null,
            1,
            'deploy',
            's3cret-token',
        );

        $header = 'Authorization: Basic ' . base64_encode('deploy:s3cret-token');
        $authenticated = fn ($process) => ($process->environment['GIT_CONFIG_VALUE_0'] ?? null) === $header;
        Process::assertRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'fetch', '--all', '--tags']) && $authenticated($process));
        Process::assertRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'pull', 'origin', 'develop']) && $authenticated($process));
        // Local-only commands need no credential.
        Process::assertRan(fn ($process) => $this->processRunsGitCommand($process, ['git', 'checkout', 'develop'])
            && !isset($process->environment['GIT_CONFIG_VALUE_0']));
        // Nothing is ever written into the remote URL, not even temporarily.
        Process::assertNotRan(fn ($process) => $this->commandContains($process, 's3cret-token'));
        Process::assertNotRan(fn ($process) => is_array($process->command)
            && array_slice($process->command, 0, 4) === ['git', 'remote', 'set-url', 'origin']
            && str_contains((string) end($process->command), '@'));
    }

    public function testUpdateRepointsOriginBeforeAnyNetworkCommandSoAStoredTokenIsNeverUsed(): void
    {
        $this->setUpTestPluginManager();

        $pluginPath = $this->pluginsDir . '/plugin-legacy-origin';
        $this->tempPluginDir = $pluginPath;
        mkdir($pluginPath . '/.git', 0755, true);
        file_put_contents($pluginPath . '/composer.json', json_encode([
            'name' => 'processmaker/plugin-legacy-origin',
            'autoload' => ['psr-4' => ['ProcessMaker\\Plugins\\LegacyOrigin\\' => 'src/']],
        ]));

        // An older version left a token in the remote, and the repository has since moved to another host.
        $commands = [];
        $clone = $this->cloneAt($pluginPath);
        Process::fake(function ($process) use (&$commands, $clone) {
            $command = is_array($process->command) ? implode(' ', $process->command) : (string) $process->command;
            $commands[] = $command;

            if ($command === 'git rev-parse --absolute-git-dir') {
                return $clone;
            }

            return Process::result(
                $command === 'git remote get-url origin' ? "https://deploy:old-token@old.example.com/acme/plugin-legacy-origin.git\n" : '',
                exitCode: 0
            );
        });
        Event::fake([PluginLog::class]);

        (new PluginManager())->install(
            'https://github.com/acme/plugin-legacy-origin.git',
            'develop',
            null,
            1,
            'deploy',
            'new-token',
        );

        $repoint = array_search('git remote set-url origin https://github.com/acme/plugin-legacy-origin.git', $commands, true);
        $this->assertNotFalse($repoint, 'origin was never rewritten');
        $this->assertLessThan(array_search('git fetch --all --tags', $commands, true), $repoint);
        $this->assertLessThan(array_search('git pull origin develop', $commands, true), $repoint);
        $this->assertStringNotContainsString('old-token', implode("\n", $commands));
    }

    /**
     * Git searches upwards for a repository, so in a folder that is not its own clone the update would change
     * another repository, such as ProcessMaker's, and send it the plugin's credential.
     */
    #[DataProvider('foldersThatCannotBeUpdated')]
    public function testUpdateStopsBeforeTouchingAnyRepositoryAndKeepsTheFolder(
        ?string $dotGit,
        ?string $gitAnswer,
        string $gitError,
        string $expectedMessage
    ): void {
        $this->setUpTestPluginManager();

        $pluginPath = $this->pluginsDir . '/plugin-not-updatable';
        $this->tempPluginDir = $pluginPath;
        mkdir($pluginPath, 0755, true);
        file_put_contents($pluginPath . '/keep.txt', 'user files');
        if ($dotGit === 'directory') {
            mkdir($pluginPath . '/.git');
        } elseif ($dotGit === 'file') {
            file_put_contents($pluginPath . '/.git', "gitdir: /srv/main/.git/worktrees/plugin\n");
        }

        $answer = $gitAnswer === null
            ? Process::result('', $gitError, 128)
            : Process::result($gitAnswer . "\n", '', 0);
        $this->fakeGit(['git rev-parse --absolute-git-dir' => $answer]);
        Event::fake([PluginLog::class]);

        try {
            (new PluginManager())->install('https://github.com/acme/plugin-not-updatable.git', 'develop', null, 1, 'deploy', 'new-token');
            $this->fail('The update was expected to fail.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($expectedMessage, $exception->getMessage());
        }

        foreach (['git fetch', 'git checkout', 'git pull', 'git remote'] as $command) {
            Process::assertNotRan(fn ($process) => $this->commandContains($process, $command));
        }
        $this->assertFileExists($pluginPath . '/keep.txt');
    }

    public static function foldersThatCannotBeUpdated(): array
    {
        return [
            'installed from a zip' => [null, '/core/.git', '', 'is not a git clone'],
            'linked worktree or submodule' => ['file', '/srv/main/.git/worktrees/plugin', '', 'is a file or a link'],
            'git picks another repository' => ['directory', '/core/.git', '', 'but /core/.git'],
            'git refuses the repository' => ['directory', null, 'fatal: detected dubious ownership', 'detected dubious ownership'],
        ];
    }

    public function testGitAuthEnvironmentUsesGithubTokenOnlyForGithubDotCom(): void
    {
        $this->withGithubTokenEnv('gha_token', function () {
            $github = $this->gitAuthEnvironment('https://github.com/org/repo.git');
            $this->assertSame('http.https://github.com/.extraHeader', $github['GIT_CONFIG_KEY_0']);
            $this->assertSame('Authorization: Basic ' . base64_encode('gha_token:'), $github['GIT_CONFIG_VALUE_0']);

            // The server token must never be sent to another host, nor to a look-alike.
            foreach (['https://gitlab.com/org/repo.git', 'https://github.com.evil.test/org/repo.git', 'https://github.com:8443/org/repo.git'] as $other) {
                $this->assertSame(['GIT_TERMINAL_PROMPT' => '0'], $this->gitAuthEnvironment($other), $other);
            }

            // Credentials typed for this install win over the server's token.
            $explicit = $this->gitAuthEnvironment('https://github.com/org/repo.git', 'deploy', 'typed');
            $this->assertSame('Authorization: Basic ' . base64_encode('deploy:typed'), $explicit['GIT_CONFIG_VALUE_0']);
        });
    }

    public function testGitAuthEnvironmentWithoutCredentialsOnlyDisablesPrompts(): void
    {
        $this->withGithubTokenEnv(null, function () {
            $this->assertSame(['GIT_TERMINAL_PROMPT' => '0'], $this->gitAuthEnvironment('https://github.com/org/repo.git'));
            $this->assertSame(['GIT_TERMINAL_PROMPT' => '0'], $this->gitAuthEnvironment('https://github.com/org/repo.git', '', ''));
        });
    }

    public function testGitAuthEnvironmentIgnoresNonHttpsUrls(): void
    {
        $this->withGithubTokenEnv('gha_token', function () {
            foreach (['git@github.com:org/repo.git', 'ssh://git@github.com/org/repo.git', '/srv/plugins/repo'] as $url) {
                $this->assertSame(['GIT_TERMINAL_PROMPT' => '0'], $this->gitAuthEnvironment($url, 'deploy', 'typed'), $url);
            }
        });
    }

    public function testGitAuthEnvironmentReadsAUserinfoPastedInTheUrlButTheCleanUrlDropsIt(): void
    {
        $manager = new PluginManager();
        $method = new \ReflectionMethod($manager, 'splitGitAuthentication');
        $method->setAccessible(true);

        [$url, $environment] = $method->invoke($manager, 'https://someone:p%40ss@git.example.com/org/repo.git');

        $this->assertSame('https://git.example.com/org/repo.git', $url);
        $this->assertSame('Authorization: Basic ' . base64_encode('someone:p@ss'), $environment['GIT_CONFIG_VALUE_0']);
        $this->assertStringNotContainsString('p%40ss', json_encode([$url]));
    }

    public function testRedactHttpUserInfoFromStringAlsoRedactsAuthorizationHeaders(): void
    {
        $dirty = 'fatal: unable to access: Authorization: Basic ZGVwbG95OnMzY3JldA== and Authorization: Bearer abc.def';

        $clean = PluginManager::redactHttpUserInfoFromString($dirty);

        $this->assertStringNotContainsString('ZGVwbG95', $clean);
        $this->assertStringNotContainsString('abc.def', $clean);
        $this->assertStringContainsString('Authorization: Basic [redacted]', $clean);
        $this->assertStringContainsString('Authorization: Bearer [redacted]', $clean);
    }

    /**
     * @return array<string, string>
     */
    private function gitAuthEnvironment(string $url, ?string $username = null, ?string $token = null): array
    {
        $manager = new PluginManager();
        $method = new \ReflectionMethod($manager, 'gitAuthEnvironment');
        $method->setAccessible(true);

        return $method->invoke($manager, $url, $username, $token);
    }

    private function withGithubTokenEnv(?string $token, callable $callback): void
    {
        $previous = [getenv('GITHUB_TOKEN'), $_ENV['GITHUB_TOKEN'] ?? null, $_SERVER['GITHUB_TOKEN'] ?? null];
        $apply = static function (?string $value) {
            if ($value === null || $value === '') {
                putenv('GITHUB_TOKEN');
                unset($_ENV['GITHUB_TOKEN'], $_SERVER['GITHUB_TOKEN']);

                return;
            }
            putenv('GITHUB_TOKEN=' . $value);
            $_ENV['GITHUB_TOKEN'] = $_SERVER['GITHUB_TOKEN'] = $value;
        };

        $apply($token);
        try {
            $callback();
        } finally {
            $apply($previous[0] === false ? null : $previous[0]);
        }
    }

    private function commandContains($process, string $needle): bool
    {
        $command = is_array($process->command) ? implode(' ', $process->command) : (string) $process->command;

        return str_contains($command, $needle);
    }

    private function assertProcessRanCommand(string $artisanCommand): void
    {
        Process::assertRan(function ($process) use ($artisanCommand) {
            $command = is_array($process->command)
                ? implode(' ', $process->command)
                : (string) $process->command;

            return str_contains($command, $artisanCommand);
        });
    }

    private function assertRuntimeReloadPublished(): void
    {
        $this->supervisorRestart->shouldHaveReceived('recycleLocalRuntime')->atLeast()->once();
        $this->runtimeReload->shouldHaveReceived('publish')->atLeast()->once();
    }

    public function testPluginChangeSkipsRedisWhenLocalRecycleSucceeds(): void
    {
        $this->setUpTestPluginManager();
        $this->supervisorRestart->shouldReceive('recycleLocalRuntime')->andReturn(true);

        $pluginName = 'recycle-ok-plugin';
        $disabledPath = $this->pluginsDir . '/_' . $pluginName;
        $this->tempPluginDir = $this->pluginsDir . '/' . $pluginName;
        mkdir($disabledPath, 0755, true);

        Process::fake([
            '*' => Process::result('', exitCode: 0),
        ]);

        $manager = new PluginManager();
        $manager->toggle($pluginName);

        $this->supervisorRestart->shouldHaveReceived('recycleLocalRuntime')->once();
        $this->runtimeReload->shouldNotHaveReceived('publish');
    }

    private function assertSupervisorRestartRan(?string $configFile = null): void
    {
        $bin = config('plugin_manager.supervisorctl_bin', 'supervisorctl');
        $target = config('plugin_manager.supervisor_restart_target', 'all');
        $configFile = $configFile ?? config('plugin_manager.supervisorctl_config');

        $expected = [$bin];
        if ($configFile) {
            $expected[] = '-c';
            $expected[] = $configFile;
        }
        $expected[] = 'restart';
        $expected[] = $target;

        Process::assertRan(function ($process) use ($expected, $configFile) {
            if (!is_array($process->command)) {
                return false;
            }

            $command = implode(' ', $process->command);

            if (!str_contains($command, 'nohup')) {
                return false;
            }

            foreach ($expected as $part) {
                if (!str_contains($command, $part)) {
                    return false;
                }
            }

            return $configFile === null || str_contains($command, (string) $configFile);
        });
    }

    /**
     * Makes the folder pass for a clone, and returns what git answers when asked where its repository is.
     */
    private function cloneAt(string $path)
    {
        if (!is_dir($path . '/.git')) {
            mkdir($path . '/.git', 0755, true);
        }

        return Process::result($path . "/.git\n");
    }

    private function processRunsGitCommand($process, array $expectedCommand): bool
    {
        if (!is_array($process->command)) {
            return false;
        }

        return $process->command === $expectedCommand;
    }

    private function deleteDirectory($dir)
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}
