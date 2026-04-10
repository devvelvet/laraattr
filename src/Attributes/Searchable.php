<?php

declare(strict_types=1);

namespace LaraAttr\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final class Searchable
{
    /**
     * @param array<int, string> $columns Columns to LIKE-search across when the query string param is set.
     * @param string             $param   Query string parameter name.
     */
    public function __construct(
        public readonly array $columns,
        public readonly string $param = 'search',
    ) {
    }
}
