<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('dashboard profile page is available to authenticated users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard.profile'))
        ->assertOk()
        ->assertSee('Your profile')
        ->assertSee($user->email)
        ->assertSee('href="'.route('dashboard.profile').'"', false)
        ->assertSee($user->name)
        ->assertSee('Change password');
});

test('dashboard profile page requires authentication', function () {
    $this->get(route('dashboard.profile'))
        ->assertRedirect(route('login'));
});

test('user can update their profile and changed email needs confirmation', function () {
    Notification::fake();
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::dashboard.profile')
        ->set('name', 'Updated Manager')
        ->set('email', 'updated@example.com')
        ->call('saveProfile')
        ->assertHasNoErrors()
        ->assertSee('Profile details saved.');

    expect($user->fresh()->name)->toBe('Updated Manager')
        ->and($user->fresh()->email)->toBe('updated@example.com')
        ->and($user->fresh()->email_verified_at)->toBeNull();

    Notification::assertSentTo($user, VerifyEmail::class);
});

test('user can change their password with the current password', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::dashboard.profile')
        ->set('currentPassword', 'password')
        ->set('password', 'new-secure-password')
        ->set('password_confirmation', 'new-secure-password')
        ->call('updatePassword')
        ->assertHasNoErrors()
        ->assertSee('Password updated successfully.');

    expect(Hash::check('new-secure-password', $user->fresh()->password))->toBeTrue();
});

test('user cannot change their password without the correct current password', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::dashboard.profile')
        ->set('currentPassword', 'incorrect-password')
        ->set('password', 'new-secure-password')
        ->set('password_confirmation', 'new-secure-password')
        ->call('updatePassword')
        ->assertHasErrors(['currentPassword']);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});
