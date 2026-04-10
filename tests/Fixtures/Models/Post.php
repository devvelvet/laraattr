<?php

declare(strict_types=1);

namespace LaraAttr\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use LaraAttr\Attributes\ApiResource;
use LaraAttr\Attributes\Paginate;
use LaraAttr\Attributes\Searchable;
use LaraAttr\Attributes\Sortable;

#[ApiResource(prefix: '/api/posts', name: 'posts', only: ['index'])]
#[Searchable(['title', 'body'])]
#[Sortable(['title', 'created_at'])]
#[Paginate(perPage: 2, maxPerPage: 5)]
final class Post extends Model
{
    protected $table = 'posts';

    protected $guarded = [];
}
