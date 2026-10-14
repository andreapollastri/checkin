<?php

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\User;

test('sign-ins and failures are written to the access log', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors();

    expect(AccessLog::query()->where('event', AccessEvent::Failed)->where('email', $user->email)->exists())->toBeTrue();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));

    $login = AccessLog::query()->where('event', AccessEvent::Login)->where('user_id', $user->id)->first();

    expect($login)->not->toBeNull()
        ->and($login->context['method'])->toBe('password')
        ->and($user->fresh()->last_login_at)->not->toBeNull();

    $this->post('/logout')->assertRedirect('/');

    expect(AccessLog::query()->where('event', AccessEvent::Logout)->where('user_id', $user->id)->exists())->toBeTrue();
});
