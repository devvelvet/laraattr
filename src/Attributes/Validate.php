<?php

declare(strict_types=1);

namespace LaraAttr\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY)]
final class Validate
{
    /** @param string|array<int, string> $rules */
    public function __construct(public readonly string|array $rules)
    {
    }
}
