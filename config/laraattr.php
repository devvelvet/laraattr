<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Model paths
    |--------------------------------------------------------------------------
    |
    | Map of filesystem paths to PSR-4 namespaces. LaraAttr scans these
    | locations for Eloquent models that declare the #[ApiResource] attribute
    | and registers REST routes for them automatically.
    |
    */
    'models' => [
        app_path('Models') => 'App\\Models',
    ],
];
