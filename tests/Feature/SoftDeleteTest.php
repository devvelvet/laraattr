<?php

declare(strict_types=1);

use LaraAttr\Tests\Fixtures\Models\Article;

it('soft deletes via DELETE instead of removing the row', function (): void {
    $article = Article::query()->create(['title' => 'A', 'body' => 'a body']);

    $this->deleteJson("/api/articles/{$article->id}")->assertNoContent();

    expect(Article::query()->find($article->id))->toBeNull();
    expect(Article::withTrashed()->find($article->id))->not->toBeNull();
    expect(Article::withTrashed()->find($article->id)->trashed())->toBeTrue();
});

it('hides soft-deleted rows from index', function (): void {
    $kept = Article::query()->create(['title' => 'A', 'body' => 'a body']);
    $gone = Article::query()->create(['title' => 'B', 'body' => 'b body']);
    $gone->delete();

    $response = $this->getJson('/api/articles')->assertOk();

    expect($response->json())->toHaveCount(1);
    expect($response->json('0.id'))->toBe($kept->id);
});

it('returns 404 when showing a soft-deleted row', function (): void {
    $article = Article::query()->create(['title' => 'A', 'body' => 'a body']);
    $article->delete();

    $this->getJson("/api/articles/{$article->id}")->assertNotFound();
});

it('restores a soft-deleted row via POST /{id}/restore', function (): void {
    $article = Article::query()->create(['title' => 'A', 'body' => 'a body']);
    $article->delete();

    $response = $this->postJson("/api/articles/{$article->id}/restore")->assertOk();

    expect($response->json('id'))->toBe($article->id);
    expect(Article::query()->find($article->id))->not->toBeNull();
    expect(Article::query()->find($article->id)->trashed())->toBeFalse();
});

it('returns 404 when restoring a row that is not trashed', function (): void {
    $article = Article::query()->create(['title' => 'A', 'body' => 'a body']);

    // Live row, not trashed — onlyTrashed() can't find it.
    $this->postJson("/api/articles/{$article->id}/restore")->assertNotFound();
});

it('returns 404 when restoring a non-existent id', function (): void {
    $this->postJson('/api/articles/9999/restore')->assertNotFound();
});
