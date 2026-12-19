<?php

$parseCommaSeparatedExtensions = static function (string $envKey, array $default): array {
    $value = env($envKey);

    if (!is_string($value) || trim($value) === '') {
        return $default;
    }

    return array_values(array_filter(array_map(
        static fn (string $extension) => strtolower(trim($extension)),
        explode(',', $value)
    )));
};

$defaultAllowedExtensions = [
    // Documents
    'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
    'txt', 'csv',

    // Images
    'jpg', 'jpeg', 'png', 'gif', 'svg',

    // Audio
    'mp3',

    // Video
    'mp4', 'webm',
];

$defaultDangerousExtensions = [
    'zip', 'rar', '7z', 'tar', 'gz', 'bz2', 'xz', 'lzma',
    'cab', 'ar', 'iso', 'dmg', 'pkg', 'deb', 'rpm',
];

$dangerousSettingsExtensions = [
    'php', 'php3', 'php4', 'php5', 'php7', 'php8',
    'phtml', 'pht', 'phtm', 'phar',
    'cgi', 'pl', 'py', 'jsp', 'asp', 'aspx',
    'sh', 'bash',
];

return [
    /*
    |--------------------------------------------------------------------------
    | File Upload Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains configuration options for file uploads including
    | allowed file extensions and MIME types for security validation.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Allowed File Extensions
    |--------------------------------------------------------------------------
    |
    | List of file extensions that are allowed to be uploaded.
    | Only files with these extensions will be accepted.
    | Archive formats (.zip, .rar, .tar, .7z) are explicitly NOT allowed for security.
    | Override with comma-separated ALLOWED_EXTENSIONS in .env (optional).
    |
    */
    'allowed_extensions' => $parseCommaSeparatedExtensions(
        'ALLOWED_EXTENSIONS',
        $defaultAllowedExtensions
    ),
    /*
    |--------------------------------------------------------------------------
    | Extension to MIME Type Mapping
    |--------------------------------------------------------------------------
    |
    | An associative array that maps each allowed file extension to one or more
    | corresponding MIME types. This provides a strong validation to ensure that
    | a file's content type (MIME type) matches its declared extension,
    | preventing malicious files (like a script disguised as an image) from being uploaded.
    |
    */
    'extension_mime_map' => [
        // Documents
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xls'  => ['application/vnd.ms-excel'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'ppt'  => ['application/vnd.ms-powerpoint'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        'txt'  => ['text/plain'],
        'csv'  => ['text/csv', 'application/csv', 'text/plain'],
        'xml'  => ['application/xml', 'text/xml'],
        'json' => ['application/json'],
        'pmx'  => ['application/xml', 'text/xml'],

        // Images
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'svg'  => ['image/svg+xml'],

        // Audio
        'mp3'  => ['audio/mpeg'],

        // Video
        'mp4'  => ['video/mp4'],
        'webm' => ['video/webm'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Enable DANGEROUS Validation
    |--------------------------------------------------------------------------
    |
    | Whether to enable dangerous file validation that checks against
    |
    */
    'enable_dangerous_validation' => env('ENABLE_DANGEROUS_VALIDATION', true),

    /*
    |--------------------------------------------------------------------------
    | Enable MIME Type Validation
    |--------------------------------------------------------------------------
    |
    | Whether to enable MIME type validation against allowed_mime_types list
    | AND validate that MIME type corresponds to file extension using extension_mime_map.
    | This provides comprehensive validation to prevent malicious files.
    | Recommended to keep this enabled for security.
    |
    */
    'enable_mime_validation' => env('ENABLE_MIME_VALIDATION', true),

    /*
    |--------------------------------------------------------------------------
    | Enable Extension Validation
    |--------------------------------------------------------------------------
    |
    | Whether to enable basic file extension validation against allowed_extensions list.
    | This validates that the file extension is in the allowed list.
    | Recommended to keep this enabled for security.
    |
    */
    'enable_extension_validation' => env('ENABLE_EXTENSION_VALIDATION', true),

    /*
    |--------------------------------------------------------------------------
    | Security Dangerous File Extensions
    |--------------------------------------------------------------------------
    |
    | Archive formats (.zip, .rar, .tar, .7z, .gz, etc.) are explicitly
    | NOT allowed for security reasons. These file types can contain
    | malicious content and are blocked by default.
    | Override with comma-separated DANGEROUS_EXTENSIONS in .env (optional).
    |
    */
    'dangerous_extensions' => $parseCommaSeparatedExtensions(
        'DANGEROUS_EXTENSIONS',
        $defaultDangerousExtensions
    ),

    /*
    |--------------------------------------------------------------------------
    | Security Dangerous MIME Types
    |--------------------------------------------------------------------------
    |
    | A list of MIME types associated with archives and executables.
    | This provides an additional layer of security to prevent the upload of
    | compressed files or other potentially dangerous content, even if their
    | file extension has been tampered with.
    |
    */
    'dangerous_mime_types' => [
        'application/zip',
        'application/x-rar-compressed',
        'application/x-7z-compressed',
        'application/x-tar',
        'application/gzip',
        'application/x-bzip2',
        'application/x-xz',
        'application/x-lzma',
        'application/vnd.ms-cab-compressed',
        'application/x-iso9660-image',
    ],

    /*
    |--------------------------------------------------------------------------
    | Dangerous Settings File Types
    |--------------------------------------------------------------------------
    |
    | These types are always blocked for settings uploads, even when a
    | setting-specific allowlist includes them.
    |
    */
    'dangerous_settings_extensions' => $dangerousSettingsExtensions,
    'dangerous_settings_mime_types' => [
        'application/x-httpd-php',
        'application/x-php',
        'text/x-php',
        'application/x-sh',
        'text/x-shellscript',
        'application/x-csh',
        'application/x-perl',
        'text/x-python',
        'application/x-python',
        'application/x-jsp',
        'application/x-asp',
    ],
];
