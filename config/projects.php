<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Lazy project assets cache on model save
    |--------------------------------------------------------------------------
    |
    | When true, Process/Screen/Script lifecycle hooks only invalidate the
    | current user's project-assets cache (rebuilt on the next authorize read).
    | When false, hooks eagerly rebuild the cache (legacy behaviour).
    |
    | Enable with PROJECT_LAZY_PROJECT_ASSETS_CACHE=true (e.g. MCP-heavy writes).
    |
    */

    'lazy_project_assets_cache_on_model_save' => filter_var(
        env('PROJECT_LAZY_PROJECT_ASSETS_CACHE', false),
        FILTER_VALIDATE_BOOLEAN
    ),
];
