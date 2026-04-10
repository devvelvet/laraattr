<?php

declare(strict_types=1);

namespace LaraAttr\Resolvers;

use Illuminate\Support\Facades\Route;
use LaraAttr\Attributes\ApiResource;
use LaraAttr\Attributes\Middleware;
use LaraAttr\Attributes\SoftDelete;
use LaraAttr\Http\GenericCrudController;
use ReflectionClass;

final class RouteResolver
{
    /** @param array<int, class-string> $modelClasses */
    public function register(array $modelClasses): void
    {
        foreach ($modelClasses as $modelClass) {
            $this->registerModel($modelClass);
        }

        // Laravel's RouteCollection populates its named-route lookup at the
        // moment a route is *added* to the collection, using `$action['as']`
        // at that instant. But `->name('index')` chains modify the action
        // AFTER the route has already been added — so the lookup ends up
        // with the group name prefix as the key (e.g. 'users.') instead of
        // the final name ('users.index'). The result: Route::has(),
        // Route::getRoutes()->getByName(), and the route() helper all fail
        // to find LaraAttr's auto-registered routes.
        //
        // Refreshing here is the supported fix — it iterates the current
        // collection and rebuilds the name → route map from each route's
        // *current* name. Idempotent and cheap.
        Route::getRoutes()->refreshNameLookups();
    }

    /** @param class-string $modelClass */
    private function registerModel(string $modelClass): void
    {
        $reflection = new ReflectionClass($modelClass);

        /** @var ApiResource $apiResource */
        $apiResource = $reflection->getAttributes(ApiResource::class)[0]->newInstance();

        $middleware = [];
        foreach ($reflection->getAttributes(Middleware::class) as $attr) {
            /** @var Middleware $instance */
            $instance = $attr->newInstance();
            $middleware = array_merge($middleware, $instance->middleware);
        }

        $prefix         = trim($apiResource->prefix, '/');
        $name           = $apiResource->name ?? str_replace('/', '.', $prefix);
        $only           = $apiResource->only;
        $hasSoftDelete  = $reflection->getAttributes(SoftDelete::class) !== [];
        $controller     = GenericCrudController::class;

        // Routes use [Controller::class, 'method'] action references — NOT
        // closures — so the resulting routes are fully serializable and the
        // user can run `php artisan route:cache` without losing LaraAttr
        // routes. The model class is passed to the controller via a route
        // default (`_modelClass`), which Laravel injects into the action
        // method's `$_modelClass` parameter automatically.
        Route::middleware($middleware)
            ->prefix($prefix)
            ->name($name.'.')
            ->group(function () use ($modelClass, $only, $hasSoftDelete, $controller): void {
                if (in_array('index', $only, true)) {
                    Route::get('/', [$controller, 'index'])
                        ->defaults('_modelClass', $modelClass)
                        ->name('index');
                }

                if (in_array('store', $only, true)) {
                    Route::post('/', [$controller, 'store'])
                        ->defaults('_modelClass', $modelClass)
                        ->name('store');
                }

                if (in_array('show', $only, true)) {
                    Route::get('/{id}', [$controller, 'show'])
                        ->defaults('_modelClass', $modelClass)
                        ->name('show');
                }

                if (in_array('update', $only, true)) {
                    Route::match(['put', 'patch'], '/{id}', [$controller, 'update'])
                        ->defaults('_modelClass', $modelClass)
                        ->name('update');
                }

                if (in_array('destroy', $only, true)) {
                    Route::delete('/{id}', [$controller, 'destroy'])
                        ->defaults('_modelClass', $modelClass)
                        ->name('destroy');
                }

                if ($hasSoftDelete) {
                    Route::post('/{id}/restore', [$controller, 'restore'])
                        ->defaults('_modelClass', $modelClass)
                        ->name('restore');
                }
            });
    }
}
