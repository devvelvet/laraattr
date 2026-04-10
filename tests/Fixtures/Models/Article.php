<?php

declare(strict_types=1);

namespace LaraAttr\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use LaraAttr\Attributes\ApiResource;
use LaraAttr\Attributes\Cache;
use LaraAttr\Attributes\Event;
use LaraAttr\Attributes\SoftDelete;
use LaraAttr\Tests\Fixtures\Events\ArticleCreated;
use LaraAttr\Tests\Fixtures\Events\ArticleDeleted;
use LaraAttr\Tests\Fixtures\Events\ArticleRestored;
use LaraAttr\Tests\Fixtures\Events\ArticleUpdated;

#[ApiResource(prefix: '/api/articles', name: 'articles')]
#[Cache(ttl: 60)]
#[Event(ArticleCreated::class, on: 'created')]
#[Event(ArticleUpdated::class, on: 'updated')]
#[Event(ArticleDeleted::class, on: 'deleted')]
#[Event(ArticleRestored::class, on: 'restored')]
#[SoftDelete]
final class Article extends Model
{
    use SoftDeletes;

    protected $table = 'articles';

    protected $guarded = [];
}
