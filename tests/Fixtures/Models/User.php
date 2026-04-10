<?php

declare(strict_types=1);

namespace LaraAttr\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use LaraAttr\Attributes\ApiResource;
use LaraAttr\Attributes\Schema;
use LaraAttr\Tests\Fixtures\Schemas\UserSchema;

#[ApiResource(prefix: '/api/users', name: 'users')]
#[Schema(UserSchema::class)]
final class User extends Model
{
    protected $table = 'users';

    // GenericCrudController uses forceFill, but tests also use create() in
    // setup, so leave mass assignment fully open here.
    protected $guarded = [];

    public $timestamps = false;
}
