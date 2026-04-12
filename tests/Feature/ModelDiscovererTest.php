<?php

declare(strict_types=1);

use LaraAttr\Resolvers\ModelDiscoverer;
use LaraAttr\Tests\Fixtures\Models\Article;
use LaraAttr\Tests\Fixtures\Models\Post;
use LaraAttr\Tests\Fixtures\Models\User;
use LaraAttr\Tests\Fixtures\Models\Vendor;

beforeEach(function (): void {
    $this->discoverer = app(ModelDiscoverer::class);
});

it('discovers all models with #[ApiResource] in the configured path', function (): void {
    $models = $this->discoverer->discover([
        __DIR__.'/../Fixtures/Models' => 'LaraAttr\\Tests\\Fixtures\\Models',
    ]);

    expect($models)->toContain(User::class);
    expect($models)->toContain(Post::class);
    expect($models)->toContain(Article::class);
    expect($models)->toContain(Vendor::class);
    expect($models)->toHaveCount(4);
});

it('skips classes without #[ApiResource] when walking a broader tree', function (): void {
    // Scanning tests/Fixtures hits Schemas/, Events/, Resources/, and
    // migrations/ on top of Models/. None of those declare #[ApiResource]
    // (VendorProfile is a plain relation target, helper classes, and
    // anonymous-class migration files), so the count must still be 4.
    $models = $this->discoverer->discover([
        __DIR__.'/../Fixtures' => 'LaraAttr\\Tests\\Fixtures',
    ]);

    expect($models)->toContain(User::class);
    expect($models)->toContain(Post::class);
    expect($models)->toContain(Article::class);
    expect($models)->toHaveCount(4);
});

it('returns an empty array when the path does not exist', function (): void {
    $models = $this->discoverer->discover([
        '/this/path/definitely/does/not/exist' => 'Foo\\Bar',
    ]);

    expect($models)->toBe([]);
});

it('returns an empty array when no paths are configured', function (): void {
    expect($this->discoverer->discover([]))->toBe([]);
});

it('walks multiple paths and silently skips missing ones', function (): void {
    $models = $this->discoverer->discover([
        __DIR__.'/../Fixtures/Models' => 'LaraAttr\\Tests\\Fixtures\\Models',
        '/nonexistent/dir'            => 'Bogus\\Namespace',
    ]);

    expect($models)->toContain(User::class);
    expect($models)->toHaveCount(4);
});

it('produces fully-qualified class names that are loadable', function (): void {
    $models = $this->discoverer->discover([
        __DIR__.'/../Fixtures/Models' => 'LaraAttr\\Tests\\Fixtures\\Models',
    ]);

    foreach ($models as $class) {
        expect(class_exists($class))->toBeTrue();
    }
});

it('handles trailing slashes in the base path', function (): void {
    // Make sure the path normalization in classFromFile() doesn't double-slash
    // or strip too much when the user passes a trailing separator.
    $models = $this->discoverer->discover([
        __DIR__.'/../Fixtures/Models/' => 'LaraAttr\\Tests\\Fixtures\\Models\\',
    ]);

    expect($models)->toHaveCount(4);
});
