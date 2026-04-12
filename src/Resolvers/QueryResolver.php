<?php

declare(strict_types=1);

namespace LaraAttr\Resolvers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use LaraAttr\Attributes\Paginate;
use LaraAttr\Attributes\Searchable;
use LaraAttr\Attributes\Sortable;
use LaraAttr\Attributes\With;
use ReflectionClass;

final class QueryResolver
{
    /**
     * Build the result for an `index` action by applying any v0.2 query
     * attributes (Searchable / Sortable / Paginate) declared on the model.
     *
     * @param  class-string<Model> $modelClass
     * @return LengthAwarePaginator|EloquentCollection
     */
    public function buildIndex(string $modelClass, Request $request): LengthAwarePaginator|EloquentCollection
    {
        $reflection = new ReflectionClass($modelClass);
        $query = $modelClass::query();

        $relations = $this->relationsFor($reflection, 'index');
        if ($relations !== []) {
            $query->with($relations);
        }

        $this->applySearch($query, $reflection, $request);
        $this->applySort($query, $reflection, $request);

        return $this->paginate($query, $reflection, $request);
    }

    /**
     * Flatten every #[With] attribute on the model whose `only` list includes
     * the given action. De-duplicated while preserving declaration order.
     *
     * @param  class-string<Model>|ReflectionClass<Model> $target
     * @return array<int, string>
     */
    public function relationsFor(string|ReflectionClass $target, string $action): array
    {
        $reflection = $target instanceof ReflectionClass ? $target : new ReflectionClass($target);

        $relations = [];
        foreach ($reflection->getAttributes(With::class) as $attr) {
            /** @var With $with */
            $with = $attr->newInstance();
            if (! in_array($action, $with->only, true)) {
                continue;
            }
            foreach ($with->relations as $relation) {
                if (! in_array($relation, $relations, true)) {
                    $relations[] = $relation;
                }
            }
        }

        return $relations;
    }

    /** @param ReflectionClass<Model> $reflection */
    private function applySearch(Builder $query, ReflectionClass $reflection, Request $request): void
    {
        $attrs = $reflection->getAttributes(Searchable::class);
        if ($attrs === []) {
            return;
        }

        /** @var Searchable $searchable */
        $searchable = $attrs[0]->newInstance();
        $term = $request->query($searchable->param);

        if (! is_string($term) || $term === '') {
            return;
        }

        $query->where(function (Builder $inner) use ($searchable, $term): void {
            foreach ($searchable->columns as $column) {
                $inner->orWhere($column, 'like', '%'.$term.'%');
            }
        });
    }

    /** @param ReflectionClass<Model> $reflection */
    private function applySort(Builder $query, ReflectionClass $reflection, Request $request): void
    {
        $attrs = $reflection->getAttributes(Sortable::class);
        if ($attrs === []) {
            return;
        }

        /** @var Sortable $sortable */
        $sortable = $attrs[0]->newInstance();
        $raw = $request->query($sortable->param);

        if (! is_string($raw) || $raw === '') {
            return;
        }

        foreach (explode(',', $raw) as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }

            $direction = 'asc';
            if (str_starts_with($token, '-')) {
                $direction = 'desc';
                $token = substr($token, 1);
            }

            // Whitelist enforcement: silently drop anything not declared.
            // This is the security boundary — clients can't sort by arbitrary columns.
            if (! in_array($token, $sortable->columns, true)) {
                continue;
            }

            $query->orderBy($token, $direction);
        }
    }

    /**
     * @param  ReflectionClass<Model> $reflection
     * @return LengthAwarePaginator|EloquentCollection
     */
    private function paginate(Builder $query, ReflectionClass $reflection, Request $request): LengthAwarePaginator|EloquentCollection
    {
        $attrs = $reflection->getAttributes(Paginate::class);
        if ($attrs === []) {
            return $query->get();
        }

        /** @var Paginate $paginate */
        $paginate = $attrs[0]->newInstance();

        $requested = $request->query($paginate->param);
        $perPage = is_numeric($requested) ? (int) $requested : $paginate->perPage;
        $perPage = max(1, min($perPage, $paginate->maxPerPage));

        return $query->paginate($perPage);
    }
}
