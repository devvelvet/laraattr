<?php

declare(strict_types=1);

namespace LaraAttr\Tests\Fixtures\Schemas;

use LaraAttr\Attributes\Fillable;
use LaraAttr\Attributes\Hidden;
use LaraAttr\Attributes\Validate;

final class UserSchema
{
    #[Fillable]
    #[Validate('required|string|max:255')]
    public string $name;

    #[Fillable]
    #[Validate('required|email|unique:users,email,{id}')]
    public string $email;

    #[Hidden]
    public string $password;
}
