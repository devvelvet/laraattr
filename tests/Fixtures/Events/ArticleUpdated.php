<?php

declare(strict_types=1);

namespace LaraAttr\Tests\Fixtures\Events;

use LaraAttr\Tests\Fixtures\Models\Article;

final class ArticleUpdated
{
    public function __construct(public readonly Article $article)
    {
    }
}
