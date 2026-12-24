<?php

declare(strict_types=1);

namespace ProcessMaker\Services;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use ProcessMaker\Exception\PluginGitException;
use ProcessMaker\Exception\PluginInstallException;

class PluginGitService
{
    private const HTTPS_PREFIX = 'https://';
    private const GIT_DIR_SUFFIX = '/.git';

    public function repositoryName(string $url): string
    {
        $url = preg_replace('/(\.git|\/)$/', '', $url);
        if (preg_match('#/([^/]+)$#', $url, $matches)) {
            return $matches[1];
        }

        throw PluginInstallException::cannotExtractRepositoryNameFromUrl($url);
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    public function splitGitAuthentication(string $url, ?string $username = null, ?string $token = null): array
    {
        return [
            $this->stripCredentials($url),
            $this->gitAuthEnvironment($url, $username, $token),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function gitAuthEnvironment(string $url, ?string $username = null, ?string $token = null): array
    {
        $environment = ['GIT_TERMINAL_PROMPT' => '0'];

        $credentials = $this->gitCredentialsFor($url, $username, $token);
        if ($credentials === null) {
            return $environment;
        }

        $parts = parse_url($url);
        $origin = self::HTTPS_PREFIX . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . '/';

        return $environment + [
            'GIT_CONFIG_COUNT' => '1',
            'GIT_CONFIG_KEY_0' => "http.{$origin}.extraHeader",
            'GIT_CONFIG_VALUE_0' => 'Authorization: Basic ' . base64_encode($credentials[0] . ':' . $credentials[1]),
        ];
    }

    public function prepareUrl(string $url, ?string $username = null, ?string $token = null): string
    {
        if (!str_starts_with($url, self::HTTPS_PREFIX)) {
            return $url;
        }

        $explicitCredentialsUrl = $this->withExplicitCredentials($url, $username, $token);
        if ($explicitCredentialsUrl !== null) {
            return $explicitCredentialsUrl;
        }

        return $this->withGithubToken($url);
    }

    public function stripCredentials(string $url): string
    {
        if (!str_starts_with($url, self::HTTPS_PREFIX)) {
            return $url;
        }
        $parts = parse_url($url);

        return $parts === false || !isset($parts['scheme'], $parts['host'])
            ? $url
            : $this->formatUrl($parts);
    }

    /**
     * @param  array<string, string>|null  $gitEnv
     */
    public function clone(
        string $url,
        string $destination,
        string $pluginName,
        ?int $userId,
        ?string $canonical,
        PluginLogService $log,
        ?array $gitEnv = null,
    ): void {
        if ($gitEnv === null) {
            [$url, $gitEnv] = $this->splitGitAuthentication($url);
        }

        try {
            $process = Process::env($gitEnv)->timeout(3600)->run(['git', 'clone', $url, $destination]);
        } catch (ProcessTimedOutException) {
            throw PluginGitException::gitCloneTimedOut($pluginName);
        }
        if (!$process->successful()) {
            $error = PluginLogService::redactHttpUserInfoFromString($process->errorOutput());
            $log->error('Failed to clone repository: ' . $error, $pluginName, $userId);
            throw PluginGitException::failedToCloneRepository($error);
        }
        Process::path($destination)->timeout(60)->run([
            'git', 'remote', 'set-url', 'origin', $this->stripCredentials($canonical ?? $url),
        ]);
    }

    public function isEmptyRepository(string $path): bool
    {
        if (!is_dir($path . self::GIT_DIR_SUFFIX)) {
            return false;
        }

        return !Process::path($path)->timeout(30)->run(['git', 'rev-parse', '--verify', 'HEAD'])->successful();
    }

    public function hasOnlyPlaceholderFiles(string $path): bool
    {
        if (!is_dir($path . self::GIT_DIR_SUFFIX)) {
            return false;
        }

        $result = Process::path($path)->timeout(30)->run(['git', 'ls-files']);
        if (!$result->successful()) {
            return false;
        }

        $files = array_filter(array_map('trim', explode("\n", $result->output())));
        $hasOnlyPlaceholders = $files !== [];

        foreach ($files as $file) {
            if (!preg_match('/^(README|LICENSE|LICENCE|COPYING|\.gitignore|\.gitattributes)(\.[A-Z]+)?$/i', $file)) {
                $hasOnlyPlaceholders = false;
                break;
            }
        }

        return $hasOnlyPlaceholders;
    }

    public function currentBranch(string $path): ?string
    {
        $process = Process::path($path)->run(['git', 'rev-parse', '--abbrev-ref', 'HEAD']);
        $branch = trim($process->output());

        return $process->successful() && $branch !== '' && $branch !== 'HEAD' ? $branch : null;
    }

    public function update(
        string $path,
        string $name,
        ?int $userId,
        PluginLogService $log,
        PluginGitUpdateOptions $options,
    ): void {
        $problem = $this->findGitCloneProblem($path, $name);
        if ($problem !== null) {
            $log->error($problem->getMessage(), $name, $userId);
            throw $problem;
        }

        $log->running('Plugin directory exists, fetching from remote...', $name, $userId);
        $gitEnv = $options->gitEnv ?? ['GIT_TERMINAL_PROMPT' => '0'];

        $this->resetOriginWithoutCredentials($path, $options->canonicalUrl);

        $this->fetch($path, $name, $userId, $log, $gitEnv);
        if ($options->tag !== null) {
            $log->running("Checking out tag: {$options->tag}", $name, $userId);
            $this->checkoutTag($path, $options->tag, $name, $userId, $log);
            return;
        }
        $branch = $options->branch ?? $this->defaultBranch($path, $name, $userId, $log);
        $log->running("Checking out branch: {$branch}", $name, $userId);
        $this->checkoutBranch($path, $branch, $name, $userId, $log);
        $log->running("Pulling latest changes for branch {$branch}...", $name, $userId);
        $this->pull($path, $name, $userId, $branch, $log, $gitEnv);
    }

    /**
     * @param  array<string, string>|null  $gitEnv
     */
    public function fetch(string $path, string $name, ?int $userId, PluginLogService $log, ?array $gitEnv = null): void
    {
        $this->runGit(['git', 'fetch', '--all', '--tags'], $path, $name, $userId, fn (string $error) => PluginGitException::failedToFetchRepository($error), $log, $gitEnv);
    }

    public function checkoutBranch(string $path, string $branch, string $name, ?int $userId, PluginLogService $log): void
    {
        $this->runGit(['git', 'checkout', $branch], $path, $name, $userId, fn (string $error) => PluginGitException::failedToCheckoutBranch($branch, $error), $log);
    }

    public function checkoutTag(string $path, string $tag, string $name, ?int $userId, PluginLogService $log): void
    {
        $this->runGit(['git', 'checkout', "tags/{$tag}"], $path, $name, $userId, fn (string $error) => PluginGitException::failedToCheckoutTag($tag, $error), $log);
    }

    /**
     * @param  array<string, string>|null  $gitEnv
     */
    public function pull(string $path, string $name, ?int $userId, ?string $branch, PluginLogService $log, ?array $gitEnv = null): void
    {
        $command = $branch === null ? ['git', 'pull'] : ['git', 'pull', 'origin', $branch];
        $this->runGit($command, $path, $name, $userId, fn (string $error) => PluginGitException::failedToPullRepository($error), $log, $gitEnv);
    }

    public function defaultBranch(string $path, string $name, ?int $userId, PluginLogService $log): string
    {
        $process = Process::path($path)->timeout(60)->run(['git', 'rev-parse', '--abbrev-ref', 'origin/HEAD']);
        $ref = trim($process->output());
        if ($process->successful() && str_starts_with($ref, 'origin/')) {
            return substr($ref, 7);
        }
        foreach (['main', 'master', 'develop'] as $branch) {
            if (Process::path($path)->run(['git', 'show-ref', '--verify', '--quiet', "refs/remotes/origin/{$branch}"])->successful()) {
                return $branch;
            }
        }
        $log->error('Could not determine default branch for plugin repository', $name, $userId);
        throw PluginGitException::cannotDetermineDefaultBranch();
    }

    private function findGitCloneProblem(string $pluginPath, string $repoName): ?\RuntimeException
    {
        $gitDir = $pluginPath . self::GIT_DIR_SUFFIX;

        if (!is_dir($gitDir) || is_link($gitDir)) {
            return file_exists($gitDir)
                ? PluginInstallException::pluginRepositoryIsKeptElsewhere($repoName)
                : PluginInstallException::pluginDirectoryIsNotGitClone($repoName);
        }

        $process = Process::path($pluginPath)->timeout(60)->run(['git', 'rev-parse', '--absolute-git-dir']);
        $problem = null;

        if (!$process->successful()) {
            $problem = PluginGitException::failedToReadRepository(
                $repoName,
                PluginLogService::redactHttpUserInfoFromString($process->errorOutput())
            );
        } elseif (realpath(trim($process->output())) !== realpath($gitDir)) {
            $problem = PluginInstallException::gitUsesAnotherRepository($repoName, trim($process->output()));
        }

        return $problem;
    }

    private function resetOriginWithoutCredentials(string $pluginPath, ?string $url): void
    {
        if ($url === null) {
            $current = Process::path($pluginPath)->timeout(60)->run(['git', 'remote', 'get-url', 'origin']);
            $url = $current->successful() ? trim($current->output()) : '';
        }

        if ($url !== '') {
            Process::path($pluginPath)->timeout(60)->run([
                'git', 'remote', 'set-url', 'origin', $this->stripCredentials($url),
            ]);
        }
    }

    /**
     * @param  array<string, string>|null  $gitEnv
     */
    private function runGit(array $command, string $path, string $name, ?int $userId, callable $exception, PluginLogService $log, ?array $gitEnv = null): void
    {
        $pending = Process::path($path)->timeout(300);
        if ($gitEnv !== null) {
            $pending = $pending->env($gitEnv);
        }
        $process = $pending->run($command);
        if (!$process->successful()) {
            $error = PluginLogService::redactHttpUserInfoFromString($process->errorOutput());
            $log->error('Failed to ' . $command[1] . ' repository: ' . $error, $name, $userId);
            throw $exception($error);
        }
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function gitCredentialsFor(string $url, ?string $username, ?string $token): ?array
    {
        $parts = str_starts_with($url, self::HTTPS_PREFIX) ? parse_url($url) : false;
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        if ($this->hasExplicitGitCredentials($username, $token)) {
            return [(string) $username, (string) $token];
        }

        return $this->gitCredentialsFromUrl($parts) ?? $this->githubTokenCredentials($parts);
    }

    /**
     * @param  array<string, mixed>  $parts
     * @return array{0: string, 1: string}|null
     */
    private function gitCredentialsFromUrl(array $parts): ?array
    {
        $user = $parts['user'] ?? '';

        return $user === '' ? null : [rawurldecode($user), rawurldecode($parts['pass'] ?? '')];
    }

    /**
     * @param  array<string, mixed>  $parts
     * @return array{0: string, 1: string}|null
     */
    private function githubTokenCredentials(array $parts): ?array
    {
        $token = env('GITHUB_TOKEN');
        $isGithub = $parts['host'] === 'github.com' && !isset($parts['port']);

        return $token && $isGithub ? [(string) $token, ''] : null;
    }

    private function hasExplicitGitCredentials(?string $username, ?string $token): bool
    {
        return ($username !== null && trim($username) !== '')
            || ($token !== null && $token !== '');
    }

    private function formatUrl(array $parts, string $userInfo = ''): string
    {
        return self::HTTPS_PREFIX . $userInfo . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . ($parts['path'] ?? '')
            . (isset($parts['query']) ? '?' . $parts['query'] : '')
            . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }

    private function withExplicitCredentials(string $url, ?string $username, ?string $token): ?string
    {
        $hasCredentials = ($username !== null && trim($username) !== '')
            || ($token !== null && $token !== '');
        if (!$hasCredentials) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $user = rawurlencode((string) $username);
        $pass = $token !== null && $token !== '' ? rawurlencode($token) : '';

        return $this->formatUrl($parts, $pass !== '' ? "{$user}:{$pass}@" : "{$user}@");
    }

    private function withGithubToken(string $url): string
    {
        $token = env('GITHUB_TOKEN');
        if (!$token || !str_starts_with($url, 'https://github.com/')) {
            return $url;
        }

        return str_replace('https://github.com/', self::HTTPS_PREFIX . "{$token}@github.com/", $url);
    }
}
