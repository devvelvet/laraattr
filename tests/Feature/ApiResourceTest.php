<?php

declare(strict_types=1);

use LaraAttr\Tests\Fixtures\Models\User;

it('lists users and hides the password field', function (): void {
    User::query()->create(['name' => 'Alice', 'email' => 'a@x.com', 'password' => 'secret']);
    User::query()->create(['name' => 'Bob',   'email' => 'b@x.com', 'password' => 'secret']);

    $response = $this->getJson('/api/users')->assertOk();
    $data = $response->json();

    expect($data)->toHaveCount(2);
    foreach ($data as $row) {
        expect($row)->not->toHaveKey('password');
    }
});

it('shows a single user', function (): void {
    $user = User::query()->create([
        'name' => 'Alice', 'email' => 'a@x.com', 'password' => 'secret',
    ]);

    $response = $this->getJson("/api/users/{$user->id}")->assertOk();

    expect($response->json('name'))->toBe('Alice');
    expect($response->json())->not->toHaveKey('password');
});

it('creates a user with valid data', function (): void {
    $this->postJson('/api/users', [
        'name'  => 'Alice',
        'email' => 'alice@example.com',
    ])
        ->assertCreated()
        ->assertJsonFragment(['name' => 'Alice', 'email' => 'alice@example.com']);

    $row = User::query()->where('email', 'alice@example.com')->first();
    expect($row)->not->toBeNull();
    expect($row->name)->toBe('Alice');
});

it('rejects invalid create payloads', function (): void {
    $this->postJson('/api/users', ['name' => 'Alice'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email']);

    expect(User::query()->count())->toBe(0);
});

it('updates a user via PUT', function (): void {
    $user = User::query()->create([
        'name' => 'Alice', 'email' => 'a@x.com', 'password' => 'secret',
    ]);

    $this->putJson("/api/users/{$user->id}", [
        'name'  => 'Alice Updated',
        'email' => 'a@x.com',
    ])
        ->assertOk()
        ->assertJsonFragment(['name' => 'Alice Updated']);

    expect($user->fresh()->name)->toBe('Alice Updated');
});

it('updates a user via PATCH', function (): void {
    $user = User::query()->create([
        'name' => 'Alice', 'email' => 'a@x.com', 'password' => 'secret',
    ]);

    $this->patchJson("/api/users/{$user->id}", [
        'name'  => 'Patched',
        'email' => 'a@x.com',
    ])->assertOk();

    expect($user->fresh()->name)->toBe('Patched');
});

it('deletes a user', function (): void {
    $user = User::query()->create([
        'name' => 'Alice', 'email' => 'a@x.com', 'password' => 'secret',
    ]);

    $this->deleteJson("/api/users/{$user->id}")->assertNoContent();

    expect(User::query()->find($user->id))->toBeNull();
});

it('returns 404 when showing a missing user', function (): void {
    $this->getJson('/api/users/999')->assertNotFound();
});

it('allows updating a user with its own email (unique rule self-exclusion)', function (): void {
    $user = User::query()->create([
        'name' => 'Alice', 'email' => 'alice@example.com', 'password' => 'secret',
    ]);

    $this->putJson("/api/users/{$user->id}", [
        'name'  => 'Alice Updated',
        'email' => 'alice@example.com',
    ])->assertOk();

    expect($user->fresh()->name)->toBe('Alice Updated');
});

it('rejects updating a user to an email already used by another user', function (): void {
    $alice = User::query()->create([
        'name' => 'Alice', 'email' => 'alice@example.com', 'password' => 'secret',
    ]);
    User::query()->create([
        'name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'secret',
    ]);

    $this->putJson("/api/users/{$alice->id}", [
        'name'  => 'Alice',
        'email' => 'bob@example.com',
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});

it('rejects creating a user with a duplicate email (unique rule on store)', function (): void {
    User::query()->create([
        'name' => 'Alice', 'email' => 'alice@example.com', 'password' => 'secret',
    ]);

    $this->postJson('/api/users', [
        'name'  => 'Impostor',
        'email' => 'alice@example.com',
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});

it('strips non-fillable fields on create', function (): void {
    // password is hidden but NOT fillable in the schema, so even if a client
    // sends it, it should never reach the database via the controller.
    $this->postJson('/api/users', [
        'name'     => 'Alice',
        'email'    => 'alice@example.com',
        'password' => 'attacker-controlled',
    ])->assertCreated();

    $row = User::query()->where('email', 'alice@example.com')->first();
    expect($row->password)->toBe('default-secret');
});
