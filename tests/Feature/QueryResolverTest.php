<?php

declare(strict_types=1);

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use LaraAttr\Resolvers\QueryResolver;
use LaraAttr\Tests\Fixtures\Models\Post;
use LaraAttr\Tests\Fixtures\Models\User;

beforeEach(function (): void {
    $this->resolver = app(QueryResolver::class);

    Post::query()->create(['title' => 'Alpha',   'body' => 'about apples']);
    Post::query()->create(['title' => 'Bravo',   'body' => 'about bananas']);
    Post::query()->create(['title' => 'Charlie', 'body' => 'about cherries']);
});

it('returns a LengthAwarePaginator when the model declares Paginate', function (): void {
    $request = Request::create('/api/posts');
    $result = $this->resolver->buildIndex(Post::class, $request);

    expect($result)->toBeInstanceOf(LengthAwarePaginator::class);
    expect($result->total())->toBe(3);
});

it('uses the Paginate attribute default per-page value', function (): void {
    // Post fixture: Paginate(perPage: 2, maxPerPage: 5)
    $request = Request::create('/api/posts');
    $result = $this->resolver->buildIndex(Post::class, $request);

    expect($result->perPage())->toBe(2);
});

it('honors per_page from the request', function (): void {
    $request = Request::create('/api/posts?per_page=3');
    $result = $this->resolver->buildIndex(Post::class, $request);

    expect($result->perPage())->toBe(3);
});

it('clamps per_page to maxPerPage', function (): void {
    $request = Request::create('/api/posts?per_page=999');
    $result = $this->resolver->buildIndex(Post::class, $request);

    expect($result->perPage())->toBe(5); // Post fixture maxPerPage
});

it('clamps per_page floor to 1', function (): void {
    $request = Request::create('/api/posts?per_page=0');
    $result = $this->resolver->buildIndex(Post::class, $request);

    expect($result->perPage())->toBe(1);
});

it('ignores non-numeric per_page', function (): void {
    $request = Request::create('/api/posts?per_page=abc');
    $result = $this->resolver->buildIndex(Post::class, $request);

    expect($result->perPage())->toBe(2); // falls back to default
});

it('applies Searchable across all whitelisted columns', function (): void {
    $request = Request::create('/api/posts?search=apples&per_page=10');
    $result = $this->resolver->buildIndex(Post::class, $request);

    expect($result->total())->toBe(1);
    expect($result->items()[0]->title)->toBe('Alpha');
});

it('search hitting the title column also works', function (): void {
    $request = Request::create('/api/posts?search=Charlie&per_page=10');
    $result = $this->resolver->buildIndex(Post::class, $request);

    expect($result->total())->toBe(1);
});

it('applies ascending Sortable correctly', function (): void {
    $request = Request::create('/api/posts?sort=title&per_page=10');
    $result = $this->resolver->buildIndex(Post::class, $request);

    $titles = array_map(fn ($p) => $p->title, $result->items());
    expect($titles)->toBe(['Alpha', 'Bravo', 'Charlie']);
});

it('applies descending Sortable with the - prefix', function (): void {
    $request = Request::create('/api/posts?sort=-title&per_page=10');
    $result = $this->resolver->buildIndex(Post::class, $request);

    $titles = array_map(fn ($p) => $p->title, $result->items());
    expect($titles)->toBe(['Charlie', 'Bravo', 'Alpha']);
});

it('silently drops sort columns outside the whitelist', function (): void {
    // 'body' is searchable but not sortable. The query must succeed.
    $request = Request::create('/api/posts?sort=body&per_page=10');
    $result = $this->resolver->buildIndex(Post::class, $request);

    expect($result->total())->toBe(3); // not 0, not an error
});

it('ignores empty search and empty sort params', function (): void {
    $request = Request::create('/api/posts?search=&sort=&per_page=10');
    $result = $this->resolver->buildIndex(Post::class, $request);

    expect($result->total())->toBe(3); // unfiltered
});

it('returns an Eloquent Collection (not a paginator) when Paginate is absent', function (): void {
    User::query()->create(['name' => 'Test', 'email' => 't@x.com', 'password' => 'p']);

    $request = Request::create('/api/users');
    $result = $this->resolver->buildIndex(User::class, $request);

    expect($result)->toBeInstanceOf(EloquentCollection::class);
    expect($result)->not->toBeInstanceOf(LengthAwarePaginator::class);
    expect($result)->toHaveCount(1);
});

it('combines search, sort, and pagination correctly', function (): void {
    $request = Request::create('/api/posts?search=about&sort=-title&per_page=2');
    $result = $this->resolver->buildIndex(Post::class, $request);

    // All 3 bodies contain "about", first page sorted desc by title.
    expect($result->total())->toBe(3);
    expect($result->perPage())->toBe(2);

    $titles = array_map(fn ($p) => $p->title, $result->items());
    expect($titles)->toBe(['Charlie', 'Bravo']);
});
