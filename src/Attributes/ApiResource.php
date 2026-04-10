<?php

declare(strict_types=1);

namespace LaraAttr\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final class ApiResource
{
    /**
     * @param array<int, string> $only Actions to expose: index, show, store, update, destroy.
     */
    public function __construct(
        public readonly string $prefix,
        public readonly ?string $name = null,
        public readonly array $only = ['index', 'show', 'store', 'update', 'destroy'],
    ) {
    }
}
