<?php

use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;

it('matches whole login addresses without regard to case or surrounding whitespace', function () {
    $user = User::factory()->create(['email' => 'reader@example.com']);

    config(['fortify.login_allowed_emails' => ' other@example.com, READER@EXAMPLE.COM , ']);

    $this->post(route('login.store'), [
        'email' => 'READER@EXAMPLE.COM',
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

it('rejects a correct password when the email is outside the list', function () {
    $user = User::factory()->create(['email' => 'unlisted@example.com']);

    config(['fortify.login_allowed_emails' => 'unlisted@example.com.example.org']);

    $this->postJson(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertUnprocessable()->assertJsonValidationErrors(['email' => trans('auth.failed')]);

    $this->assertGuest();
});

it('blocks sign-in with an empty list while serving the login page and existing sessions', function () {
    $user = User::factory()->create();

    config(['fortify.login_allowed_emails' => '']);

    $this->get(route('login'))->assertOk();
    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors(['email' => trans('auth.failed')]);

    $this->assertGuest();
    $this->actingAs($user)->get(route('dashboard'))->assertOk();
});

it('blocks registration from creating a signed-in account outside the list', function () {
    config(['fortify.login_allowed_emails' => 'reader@example.com']);

    $this->post(route('register.store'), [
        'name' => 'Unlisted Reader',
        'email' => 'unlisted@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors(['email' => trans('auth.failed')]);

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'unlisted@example.com']);
});

it('checks the pending account again when finishing a two-factor challenge', function () {
    $user = User::factory()->withTwoFactor()->create();
    $recoveryCode = $user->recoveryCodes()[0];

    config(['fortify.login_allowed_emails' => $user->email]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    config(['fortify.login_allowed_emails' => 'other@example.com']);

    $this->postJson(route('two-factor.login.store'), [
        'recovery_code' => $recoveryCode,
    ])->assertUnprocessable()->assertJsonValidationErrors(['code' => trans('auth.failed')]);

    $this->assertGuest();
    expect($user->refresh()->recoveryCodes())->toContain($recoveryCode);
});

it('authorizes passkey sign-in by the verified passkey owner’s email', function () {
    $listed = User::factory()->create(['email' => 'reader@example.com']);
    $unlisted = User::factory()->create(['email' => 'unlisted@example.com']);
    $request = Request::create(route('passkey.login'), 'POST', ['email' => $listed->email]);

    config(['fortify.login_allowed_emails' => ' READER@EXAMPLE.COM ']);

    $passkey = new Passkey;
    $passkey->setRelation('user', $unlisted);

    expect(Passkeys::allowsLogin($request, $passkey))->toBeFalse();

    $passkey->setRelation('user', $listed);

    expect(Passkeys::allowsLogin($request, $passkey))->toBeTrue();
});
