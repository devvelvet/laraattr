<?php

declare(strict_types=1);

use LaraAttr\Tests\Fixtures\Models\Post;

function seedPosts(): void
{
    $rows = [
        ['title' => 'Alpha',   'body' => 'about apples',  'created_at' => '2024-01-01 00:00:00'],
        ['title' => 'Bravo',   'body' => 'about bananas', 'created_at' => '2024-01-02 00:00:00'],
        ['title' => 'Charlie', 'body' => 'about cherries','created_at' => '2024-01-03 00:00:00'],
        ['title' => 'Delta',   'body' => 'about dates',   'created_at' => '2024-01-04 00:00:00'],
        ['title' => 'Echo',    'body' => 'about apples',  'created_at' => '2024-01-05 00:00:00'],
    ];

    foreach ($rows as $row) {
        Post::query()->create([
            'title'      => $row['title'],
            'body'       => $row['body'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['created_at'],
        ]);
    }
}

it('paginates the index with the configured per_page', function (): void {
    seedPosts();

    $response = $this->getJson('/api/posts')->assertOk();

    expect($response->json('per_page'))->toBe(2);
    expect($response->json('total'))->toBe(5);
    expect($response->json('current_page'))->toBe(1);
    expect($response->json('data'))->toHaveCount(2);
});

it('honors the per_page query parameter', function (): void {
    seedPosts();

    $response = $this->getJson('/api/posts?per_page=3')->assertOk();

    expect($response->json('per_page'))->toBe(3);
    expect($response->json('data'))->toHaveCount(3);
});

it('clamps per_page to maxPerPage', function (): void {
    seedPosts();

    $response = $this->getJson('/api/posts?per_page=999')->assertOk();

    // Paginate(maxPerPage: 5) — fixture has 5 rows, all on one page.
    expect($response->json('per_page'))->toBe(5);
    expect($response->json('data'))->toHaveCount(5);
});

it('navigates to the second page', function (): void {
    seedPosts();

    $response = $this->getJson('/api/posts?page=2')->assertOk();

    expect($response->json('current_page'))->toBe(2);
    expect($response->json('data'))->toHaveCount(2);
});

it('searches across whitelisted columns', function (): void {
    seedPosts();

    $response = $this->getJson('/api/posts?search=apples&per_page=10')->assertOk();

    // "Alpha" (body about apples) and "Echo" (body about apples).
    expect($response->json('total'))->toBe(2);
    $titles = array_column($response->json('data'), 'title');
    sort($titles);
    expect($titles)->toBe(['Alpha', 'Echo']);
});

it('search also matches the title column', function (): void {
    seedPosts();

    $response = $this->getJson('/api/posts?search=Charlie')->assertOk();

    expect($response->json('total'))->toBe(1);
    expect($response->json('data.0.title'))->toBe('Charlie');
});

it('sorts ascending by a whitelisted column', function (): void {
    seedPosts();

    $response = $this->getJson('/api/posts?sort=title&per_page=10')->assertOk();

    $titles = array_column($response->json('data'), 'title');
    expect($titles)->toBe(['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo']);
});

it('sorts descending with the - prefix', function (): void {
    seedPosts();

    $response = $this->getJson('/api/posts?sort=-title&per_page=10')->assertOk();

    $titles = array_column($response->json('data'), 'title');
    expect($titles)->toBe(['Echo', 'Delta', 'Charlie', 'Bravo', 'Alpha']);
});

it('silently ignores sort columns not in the whitelist', function (): void {
    seedPosts();

    // 'body' is searchable but NOT sortable — should be dropped, falling back
    // to the database's default order (insertion order on sqlite).
    $response = $this->getJson('/api/posts?sort=body&per_page=10')->assertOk();

    $titles = array_column($response->json('data'), 'title');
    expect($titles)->toBe(['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo']);
});

it('combines search, sort, and pagination', function (): void {
    seedPosts();

    $response = $this->getJson('/api/posts?search=about&sort=-title&per_page=3')->assertOk();

    expect($response->json('total'))->toBe(5);          // all 5 bodies contain "about"
    expect($response->json('per_page'))->toBe(3);
    expect($response->json('data'))->toHaveCount(3);

    $titles = array_column($response->json('data'), 'title');
    expect($titles)->toBe(['Echo', 'Delta', 'Charlie']); // first page of desc-by-title
});
