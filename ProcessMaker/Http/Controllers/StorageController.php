<?php

namespace ProcessMaker\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use ProcessMaker\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mime\MimeTypes;

class StorageController extends Controller
{
    private const CACHE_MAX_AGE = 604800; // 1 week in seconds

    /**
     * Serve intentionally public files from the public storage disk.
     *
     * Request uploads and other media stored under numeric IDs are not served here,
     * except files in the file manager's public files request.
     * Those must go through authenticated download routes.
     *
     * @param  Request  $request
     * @param  string  $path  The path to the file in storage/app/public
     *
     * @return BinaryFileResponse
     *
     * @throws NotFoundHttpException
     * @throws AccessDeniedHttpException
     */
    public function serve(Request $request, string $path): BinaryFileResponse
    {
        try {
            $path = $this->validateAndSanitizePath($path);
            $this->assertPubliclyServable($path);

            $disk = Storage::disk('public');

            if (!$this->validateFile($disk, $path)) {
                throw new NotFoundHttpException('File not found or not accessible');
            }

            $metadata = $this->getFileMetadata($disk, $path);

            return $this->createFileResponse($metadata);
        } catch (NotFoundHttpException | AccessDeniedHttpException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error serving file', [
                'path' => $path,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw new NotFoundHttpException('Error serving file');
        }
    }

    /**
     * Validate and sanitize the file path
     *
     * @throws NotFoundHttpException
     */
    private function validateAndSanitizePath(string $path): string
    {
        $path = str_replace(['..', './'], '', $path);
        $path = trim($path, '/');

        // Tenant disk URLs may prefix the path; the public disk root is already tenant-scoped.
        $path = preg_replace('#^tenant_\d+/#', '', $path) ?? $path;

        if ($path === '') {
            throw new NotFoundHttpException('Invalid file path');
        }

        return $path;
    }

    /**
     * Only allow known public prefixes (avatars, branding, tmp, etc.)
     * and media stored in the file manager's public files request.
     *
     * @throws AccessDeniedHttpException
     */
    private function assertPubliclyServable(string $path): void
    {
        $allowedPrefixes = config('filesystems.public_storage_prefixes', [
            'profile',
            'setting',
            'tmp',
            'data_sources',
            'vendor',
        ]);

        $firstSegment = explode('/', $path, 2)[0];

        if (in_array($firstSegment, $allowedPrefixes, true)) {
            return;
        }

        if (ctype_digit($firstSegment) && Media::find($firstSegment)?->isPublicFile()) {
            return;
        }

        throw new AccessDeniedHttpException('This storage path is not publicly accessible');
    }

    /**
     * Validate file exists and is accessible
     *
     * @param  \Illuminate\Filesystem\FilesystemAdapter  $disk
     */
    private function validateFile($disk, string $path): bool
    {
        if (!$disk->exists($path)) {
            return false;
        }

        $fullPath = $disk->path($path);

        return is_file($fullPath) && is_readable($fullPath);
    }

    /**
     * Get file metadata
     *
     * @param  \Illuminate\Filesystem\FilesystemAdapter  $disk
     */
    private function getFileMetadata($disk, string $path): array
    {
        $fullPath = $disk->path($path);
        $mimeTypes = new MimeTypes();

        return [
            'path' => $fullPath,
            'mime_type' => $mimeTypes->guessMimeType($fullPath) ?? 'application/octet-stream',
            'size' => $disk->size($path),
            'last_modified' => $disk->lastModified($path),
        ];
    }

    /**
     * Create file response with proper headers
     */
    private function createFileResponse(array $metadata): BinaryFileResponse
    {
        $response = response()->file($metadata['path'], [
            'Content-Type' => $metadata['mime_type'],
            'Content-Length' => $metadata['size'],
            'Last-Modified' => gmdate('D, d M Y H:i:s', $metadata['last_modified']) . ' GMT',
            'Cache-Control' => 'public, max-age=' . self::CACHE_MAX_AGE,
        ]);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Content-Disposition', 'inline');

        return $response;
    }
}
