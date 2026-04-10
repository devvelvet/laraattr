<?php

declare(strict_types=1);

namespace LaraAttr\Attributes;

use Attribute;

/**
 * Dispatches a configured event class on a CRUD lifecycle action.
 *
 * Convention: the event class must accept the model instance as its single
 * constructor argument:
 *
 *     class UserCreated { public function __construct(public User $user) {} }
 *
 * Supported `on` values: created, updated, deleted, restored, *  (wildcard)
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final class Event
{
    /** @param class-string $eventClass */
    public function __construct(
        public readonly string $eventClass,
        public readonly string $on = 'created',
    ) {
    }
}
