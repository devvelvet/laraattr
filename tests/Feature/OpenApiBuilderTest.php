<?php

declare(strict_types=1);

use LaraAttr\Attributes\ApiResource;
use LaraAttr\Attributes\Middleware;
use LaraAttr\Docs\OpenApiBuilder;
use LaraAttr\Tests\Fixtures\Models\Article;
use LaraAttr\Tests\Fixtures\Models\Post;
use LaraAttr\Tests\Fixtures\Models\User;

// Inline fixture so we can test auth-aware spec generation without forcing
// auth middleware onto the User fixture (which would break the v0.1 feature
// tests that don't authenticate). OpenApiBuilder only reads attributes via
// reflection, so this doesn't need to be an Eloquent model — and ModelDiscoverer
// only scans tests/Fixtures/Models, so this class won't pollute discovery.
#[ApiResource(prefix: '/api/secure-things', name: 'secure_things')]
#[Middleware('auth:sanctum')]
final class SecureThingFixture
{
}

beforeEach(function (): void {
    $this->builder = app(OpenApiBuilder::class);
});

it('produces a valid 3.0.3 envelope', function (): void {
    $spec = $this->builder->build([User::class]);

    expect($spec['openapi'])->toBe('3.0.3');
    expect($spec)->toHaveKey('info');
    expect($spec)->toHaveKey('paths');
    expect($spec)->toHaveKey('components');
});

it('lists all CRUD operations for a model with full only', function (): void {
    $spec = $this->builder->build([User::class]);

    expect($spec['paths'])->toHaveKey('/api/users');
    expect($spec['paths'])->toHaveKey('/api/users/{id}');

    expect($spec['paths']['/api/users'])->toHaveKey('get');
    expect($spec['paths']['/api/users'])->toHaveKey('post');
    expect($spec['paths']['/api/users/{id}'])->toHaveKey('get');
    expect($spec['paths']['/api/users/{id}'])->toHaveKey('put');
    expect($spec['paths']['/api/users/{id}'])->toHaveKey('patch');
    expect($spec['paths']['/api/users/{id}'])->toHaveKey('delete');
});

it('builds component schemas from a Schema-attributed model', function (): void {
    $spec = $this->builder->build([User::class]);

    expect($spec['components']['schemas'])->toHaveKey('User');
    expect($spec['components']['schemas'])->toHaveKey('UserRequest');

    $req = $spec['components']['schemas']['UserRequest'];
    expect($req['required'])->toContain('name');
    expect($req['required'])->toContain('email');
    expect($req['properties']['email'])->toMatchArray([
        'type'   => 'string',
        'format' => 'email',
    ]);
    expect($req['properties']['name']['maxLength'])->toBe(255);
});

it('excludes hidden fields from the response component schema', function (): void {
    $spec = $this->builder->build([User::class]);

    $resp = $spec['components']['schemas']['User'];
    $properties = $resp['properties'] ?? [];

    expect($properties)->not->toHaveKey('password');
    expect($properties)->toHaveKey('name');
    expect($properties)->toHaveKey('email');
});

it('emits bearer security when middleware contains auth:*', function (): void {
    $spec = $this->builder->build([SecureThingFixture::class]);

    expect($spec['components']['securitySchemes'])->toHaveKey('bearerAuth');
    expect($spec['paths']['/api/secure-things']['get']['security'])->toBe([['bearerAuth' => []]]);
    expect($spec['paths']['/api/secure-things/{id}']['delete']['security'])->toBe([['bearerAuth' => []]]);
});

it('does NOT emit security when no auth middleware is declared', function (): void {
    $spec = $this->builder->build([User::class]);

    expect($spec['components'] ?? [])->not->toHaveKey('securitySchemes');
    expect($spec['paths']['/api/users']['get'] ?? [])->not->toHaveKey('security');
});

it('emits a 422 validation error response on store and update', function (): void {
    $spec = $this->builder->build([User::class]);

    expect($spec['paths']['/api/users']['post']['responses'])->toHaveKey('422');
    expect($spec['paths']['/api/users/{id}']['put']['responses'])->toHaveKey('422');

    $error = $spec['paths']['/api/users']['post']['responses']['422'];
    expect($error['content']['application/json']['schema']['properties'])
        ->toHaveKeys(['message', 'errors']);
});

it('adds query parameters from Searchable, Sortable, and Paginate', function (): void {
    $spec = $this->builder->build([Post::class]);

    $params = $spec['paths']['/api/posts']['get']['parameters'];
    $names = array_column($params, 'name');

    expect($names)->toContain('search');
    expect($names)->toContain('sort');
    expect($names)->toContain('page');
    expect($names)->toContain('per_page');
});

it('uses the paginated wrapper schema for paginated index responses', function (): void {
    $spec = $this->builder->build([Post::class]);

    $schema = $spec['paths']['/api/posts']['get']['responses']['200']['content']['application/json']['schema'];
    expect($schema['type'])->toBe('object');
    expect($schema['properties'])->toHaveKeys(['data', 'current_page', 'per_page', 'total']);
    expect($schema['properties']['data']['type'])->toBe('array');
});

it('respects ApiResource only filter — Post only exposes index', function (): void {
    $spec = $this->builder->build([Post::class]);

    expect($spec['paths']['/api/posts'])->toHaveKey('get');
    expect($spec['paths']['/api/posts'] ?? [])->not->toHaveKey('post');
    expect($spec['paths'] ?? [])->not->toHaveKey('/api/posts/{id}');
});

it('adds the restore path for SoftDelete models', function (): void {
    $spec = $this->builder->build([Article::class]);

    expect($spec['paths'])->toHaveKey('/api/articles/{id}/restore');
    expect($spec['paths']['/api/articles/{id}/restore'])->toHaveKey('post');
});

it('builds spec across multiple models in one call', function (): void {
    $spec = $this->builder->build([User::class, Post::class, Article::class]);

    expect($spec['paths'])->toHaveKeys([
        '/api/users',
        '/api/users/{id}',
        '/api/posts',
        '/api/articles',
        '/api/articles/{id}',
        '/api/articles/{id}/restore',
    ]);
    expect($spec['components']['schemas'])->toHaveKeys([
        'User', 'UserRequest', 'Post', 'Article',
    ]);
});
