<?php

declare(strict_types=1);

use LaraAttr\Docs\RuleConverter;

beforeEach(function (): void {
    $this->converter = new RuleConverter();
});

it('defaults to string when no type is given', function (): void {
    $r = $this->converter->convert('required');
    expect($r['required'])->toBeTrue();
    expect($r['schema'])->toBe(['type' => 'string']);
});

it('converts string|max:255 to string with maxLength', function (): void {
    $r = $this->converter->convert('string|max:255');
    expect($r['schema'])->toBe(['type' => 'string', 'maxLength' => 255]);
    expect($r['required'])->toBeFalse();
});

it('marks required fields', function (): void {
    $r = $this->converter->convert('required|string|max:100');
    expect($r['required'])->toBeTrue();
    expect($r['schema']['maxLength'])->toBe(100);
});

it('email becomes string with format', function (): void {
    $r = $this->converter->convert('email');
    expect($r['schema'])->toBe(['type' => 'string', 'format' => 'email']);
});

it('integer with min and max becomes minimum/maximum, not minLength/maxLength', function (): void {
    $r = $this->converter->convert('integer|min:1|max:100');
    expect($r['schema'])->toBe([
        'type'    => 'integer',
        'minimum' => 1,
        'maximum' => 100,
    ]);
});

it('numeric maps to type number', function (): void {
    $r = $this->converter->convert('numeric|min:0');
    expect($r['schema']['type'])->toBe('number');
    expect($r['schema']['minimum'])->toBe(0);
});

it('boolean rule', function (): void {
    expect($this->converter->convert('boolean')['schema'])->toBe(['type' => 'boolean']);
    expect($this->converter->convert('bool')['schema'])->toBe(['type' => 'boolean']);
});

it('handles in: as enum', function (): void {
    $r = $this->converter->convert('in:draft,published,archived');
    expect($r['schema']['enum'])->toBe(['draft', 'published', 'archived']);
});

it('nullable adds the nullable flag', function (): void {
    $r = $this->converter->convert('nullable|string');
    expect($r['schema'])->toMatchArray([
        'type'     => 'string',
        'nullable' => true,
    ]);
});

it('rule order does not matter — constraint before type still works', function (): void {
    $r = $this->converter->convert('max:255|string');
    expect($r['schema'])->toBe(['type' => 'string', 'maxLength' => 255]);
});

it('accepts an array of rules', function (): void {
    $r = $this->converter->convert(['required', 'integer', 'min:0']);
    expect($r['required'])->toBeTrue();
    expect($r['schema'])->toBe(['type' => 'integer', 'minimum' => 0]);
});

it('uuid maps to string with uuid format', function (): void {
    $r = $this->converter->convert('uuid');
    expect($r['schema'])->toBe(['type' => 'string', 'format' => 'uuid']);
});

it('date maps to string with date format', function (): void {
    $r = $this->converter->convert('date');
    expect($r['schema'])->toBe(['type' => 'string', 'format' => 'date']);
});

it('ignores unknown rules silently', function (): void {
    $r = $this->converter->convert('string|unique:users|exists:roles');
    expect($r['schema'])->toBe(['type' => 'string']);
});
