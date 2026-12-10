<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('settings open on the password section', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/settings')->assertRedirect('/settings/password');
    $this->get('/settings/password')->assertOk()->assertInertia(fn (Assert $page) => $page->component('settings/password'));
});

test('the email address cannot be changed and the account cannot be deleted from settings', function () {
    $user = User::factory()->create(['email' => 'admin@example.com']);
    $this->actingAs($user);

    $this->patch('/settings/profile', ['name' => 'Someone Else', 'email' => 'other@example.com'])->assertNotFound();
    $this->delete('/settings/profile', ['password' => 'password'])->assertNotFound();

    expect($user->fresh())->email->toBe('admin@example.com');
});
