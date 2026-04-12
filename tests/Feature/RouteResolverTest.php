<?php

declare(strict_types=1);

use Illuminate\Routing\Route as RouteObject;
use Illuminate\Support\Facades\Route;
use LaraAttr\Attributes\ApiResource;
use LaraAttr\Attributes\Middleware;
use LaraAttr\Attributes\SoftDelete;
use LaraAttr\Http\GenericCrudController;
use LaraAttr\Resolvers\RouteResolver;

// Inline fixtures — none of these are in tests/Fixtures/Models so the
// ServiceProvider's auto-discovery does not pick them up. Each test calls
// RouteResolver::register() directly with the class it cares about, and
// inspects the resulting Route collection by name.

#[ApiResource(prefix: '/api/rrtest/full', name: 'rrtest_full')]
final class RRFullFixture
{
}

#[ApiResource(prefix: '/api/rrtest/limited', name: 'rrtest_limited', only: ['index', 'show'])]
final class RRLimitedFixture
{
}

#[ApiResource(prefix: '/api/rrtest/auth', name: 'rrtest_auth')]
#[Middleware(['auth:sanctum', 'throttle:60,1'])]
final class RRAuthFixture
{
}

#[ApiResource(prefix: '/api/rrtest/multi-mw', name: 'rrtest_multi_mw')]
#[Middleware('auth:sanctum')]
#[Middleware('verified')]
final class RRMultiMiddlewareFixture
{
}

#[ApiResource(prefix: '/api/rrtest/soft', name: 'rrtest_soft')]
#[SoftDelete]
final class RRSoftDeleteFixture
{
}

#[ApiResource(prefix: '/api/rrtest/derived')]
final class RRDerivedNameFixture
{
}

#[ApiResource(prefix: '/api/rrtest/scoped', name: 'rrtest_scoped')]
#[Middleware('auth:sanctum', only: ['store', 'update', 'destroy'])]
#[Middleware('throttle:60,1')]
final class RRScopedMiddlewareFixture
{
}

#[ApiResource(prefix: '/api/rrtest/except', name: 'rrtest_except')]
#[Middleware('signed', except: ['index'])]
final class RRExceptMiddlewareFixture
{
}

beforeEach(function (): void {
    $this->resolver = app(RouteResolver::class);
});

it('registers all five CRUD routes for a default model', function (): void {
    $this->resolver->register([RRFullFixture::class]);

    expect(Route::has('rrtest_full.index'))->toBeTrue();
    expect(Route::has('rrtest_full.store'))->toBeTrue();
    expect(Route::has('rrtest_full.show'))->toBeTrue();
    expect(Route::has('rrtest_full.update'))->toBeTrue();
    expect(Route::has('rrtest_full.destroy'))->toBeTrue();
});

it('binds the right HTTP verbs to the right URIs', function (): void {
    $this->resolver->register([RRFullFixture::class]);

    /** @var RouteObject $index */
    $index = Route::getRoutes()->getByName('rrtest_full.index');
    expect($index->methods())->toContain('GET');
    expect($index->uri())->toBe('api/rrtest/full');

    $show = Route::getRoutes()->getByName('rrtest_full.show');
    expect($show->methods())->toContain('GET');
    expect($show->uri())->toBe('api/rrtest/full/{id}');

    $store = Route::getRoutes()->getByName('rrtest_full.store');
    expect($store->methods())->toContain('POST');

    $update = Route::getRoutes()->getByName('rrtest_full.update');
    expect($update->methods())->toContain('PUT');
    expect($update->methods())->toContain('PATCH');

    $destroy = Route::getRoutes()->getByName('rrtest_full.destroy');
    expect($destroy->methods())->toContain('DELETE');
});

it('respects the only filter and skips excluded actions', function (): void {
    $this->resolver->register([RRLimitedFixture::class]);

    expect(Route::has('rrtest_limited.index'))->toBeTrue();
    expect(Route::has('rrtest_limited.show'))->toBeTrue();
    expect(Route::has('rrtest_limited.store'))->toBeFalse();
    expect(Route::has('rrtest_limited.update'))->toBeFalse();
    expect(Route::has('rrtest_limited.destroy'))->toBeFalse();
});

