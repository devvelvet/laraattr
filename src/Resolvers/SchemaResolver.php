<?php

declare(strict_types=1);

namespace LaraAttr\Resolvers;

use LaraAttr\Attributes\Fillable;
use LaraAttr\Attributes\Hidden;
use LaraAttr\Attributes\Validate;
use LaraAttr\Schema\SchemaDefinition;
use ReflectionClass;

final class SchemaResolver
{
    /** @var array<class-string, SchemaDefinition> */
    private array $cache = [];

    /** @param class-string $schemaClass */
    public function resolve(string $schemaClass): SchemaDefinition
    {
        if (isset($this->cache[$schemaClass])) {
            return $this->cache[$schemaClass];
        }

        $reflection = new ReflectionClass($schemaClass);

        $fillable = [];
        $hidden = [];
        $rules = [];

        foreach ($reflection->getProperties() as $property) {
            $name = $property->getName();

            if ($property->getAttributes(Fillable::class) !== []) {
                $fillable[] = $name;
            }

            if ($property->getAttributes(Hidden::class) !== []) {
                $hidden[] = $name;
            }

            $validateAttrs = $property->getAttributes(Validate::class);
            if ($validateAttrs !== []) {
                /** @var Validate $validate */
                $validate = $validateAttrs[0]->newInstance();
                $rules[$name] = $validate->rules;
            }
        }

        return $this->cache[$schemaClass] = new SchemaDefinition($fillable, $hidden, $rules);
    }
}
