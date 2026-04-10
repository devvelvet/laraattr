<?php

declare(strict_types=1);

namespace LaraAttr;

use Illuminate\Support\ServiceProvider;
use LaraAttr\Console\GenerateDocsCommand;
use LaraAttr\Docs\OpenApiBuilder;
use LaraAttr\Docs\RuleConverter;
use LaraAttr\Resolvers\ModelDiscoverer;
use LaraAttr\Resolvers\QueryResolver;
use LaraAttr\Resolvers\RouteResolver;
use LaraAttr\Resolvers\SchemaResolver;

final class LaraAttrServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/laraattr.php', 'laraattr');

        $this->app->singleton(SchemaResolver::class);
        $this->app->singleton(QueryResolver::class);
        $this->app->singleton(ModelDiscoverer::class);
        $this->app->singleton(RouteResolver::class);
        $this->app->singleton(RuleConverter::class);
        $this->app->singleton(OpenApiBuilder::class);
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/laraattr.php' => config_path('laraattr.php'),
        ], 'laraattr-config');

        $this->registerRoutes();

        if ($this->app->runningInConsole()) {
            $this->commands([
                GenerateDocsCommand::class,
            ]);
        }
    }

    private function registerRoutes(): void
    {
        // Routes are cached → Laravel will load them from the cache file and
        // we must not register them again (would cause duplicate-name errors).
        if ($this->app->routesAreCached()) {
            return;
        }

        /** @var array<string, string> $map */
        $map = config('laraattr.models', []);

        if ($map === []) {
            return;
        }

        $models = $this->app->make(ModelDiscoverer::class)->discover($map);

        if ($models === []) {
            return;
        }

        $this->app->make(RouteResolver::class)->register($models);
    }
}
