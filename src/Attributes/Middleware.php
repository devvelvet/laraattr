<?php

declare(strict_types=1);

namespace LaraAttr\Attributes;

use Attribute;

/**
 * Declares middleware for a LaraAttr-managed resource. Supports per-action
 * scoping via `only` / `except` so the same attribute can express "auth
 * required for writes but index is public":
 *
 *   #[Middleware('auth:sanctum', only: ['store', 'update', 'destroy'])]
 *   #[Middleware('throttle:60,1')]  // applied to every action
 *
 * The legacy variadic form is preserved as a first-arg array (the positional
 * string form still works for the common single-middleware case).
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final class Middleware
{
    /** @var array<int, string> */
    public readonly array $middleware;

    /** @var array<int, string> */
    public readonly array $only;

    /** @var array<int, string> */
    public readonly array $except;

    /**
     * @param string|array<int, string> $middleware
     * @param array<int, string>        $only    Actions this middleware applies to. Empty = all.
     * @param array<int, string>        $except  Actions to skip. Empty = skip none.
     */
    public function __construct(
        string|array $middleware,
        array $only = [],
        array $except = [],
    ) {
        $this->middleware = is_array($middleware) ? array_values($middleware) : [$middleware];
        $this->only = $only;
        $this->except = $except;
    }

    /**
     * Returns true when this middleware should run for the given action.
     * `only` takes precedence — if set, the action must appear in it.
     */
    public function appliesTo(string $action): bool
    {
        if ($this->only !== [] && ! in_array($action, $this->only, true)) {
            return false;
        }

        if (in_array($action, $this->except, true)) {
            return false;
        }

        return true;
    }
}
