<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use LaraAttr\Tests\Fixtures\Events\ArticleCreated;
use LaraAttr\Tests\Fixtures\Events\ArticleDeleted;
use LaraAttr\Tests\Fixtures\Events\ArticleRestored;
use LaraAttr\Tests\Fixtures\Events\ArticleUpdated;
use LaraAttr\Tests\Fixtures\Models\Article;

it('dispatches ArticleCreated on store', function (): void {
    Event::fake([ArticleCreated::class]);

    $this->postJson('/api/articles', ['title' => 'A', 'body' => 'a body'])->assertCreated();

    Event::assertDispatched(
        ArticleCreated::class,
        fn (ArticleCreated $event) => $event->article->title === 'A'
    );
});

it('dispatches ArticleUpdated on update', function (): void {
    $article = Article::query()->create(['title' => 'A', 'body' => 'a body']);

    Event::fake([ArticleUpdated::class]);

    $this->putJson("/api/articles/{$article->id}", ['title' => 'A2', 'body' => 'a body'])
        ->assertOk();

    Event::assertDispatched(
        ArticleUpdated::class,
        fn (ArticleUpdated $event) => $event->article->title === 'A2'
    );
});

it('dispatches ArticleDeleted on destroy', function (): void {
    $article = Article::query()->create(['title' => 'A', 'body' => 'a body']);

    Event::fake([ArticleDeleted::class]);

    $this->deleteJson("/api/articles/{$article->id}")->assertNoContent();

    Event::assertDispatched(
        ArticleDeleted::class,
        fn (ArticleDeleted $event) => $event->article->id === $article->id
    );
});

it('dispatches ArticleRestored on restore', function (): void {
    $article = Article::query()->create(['title' => 'A', 'body' => 'a body']);
    $article->delete();

    Event::fake([ArticleRestored::class]);

    $this->postJson("/api/articles/{$article->id}/restore")->assertOk();

    Event::assertDispatched(
        ArticleRestored::class,
        fn (ArticleRestored $event) => $event->article->id === $article->id
    );
});

it('does not dispatch unrelated lifecycle events on store', function (): void {
    Event::fake([ArticleCreated::class, ArticleUpdated::class, ArticleDeleted::class]);

    $this->postJson('/api/articles', ['title' => 'A', 'body' => 'a body'])->assertCreated();

    Event::assertDispatched(ArticleCreated::class);
    Event::assertNotDispatched(ArticleUpdated::class);
    Event::assertNotDispatched(ArticleDeleted::class);
});
