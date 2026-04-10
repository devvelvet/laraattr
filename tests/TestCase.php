<?php

declare(strict_types=1);

namespace LaraAttr\Tests;

use LaraAttr\LaraAttrServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** @return array<int, class-string> */
    protected function getPackageProviders($app): array
    {
        return [LaraAttrServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        // Array driver gives us a clean cache per test (testbench rebuilds
        // the app between tests, so the in-process array store is reset).
        $app['config']->set('cache.default', 'array');

        $app['config']->set('laraattr.models', [
            __DIR__.'/Fixtures/Models' => 'LaraAttr\\Tests\\Fixtures\\Models',
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }
}
