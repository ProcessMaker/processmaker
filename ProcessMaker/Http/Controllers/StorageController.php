<?php

namespace ProcessMaker\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use ProcessMaker\Events\FilesDownloaded;
use ProcessMaker\Models\Media;
use ProcessMaker\Models\ProcessRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mime\MimeTypes;

class StorageController extends Controller
{
    private const CACHE_MAX_AGE = 604800; // 1 week in seconds

    /**
     * Serve files from the public storage disk.
     *
     * Allowlisted prefixes and file manager public files are served without authentication.
     * Historical request/draft URLs under /storage/{mediaId}/... are served when the
     * caller is authenticated and allowed by MediaPolicy::view.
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
            $media = $this->authorizePath($request, $path);
            $isPrivateMedia = $media && !$media->isPublicFile();

            $disk = Storage::disk('public');

            if (!$this->validateFile($disk, $path)) {
                throw new NotFoundHttpException('File not found or not accessible');
            }

            $metadata = $this->getFileMetadata($disk, $path);

            if ($isPrivateMedia && !empty($media->file_name)) {
                $processRequest = $media->process_request_id
                    ? ProcessRequest::find($media->process_request_id)
                    : null;
                FilesDownloaded::dispatch($media, $processRequest);
            }

            return $this->createFileResponse($metadata, $isPrivateMedia);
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
     * Allow public prefixes, public file-manager media, and authorized request media.
     *
     * @throws AccessDeniedHttpException
     */
    private function authorizePath(Request $request, string $path): ?Media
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
            return null;
        }

        if (!ctype_digit($firstSegment)) {
            throw new AccessDeniedHttpException('This storage path is not publicly accessible');
        }

        $media = Media::find($firstSegment);

        // Hide whether a private numeric path exists.
        if (!$media || !$this->pathBelongsToMedia($path, $media)) {
            throw new AccessDeniedHttpException('This storage path is not publicly accessible');
        }

        if ($media->isPublicFile()) {
            return $media;
        }

        $user = $request->user();
        if (!$user || !$user->can('view', $media)) {
            throw new AccessDeniedHttpException('This storage path is not publicly accessible');
        }

        return $media;
    }

    /**
     * Ensure the requested path is the media file or one of its derived images.
     */
    private function pathBelongsToMedia(string $path, Media $media): bool
    {
        $prefix = $media->id . '/';
        if (!str_starts_with($path, $prefix)) {
            return false;
        }

        $relative = substr($path, strlen($prefix));

        if ($relative === $media->file_name) {
            return true;
        }

        return str_starts_with($relative, 'c/')
            || str_starts_with($relative, 'cri/')
            || str_starts_with($relative, '/cri/');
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
    private function createFileResponse(array $metadata, bool $isPrivateMedia = false): BinaryFileResponse
    {
        $cacheControl = $isPrivateMedia
            ? 'private, no-store'
            : 'public, max-age=' . self::CACHE_MAX_AGE;

        $response = response()->file($metadata['path'], [
            'Content-Type' => $metadata['mime_type'],
            'Content-Length' => $metadata['size'],
            'Last-Modified' => gmdate('D, d M Y H:i:s', $metadata['last_modified']) . ' GMT',
        ]);

        if ($isPrivateMedia) {
            $response->setPrivate();
        }

        $response->headers->set('Cache-Control', $cacheControl);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Content-Disposition', 'inline');

        return $response;
    }
}
