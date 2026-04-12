<?php

declare(strict_types=1);

use LaraAttr\Tests\Fixtures\Models\Vendor;
use LaraAttr\Tests\Fixtures\Models\VendorProfile;

// JsonResource wraps every response under a `data` root key, so tests reach
// into ['data'] for the shaped payload. This also doubles as proof that the
// resource layer is actually firing on every action.

function makeVendor(string $name, string $bio): Vendor
{
    $vendor = Vendor::query()->create(['name' => $name]);
    VendorProfile::query()->create(['vendor_id' => $vendor->id, 'bio' => $bio]);

    return $vendor;
}

it('eager loads relations declared via #[With] on index', function (): void {
    makeVendor('Acme', 'We sell anvils');
    makeVendor('Globex', 'Evil but friendly');

    $payload = $this->getJson('/api/vendors')->assertOk()->json('data');

    expect($payload)->toHaveCount(2);
    foreach ($payload as $row) {
        // whenLoaded() only emits the key when the relation is actually
        // eager-loaded, so this also guards against an N+1 regression.
        expect($row)->toHaveKey('profile');
        expect($row['profile'])->toHaveKey('bio');
    }
});

it('eager loads relations declared via #[With] on show', function (): void {
    $vendor = makeVendor('Acme', 'We sell anvils');

    $payload = $this->getJson("/api/vendors/{$vendor->id}")->assertOk()->json('data');

    expect($payload)->toHaveKey('profile');
    expect($payload['profile']['bio'])->toBe('We sell anvils');
});

it('wraps index responses through the configured JsonResource', function (): void {
    makeVendor('Acme', 'anvils');

    $payload = $this->getJson('/api/vendors')->assertOk()->json('data');

    expect($payload[0])->toHaveKey('label');
    expect($payload[0]['label'])->toBe('Vendor: Acme');
    expect($payload[0])->not->toHaveKey('name');
});

it('wraps show responses through the configured JsonResource', function (): void {
    $vendor = makeVendor('Acme', 'anvils');

    $payload = $this->getJson("/api/vendors/{$vendor->id}")->assertOk()->json('data');

    expect($payload['label'])->toBe('Vendor: Acme');
    expect($payload)->toHaveKey('profile');
});

it('wraps store responses through the configured JsonResource with 201', function (): void {
    $payload = $this->postJson('/api/vendors', ['name' => 'Acme'])
        ->assertCreated()
        ->json('data');

    expect($payload['label'])->toBe('Vendor: Acme');
    // profile wasn't loaded on a fresh create, so whenLoaded() hides it.
    expect($payload)->not->toHaveKey('profile');
});

it('wraps update responses through the configured JsonResource', function (): void {
    $vendor = makeVendor('Acme', 'anvils');

    $payload = $this->putJson("/api/vendors/{$vendor->id}", ['name' => 'Acme Inc'])
        ->assertOk()
        ->json('data');

    expect($payload['label'])->toBe('Vendor: Acme Inc');
});
