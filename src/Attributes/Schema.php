<?php

declare(strict_types=1);

namespace LaraAttr\Attributes;

use Attribute;

/**
 * Points an Eloquent model at a schema class whose typed properties carry
 * the field-level attributes (#[Fillable], #[Hidden], #[Validate]).
 *
 * Keeping the schema in a dedicated class avoids the conflict between
 * Eloquent's __get/__set magic and PHP's typed properties.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class Schema
{
    /** @param class-string $class */
    public function __construct(public readonly string $class)
    {
    }
}
