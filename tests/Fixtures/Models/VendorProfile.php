<?php

declare(strict_types=1);

namespace LaraAttr\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

// No #[ApiResource] — this is a plain relation target, not a LaraAttr resource.
// The ServiceProvider's auto-discovery ignores models that don't carry the
// ApiResource attribute.
final class VendorProfile extends Model
{
    protected $table = 'vendor_profiles';

    protected $guarded = [];

    public $timestamps = false;
}
