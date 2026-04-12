<?php

declare(strict_types=1);

namespace LaraAttr\Attributes;

use Attribute;

/**
 * Eager-loads the given relations on index and/or show responses.
 *
 * Repeat the attribute to scope different relation sets to different actions:
 *
 *   #[With(['author', 'tags'])]              // applied to index + show
 *   #[With(['comments'], only: ['show'])]    // only on show
 *
 * Relation names go straight to Eloquent's `with()` / `load()`, so nested
 * dot-paths (`author.profile`) and closures-aren't-serializable aside, all
 * standard Laravel relation syntax works.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final class With
{
    /** @var array<int, string> */
    public readonly array $relations;

    /** @var array<int, string> */
    public readonly array $only;

    /**
     * @param string|array<int, string> $relations
     * @param array<int, string>        $only Actions to apply to; defaults to index + show.
     */
    public function __construct(
        string|array $relations,
        array $only = ['index', 'show'],
    ) {
        $this->relations = is_array($relations) ? array_values($relations) : [$relations];
        $this->only = $only;
    }
}
