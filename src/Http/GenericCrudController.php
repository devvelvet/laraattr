<?php

declare(strict_types=1);

namespace LaraAttr\Http;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Cache;
use LaraAttr\Attributes\ApiResource as ApiResourceAttribute;
use LaraAttr\Attributes\Cache as CacheAttribute;
use LaraAttr\Attributes\Event as EventAttribute;
use LaraAttr\Attributes\Schema as SchemaAttribute;
use LaraAttr\Resolvers\QueryResolver;
use LaraAttr\Resolvers\SchemaResolver;
use LaraAttr\Schema\SchemaDefinition;
use ReflectionClass;

/**
 * Action methods read the target model class from the route's `_modelClass`
 * default via `$request->route('_modelClass')`. This indirection — rather
 * than capturing the model class in a closure — is what makes LaraAttr
 * routes serializable and cacheable via `php artisan route:cache`.
 *
 * Why not declare `string $_modelClass` as a method parameter? Laravel's
 * controller dependency resolver matches primitive parameters POSITIONALLY
 * to the route parameters array, not by name. With both `id` (URI) and
 * `_modelClass` (default) present, the positions get crossed and the
 * method ends up with the id in $_modelClass and vice-versa. Reading from
 * the Request bypasses that whole resolution mechanism.
 */
final class GenericCrudController
{
    public function __construct(
        private readonly SchemaResolver $schemas,
        private readonly QueryResolver $queries,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $modelClass = $this->modelClassFor($request);

        return $this->withCache($modelClass, $request, function () use ($request, $modelClass): JsonResponse {
            $schema = $this->schemaFor($modelClass);
            $result = $this->queries->buildIndex($modelClass, $request);

            if ($schema !== null && $schema->hidden !== []) {
                $this->hideOnResult($result, $schema->hidden);
            }

            $resourceClass = $this->resourceClassFor($modelClass);
            if ($resourceClass !== null) {
                /** @var JsonResponse $response */
                $response = $resourceClass::collection($result)->toResponse($request);

                return $response;
            }

            return response()->json($result);
        });
    }

    public function show(Request $request, int|string $id): JsonResponse
    {
        $modelClass = $this->modelClassFor($request);

        return $this->withCache($modelClass, $request, function () use ($request, $modelClass, $id): JsonResponse {
            $schema = $this->schemaFor($modelClass);
            $query = $modelClass::query();
            $relations = $this->queries->relationsFor($modelClass, 'show');
            if ($relations !== []) {
                $query->with($relations);
            }
            $model = $query->findOrFail($id);

            if ($schema !== null && $schema->hidden !== []) {
                $model->makeHidden($schema->hidden);
            }

            return $this->modelResponse($request, $modelClass, $model);
        });
    }

    public function store(Request $request): JsonResponse
    {
        $modelClass = $this->modelClassFor($request);
        $schema = $this->schemaFor($modelClass);
        $data = $this->validated($request, $schema, null);

        /** @var Model $model */
        $model = new $modelClass();
        $model->forceFill($this->fillableData($data, $schema));
        $model->save();

        $this->bumpCacheVersion($modelClass);
        $this->dispatchEvents($modelClass, $model, 'created');

        if ($schema !== null && $schema->hidden !== []) {
            $model->makeHidden($schema->hidden);
        }

        return $this->modelResponse($request, $modelClass, $model, 201);
    }

    public function update(Request $request, int|string $id): JsonResponse
    {
        $modelClass = $this->modelClassFor($request);
        $schema = $this->schemaFor($modelClass);
        $data = $this->validated($request, $schema, $id);

        /** @var Model $model */
        $model = $modelClass::query()->findOrFail($id);
        $model->forceFill($this->fillableData($data, $schema));
        $model->save();

        $this->bumpCacheVersion($modelClass);
        $this->dispatchEvents($modelClass, $model, 'updated');

        if ($schema !== null && $schema->hidden !== []) {
            $model->makeHidden($schema->hidden);
        }

        return $this->modelResponse($request, $modelClass, $model);
    }

