<?php

declare(strict_types=1);

namespace LaraAttr\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final class Paginate
{
    /**
     * @param int $perPage    Default page size.
     * @param int $maxPerPage Hard upper bound — `?per_page=` requests above this are clamped down.
     * @param string $param   Query string parameter for client-supplied page size.
     */
    public function __construct(
        public readonly int $perPage = 15,
        public readonly int $maxPerPage = 100,
        public readonly string $param = 'per_page',
    ) {
    }
}
