<?php

declare(strict_types=1);

namespace LaraAttr\Schema;

final class SchemaDefinition
{
    /**
     * @param array<int, string>                       $fillable
     * @param array<int, string>                       $hidden
     * @param array<string, string|array<int, string>> $rules
     */
    public function __construct(
        public readonly array $fillable,
        public readonly array $hidden,
        public readonly array $rules,
    ) {
    }
}