    public function destroy(Request $request, int|string $id): Response
    {
        $modelClass = $this->modelClassFor($request);
        /** @var Model $model */
        $model = $modelClass::query()->findOrFail($id);
        $model->delete();

        $this->bumpCacheVersion($modelClass);
        $this->dispatchEvents($modelClass, $model, 'deleted');

        return response()->noContent();
    }

    /**
     * Restores a soft-deleted record. Only routed when the model declares
     * #[SoftDelete] (and uses the SoftDeletes trait).
     */
    public function restore(Request $request, int|string $id): JsonResponse
    {
        $modelClass = $this->modelClassFor($request);
        // onlyTrashed() comes from the SoftDeletes trait. RouteResolver only
        // wires this action up when #[SoftDelete] is declared, so the trait
        // must be present — failing loudly here is the right behavior.
        /** @var Model $model */
        $model = $modelClass::onlyTrashed()->findOrFail($id);
        $model->restore();

        $this->bumpCacheVersion($modelClass);
        $this->dispatchEvents($modelClass, $model, 'restored');

        $schema = $this->schemaFor($modelClass);
        if ($schema !== null && $schema->hidden !== []) {
            $model->makeHidden($schema->hidden);
        }

        return $this->modelResponse($request, $modelClass, $model);
    }

    private function modelClassFor(Request $request): string
    {
        return (string) $request->route('_modelClass');
    }

    // -----------------------------------------------------------------------
    // Cache helpers
    // -----------------------------------------------------------------------

    /**
     * Wraps a read action with the response cache. The cache key is versioned
     * per-model so writes can invalidate everything by bumping the version.
     *
     * @param class-string<Model> $modelClass
     */
    private function withCache(string $modelClass, Request $request, Closure $build): JsonResponse
    {
        $cache = $this->cacheAttributeFor($modelClass);
        if ($cache === null) {
            return $build();
        }

        $store = $cache->store !== null ? Cache::store($cache->store) : Cache::store();
        $version = (int) $store->get($this->cacheVersionKey($modelClass), 1);
        $key = sprintf(
            'laraattr:%s:v%d:%s',
            str_replace('\\', '_', $modelClass),
            $version,
            sha1($request->fullUrl())
        );

        $hit = $store->get($key);
        if ($hit !== null) {
            $response = new JsonResponse();
            $response->setJson($hit);
            $response->headers->set('X-Cache', 'HIT');

            return $response;
        }

        /** @var JsonResponse $response */
        $response = $build();
        $store->put($key, (string) $response->getContent(), $cache->ttl);
        $response->headers->set('X-Cache', 'MISS');

        return $response;
    }

    /** @param class-string<Model> $modelClass */
    private function bumpCacheVersion(string $modelClass): void
    {
        $cache = $this->cacheAttributeFor($modelClass);
        if ($cache === null) {
            return;
        }

        $store = $cache->store !== null ? Cache::store($cache->store) : Cache::store();
        $vKey = $this->cacheVersionKey($modelClass);
        $current = (int) $store->get($vKey, 1);

        // Year-long TTL on the version pointer — it must outlive any cached
        // payload. Using `forever` would be cleaner but isn't on every store.
        $store->put($vKey, $current + 1, 86400 * 365);
    }

    /** @param class-string<Model> $modelClass */
    private function cacheAttributeFor(string $modelClass): ?CacheAttribute
    {
        $attrs = (new ReflectionClass($modelClass))->getAttributes(CacheAttribute::class);
        if ($attrs === []) {
            return null;
        }

        /** @var CacheAttribute $cache */
        $cache = $attrs[0]->newInstance();

        return $cache;
    }

    /** @param class-string<Model> $modelClass */
    private function cacheVersionKey(string $modelClass): string
    {
        return 'laraattr:'.str_replace('\\', '_', $modelClass).':version';
    }

    // -----------------------------------------------------------------------
    // Event dispatch
    // -----------------------------------------------------------------------

