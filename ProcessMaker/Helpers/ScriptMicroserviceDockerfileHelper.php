<?php

namespace ProcessMaker\Helpers;

use Illuminate\Support\Str;
use ProcessMaker\Models\ScriptExecutor;

class ScriptMicroserviceDockerfileHelper
{
    private const DOCKERFILES_PATH = 'script-microservice/dockerfiles';

    /**
     * Runtime version placeholder per language template; CI/CD replaces it with the image tag suffix.
     */
    private const VERSION_PLACEHOLDERS = [
        'php' => '8.x',
    ];

    /**
     * Init Dockerfile for a base image tag, e.g. "v2026.12.2-8.4" resolves the PHP template with "8.4".
     * Tags without a runtime version suffix use the language's default executor Dockerfile.
     * Returns an empty string when a suffixed tag has no template for the language.
     */
    public static function get(string $language, ?string $tag): string
    {
        $runtimeVersion = self::runtimeVersion($tag);
        if (!$runtimeVersion) {
            return ScriptExecutor::initDockerfile($language);
        }

        $placeholder = self::VERSION_PLACEHOLDERS[$language] ?? null;
        $path = resource_path(self::DOCKERFILES_PATH . '/' . $language . '.Dockerfile');

        return $placeholder && is_file($path)
            ? str_replace($placeholder, $runtimeVersion, file_get_contents($path))
            : '';
    }

    private static function runtimeVersion(?string $tag): ?string
    {
        $suffix = Str::contains((string) $tag, '-') ? Str::afterLast($tag, '-') : '';

        return preg_match('/^\d+(\.\d+)*$/', $suffix) ? $suffix : null;
    }
}
