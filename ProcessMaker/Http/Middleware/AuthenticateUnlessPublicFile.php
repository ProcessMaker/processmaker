<?php

namespace ProcessMaker\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\MiddlewareNameResolver;
use Illuminate\Routing\Pipeline;
use Illuminate\Routing\Router;
use ProcessMaker\Models\Media;

/**
 * Lets anonymous users fetch files stored in the file manager's public files request,
 * and runs the normal authenticated stack for every other file.
 */
class AuthenticateUnlessPublicFile
{
    /**
     * Middleware applied when the file is not public.
     */
    protected array $middleware = [
        'auth',
        'session_kill',
        'force_change_password',
        '2fa',
        'can:view,file',
    ];

    public function __construct(private Router $router)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $file = $request->route('file');
        if (!$file instanceof Media) {
            $file = Media::find($file);
        }

        if ($file?->isPublicFile()) {
            return $next($request);
        }

        $middleware = collect($this->middleware)
            ->map(fn ($name) => MiddlewareNameResolver::resolve(
                $name,
                $this->router->getMiddleware(),
                $this->router->getMiddlewareGroups()
            ))
            ->flatten()
            ->all();

        return (new Pipeline(app()))
            ->send($request)
            ->through($middleware)
            ->then($next);
    }
}