    /** @param class-string<Model> $modelClass */
    private function dispatchEvents(string $modelClass, Model $model, string $action): void
    {
        $attrs = (new ReflectionClass($modelClass))->getAttributes(EventAttribute::class);
        if ($attrs === []) {
            return;
        }

        foreach ($attrs as $attr) {
            /** @var EventAttribute $event */
            $event = $attr->newInstance();
            if ($event->on !== $action && $event->on !== '*') {
                continue;
            }

            $eventClass = $event->eventClass;
            event(new $eventClass($model));
        }
    }

    // -----------------------------------------------------------------------
    // Schema helpers
    // -----------------------------------------------------------------------

    /** @param class-string<Model> $modelClass */
    private function schemaFor(string $modelClass): ?SchemaDefinition
    {
        $reflection = new ReflectionClass($modelClass);
        $attrs = $reflection->getAttributes(SchemaAttribute::class);

        if ($attrs === []) {
            return null;
        }

        /** @var SchemaAttribute $schema */
        $schema = $attrs[0]->newInstance();

        return $this->schemas->resolve($schema->class);
    }

    /**
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function fillableData(array $data, ?SchemaDefinition $schema): array
    {
        if ($schema === null || $schema->fillable === []) {
            return $data;
        }

        return array_intersect_key($data, array_flip($schema->fillable));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?SchemaDefinition $schema, int|string|null $id): array
    {
        if ($schema === null || $schema->rules === []) {
            return $request->all();
        }

        return $request->validate($this->resolveRulePlaceholders($schema->rules, $id));
    }

    /**
     * Substitutes the `{id}` placeholder in validation rules with the current
     * route id. Unlocks rules like `unique:users,email,{id}`: on update the
     * token becomes the record's id (so self-comparison passes), on store it
     * becomes `NULL` — which Laravel's Unique rule treats as "no exclusion".
     *
     * @param  array<string, string|array<int, string>> $rules
     * @return array<string, string|array<int, string>>
     */
    private function resolveRulePlaceholders(array $rules, int|string|null $id): array
    {
        $replacement = $id === null ? 'NULL' : (string) $id;

        $substitute = static function (string $rule) use ($replacement): string {
            return str_replace('{id}', $replacement, $rule);
        };

        $resolved = [];
        foreach ($rules as $field => $fieldRules) {
            if (is_array($fieldRules)) {
                $resolved[$field] = array_map(
                    static fn ($r) => is_string($r) ? $substitute($r) : $r,
                    $fieldRules
                );
            } else {
                $resolved[$field] = $substitute($fieldRules);
            }
        }

        return $resolved;
    }

    /**
     * Wraps a single-model response through the configured JsonResource, if
     * one is declared via `#[ApiResource(resource: ...)]`. Falls back to the
     * plain `response()->json()` path otherwise so existing models keep their
     * exact response shape.
     *
     * @param class-string<Model> $modelClass
     */
    private function modelResponse(Request $request, string $modelClass, Model $model, int $status = 200): JsonResponse
    {
        $resourceClass = $this->resourceClassFor($modelClass);
        if ($resourceClass === null) {
            return response()->json($model, $status);
        }

        /** @var JsonResource $resource */
        $resource = new $resourceClass($model);
        /** @var JsonResponse $response */
        $response = $resource->toResponse($request);
        $response->setStatusCode($status);

        return $response;
    }

    /**
     * @param  class-string<Model> $modelClass
     * @return class-string<JsonResource>|null
     */
    private function resourceClassFor(string $modelClass): ?string
    {
        $attrs = (new ReflectionClass($modelClass))->getAttributes(ApiResourceAttribute::class);
        if ($attrs === []) {
            return null;
        }

        /** @var ApiResourceAttribute $api */
        $api = $attrs[0]->newInstance();

        /** @var class-string<JsonResource>|null $resource */
        $resource = $api->resource;

        return $resource;
    }

    /**
     * @param LengthAwarePaginator|EloquentCollection $result
     * @param array<int, string>                       $hidden
     */
    private function hideOnResult(LengthAwarePaginator|EloquentCollection $result, array $hidden): void
    {
        $collection = $result instanceof LengthAwarePaginator ? $result->getCollection() : $result;
        $collection->each(fn (Model $m) => $m->makeHidden($hidden));
    }
}
