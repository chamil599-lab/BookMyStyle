<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;

it('accepts the same existing mixed-case administrator credentials as the website', function () {
    Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create([
        'email' => 'ExistingAdmin@Example.test',
        'password' => 'fixture-login-password-123!',
    ]);
    $admin->assignRole('admin');

    expect(Auth::guard('web')->validate([
        'email' => $admin->email, 'password' => 'fixture-login-password-123!',
    ]))->toBeTrue();

    $this->postJson('/api/auth/login', [
        'email' => $admin->email, 'password' => 'fixture-login-password-123!',
    ])->assertOk()->assertJsonPath('user.id', $admin->id)->assertJsonPath('user.role', 'admin');
});

it('keeps normalized login for lowercase accounts and rejects an incorrect password', function () {
    $user = User::factory()->create([
        'email' => 'normalized@example.test', 'password' => 'fixture-login-password-123!',
    ]);

    $this->postJson('/api/auth/login', [
        'email' => 'NORMALIZED@EXAMPLE.TEST', 'password' => 'fixture-login-password-123!',
    ])->assertOk()->assertJsonPath('user.id', $user->id);
    $before = $user->tokens()->count();
    $this->postJson('/api/auth/login', [
        'email' => 'normalized@example.test', 'password' => 'wrong-fixture-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
    expect($user->tokens()->count())->toBe($before);
});
