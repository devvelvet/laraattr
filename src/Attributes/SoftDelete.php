<?php

declare(strict_types=1);

namespace LaraAttr\Attributes;

use Attribute;

/**
 * Marks a model as soft-deletable. The model class itself MUST also use
 * the Illuminate\Database\Eloquent\SoftDeletes trait — this attribute is a
 * declaration for LaraAttr's route generator, not a runtime polyfill.
 *
 * When present:
 *  - destroy() still calls delete() (which the trait turns into a soft delete)
 *  - an extra POST /{id}/restore route is registered
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class SoftDelete
{
}
