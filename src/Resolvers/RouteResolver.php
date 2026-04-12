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

        /** @var array<int, Middleware> $middlewareAttrs */
        $middlewareAttrs = array_map(
            static fn ($attr) => $attr->newInstance(),
            $reflection->getAttributes(Middleware::class),
        );

        $prefix         = trim($apiResource->prefix, '/');
        $name           = $apiResource->name ?? str_replace('/', '.', $prefix);
        $only           = $apiResource->only;
        $hasSoftDelete  = $reflection->getAttributes(SoftDelete::class) !== [];
        $controller     = GenericCrudController::class;

        // Per-action middleware: each attribute declares which actions it
        // applies to (empty `only` = all). Middleware is attached to the
        // individual route rather than the group so different actions can
        // have different chains (public index, auth'd update, etc.).
        //
        // Routes use [Controller::class, 'method'] action references — NOT
        // closures — so the resulting routes are fully serializable and the
        // user can run `php artisan route:cache` without losing LaraAttr
        // routes. The model class is passed to the controller via a route
        // default (`_modelClass`), which Laravel injects into the action
        // method's `$_modelClass` parameter automatically.
        Route::prefix($prefix)
            ->name($name.'.')
            ->group(function () use ($modelClass, $only, $hasSoftDelete, $controller, $middlewareAttrs): void {
                $attach = function (\Illuminate\Routing\Route $route, string $action) use ($modelClass, $middlewareAttrs): void {
                    $route
                        ->defaults('_modelClass', $modelClass)
                        ->name($action)
                        ->middleware($this->middlewareFor($middlewareAttrs, $action));
                };

                if (in_array('index', $only, true)) {
                    $attach(Route::get('/', [$controller, 'index']), 'index');
                }

                if (in_array('store', $only, true)) {
                    $attach(Route::post('/', [$controller, 'store']), 'store');
                }

                if (in_array('show', $only, true)) {
                    $attach(Route::get('/{id}', [$controller, 'show']), 'show');
                }

                if (in_array('update', $only, true)) {
                    $attach(Route::match(['put', 'patch'], '/{id}', [$controller, 'update']), 'update');
                }

                if (in_array('destroy', $only, true)) {
                    $attach(Route::delete('/{id}', [$controller, 'destroy']), 'destroy');
                }

                if ($hasSoftDelete) {
                    $attach(Route::post('/{id}/restore', [$controller, 'restore']), 'restore');
                }
            });
    }

    /**
     * Flattens every Middleware attribute whose scope includes the given
     * action, preserving declaration order.
     *
     * @param  array<int, Middleware> $attrs
     * @return array<int, string>
     */
    private function middlewareFor(array $attrs, string $action): array
    {
        $out = [];
        foreach ($attrs as $attr) {
            if (! $attr->appliesTo($action)) {
                continue;
            }
            foreach ($attr->middleware as $m) {
                $out[] = $m;
            }
        }

        return $out;
    }
}
