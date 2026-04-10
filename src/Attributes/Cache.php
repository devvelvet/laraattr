<?php

declare(strict_types=1);

namespace LaraAttr\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final class Cache
{
    /**
     * @param int     $ttl   Seconds the response stays cached.
     * @param ?string $store Optional cache store name. Null = default store.
     */
    public function __construct(
        public readonly int $ttl = 60,
        public readonly ?string $store = null,
    ) {
    }
}
