<?php

declare(strict_types=1);

namespace LaraAttr\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final class Sortable
{
    /**
     * @param array<int, string> $columns Whitelist of sortable columns. Anything outside this list is silently ignored.
     * @param string             $param   Query string parameter name. Use `?sort=name` for asc, `?sort=-name` for desc.
     *                                    Comma-separated values are supported (e.g. `?sort=-created_at,name`).
     */
    public function __construct(
        public readonly array $columns,
        public readonly string $param = 'sort',
    ) {
    }
}