it('applies all middleware from a single Middleware attribute', function (): void {
    $this->resolver->register([RRAuthFixture::class]);

    /** @var RouteObject $route */
    $route = Route::getRoutes()->getByName('rrtest_auth.index');
    $middleware = $route->gatherMiddleware();

    expect($middleware)->toContain('auth:sanctum');
    expect($middleware)->toContain('throttle:60,1');
});

it('flattens repeated Middleware attributes in declaration order', function (): void {
    $this->resolver->register([RRMultiMiddlewareFixture::class]);

    /** @var RouteObject $route */
    $route = Route::getRoutes()->getByName('rrtest_multi_mw.index');
    $middleware = $route->gatherMiddleware();

    expect($middleware)->toContain('auth:sanctum');
    expect($middleware)->toContain('verified');
});

it('registers the restore route for SoftDelete models', function (): void {
    $this->resolver->register([RRSoftDeleteFixture::class]);

    expect(Route::has('rrtest_soft.restore'))->toBeTrue();

    /** @var RouteObject $restore */
    $restore = Route::getRoutes()->getByName('rrtest_soft.restore');
    expect($restore->methods())->toContain('POST');
    expect($restore->uri())->toBe('api/rrtest/soft/{id}/restore');
});

it('does NOT register the restore route without the SoftDelete attribute', function (): void {
    $this->resolver->register([RRFullFixture::class]);

    expect(Route::has('rrtest_full.restore'))->toBeFalse();
});

it('derives the route name from the prefix when ApiResource.name is null', function (): void {
    $this->resolver->register([RRDerivedNameFixture::class]);

    // prefix '/api/rrtest/derived' → name 'api.rrtest.derived'
    expect(Route::has('api.rrtest.derived.index'))->toBeTrue();
    expect(Route::has('api.rrtest.derived.show'))->toBeTrue();
});

it('produces cacheable routes — actions are controller refs, not closures', function (): void {
    $this->resolver->register([RRFullFixture::class]);

    // Every action should be `[Controller::class, 'method']`, never a Closure.
    // This is what makes `php artisan route:cache` work without losing
    // LaraAttr's auto-registered routes.
    foreach (['index', 'store', 'show', 'update', 'destroy'] as $action) {
        $route = Route::getRoutes()->getByName("rrtest_full.$action");
        expect($route)->not->toBeNull();

        $uses = $route->getAction('uses');
        expect($uses)->not->toBeInstanceOf(\Closure::class);
        expect((string) $uses)->toContain(GenericCrudController::class);
    }
});

it('scopes middleware by action via the only parameter', function (): void {
    $this->resolver->register([RRScopedMiddlewareFixture::class]);

    // index is public (only throttle)
    $index = Route::getRoutes()->getByName('rrtest_scoped.index');
    $indexMw = $index->gatherMiddleware();
    expect($indexMw)->toContain('throttle:60,1');
    expect($indexMw)->not->toContain('auth:sanctum');

    // store/update/destroy require auth
    foreach (['store', 'update', 'destroy'] as $action) {
        $route = Route::getRoutes()->getByName("rrtest_scoped.$action");
        $mw = $route->gatherMiddleware();
        expect($mw)->toContain('auth:sanctum');
        expect($mw)->toContain('throttle:60,1');
    }

    // show is public (neither scoped middleware applies)
    $show = Route::getRoutes()->getByName('rrtest_scoped.show');
    $showMw = $show->gatherMiddleware();
    expect($showMw)->toContain('throttle:60,1');
    expect($showMw)->not->toContain('auth:sanctum');
});

it('excludes the listed actions via the except parameter', function (): void {
    $this->resolver->register([RRExceptMiddlewareFixture::class]);

    $index = Route::getRoutes()->getByName('rrtest_except.index')->gatherMiddleware();
    expect($index)->not->toContain('signed');

    foreach (['store', 'show', 'update', 'destroy'] as $action) {
        $mw = Route::getRoutes()->getByName("rrtest_except.$action")->gatherMiddleware();
        expect($mw)->toContain('signed');
    }
});

it('passes the model class to the controller via the _modelClass route default', function (): void {
    $this->resolver->register([RRFullFixture::class]);

    $route = Route::getRoutes()->getByName('rrtest_full.index');
    $defaults = $route->defaults;

    expect($defaults)->toHaveKey('_modelClass');
    expect($defaults['_modelClass'])->toBe(RRFullFixture::class);
});
