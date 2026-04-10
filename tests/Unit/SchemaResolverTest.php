<?php

declare(strict_types=1);

use LaraAttr\Attributes\Fillable;
use LaraAttr\Attributes\Hidden;
use LaraAttr\Attributes\Validate;
use LaraAttr\Resolvers\SchemaResolver;

final class SampleUserSchema
{
    #[Fillable]
    #[Validate('required|string|max:255')]
    public string $name;

    #[Fillable]
    #[Validate('required|email')]
    public string $email;

    #[Hidden]
    public string $password;
}

it('extracts fillable, hidden, and rules from a schema class', function (): void {
    $resolver = new SchemaResolver();
    $def = $resolver->resolve(SampleUserSchema::class);

    expect($def->fillable)->toBe(['name', 'email']);
    expect($def->hidden)->toBe(['password']);
    expect($def->rules)->toBe([
        'name' => 'required|string|max:255',
        'email' => 'required|email',
    ]);
});

it('caches resolved schema definitions', function (): void {
    $resolver = new SchemaResolver();

    $first = $resolver->resolve(SampleUserSchema::class);
    $second = $resolver->resolve(SampleUserSchema::class);

    expect($first)->toBe($second);
});
