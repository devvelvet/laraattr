<?php

declare(strict_types=1);

use LaraAttr\Tests\Fixtures\Models\Article;

it('returns MISS on first GET and HIT on the second', function (): void {
    Article::query()->create(['title' => 'A', 'body' => 'a body']);
    Article::query()->create(['title' => 'B', 'body' => 'b body']);

    $first = $this->getJson('/api/articles')->assertOk();
    expect($first->headers->get('X-Cache'))->toBe('MISS');

    $second = $this->getJson('/api/articles')->assertOk();
    expect($second->headers->get('X-Cache'))->toBe('HIT');
    expect($second->json())->toBe($first->json());
});

it('serves stale data when rows change without going through the API', function (): void {
    Article::query()->create(['title' => 'A', 'body' => 'a body']);

    $this->getJson('/api/articles')->assertOk(); // MISS, populates cache

    // Direct DB write — bypasses controller, so no version bump.
    Article::query()->create(['title' => 'B', 'body' => 'b body']);

    $second = $this->getJson('/api/articles')->assertOk();
    expect($second->headers->get('X-Cache'))->toBe('HIT');
    expect($second->json())->toHaveCount(1); // still cached snapshot
});

it('invalidates cache after a store via the API', function (): void {
    Article::query()->create(['title' => 'A', 'body' => 'a body']);

    $this->getJson('/api/articles')->assertOk(); // MISS
    $this->getJson('/api/articles')->assertOk(); // HIT

    $this->postJson('/api/articles', ['title' => 'B', 'body' => 'b body'])->assertCreated();

    $third = $this->getJson('/api/articles')->assertOk();
    expect($third->headers->get('X-Cache'))->toBe('MISS');
    expect($third->json())->toHaveCount(2);
});

it('invalidates cache after an update', function (): void {
    $article = Article::query()->create(['title' => 'A', 'body' => 'a body']);

    $this->getJson('/api/articles')->assertOk(); // MISS
    $this->getJson('/api/articles')->assertOk(); // HIT

    $this->putJson("/api/articles/{$article->id}", ['title' => 'A2', 'body' => 'a body'])
        ->assertOk();

    $after = $this->getJson('/api/articles')->assertOk();
    expect($after->headers->get('X-Cache'))->toBe('MISS');
    expect($after->json('0.title'))->toBe('A2');
});

it('invalidates cache after a destroy', function (): void {
    $article = Article::query()->create(['title' => 'A', 'body' => 'a body']);
    Article::query()->create(['title' => 'B', 'body' => 'b body']);

    $this->getJson('/api/articles')->assertOk(); // MISS
    $this->getJson('/api/articles')->assertOk(); // HIT

    $this->deleteJson("/api/articles/{$article->id}")->assertNoContent();

    $after = $this->getJson('/api/articles')->assertOk();
    expect($after->headers->get('X-Cache'))->toBe('MISS');
    expect($after->json())->toHaveCount(1);
});

it('caches show responses separately from index', function (): void {
    $article = Article::query()->create(['title' => 'A', 'body' => 'a body']);

    $idxFirst = $this->getJson('/api/articles')->assertOk();
    expect($idxFirst->headers->get('X-Cache'))->toBe('MISS');

    $showFirst = $this->getJson("/api/articles/{$article->id}")->assertOk();
    expect($showFirst->headers->get('X-Cache'))->toBe('MISS'); // distinct URL = distinct key

    $showSecond = $this->getJson("/api/articles/{$article->id}")->assertOk();
    expect($showSecond->headers->get('X-Cache'))->toBe('HIT');
});

it('keys cache separately per query string', function (): void {
    Article::query()->create(['title' => 'A', 'body' => 'a body']);

    $a = $this->getJson('/api/articles?filter=foo')->assertOk();
    $b = $this->getJson('/api/articles?filter=bar')->assertOk();

    expect($a->headers->get('X-Cache'))->toBe('MISS');
    expect($b->headers->get('X-Cache'))->toBe('MISS'); // different URL → different key
});
