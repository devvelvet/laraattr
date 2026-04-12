<?php

declare(strict_types=1);

namespace LaraAttr\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LaraAttr\Attributes\ApiResource;
use LaraAttr\Attributes\With;
use LaraAttr\Tests\Fixtures\Resources\VendorResource;

#[ApiResource(prefix: '/api/vendors', name: 'vendors', resource: VendorResource::class)]
#[With(['profile'])]
final class Vendor extends Model
{
    protected $table = 'vendors';

    protected $guarded = [];

    public $timestamps = false;

    public function profile(): HasOne
    {
        return $this->hasOne(VendorProfile::class);
    }
}
