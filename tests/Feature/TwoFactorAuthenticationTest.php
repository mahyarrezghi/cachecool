<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\TwoFactorAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function startSetup(User $user): string
    {
        $secret = app(TwoFactorAuthentication::class)->generateSecret();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return $secret;
    }

    private function confirmedUser(): array
    {
        $user = User::factory()->create();
        $secret = $this->startSetup($user);
        $codes = app(TwoFactorAuthentication::class)->confirm($user, app(TwoFactorAuthentication::class)->code($secret));

        return [$user->fresh(), $secret, $codes];
    }

    public function test_user_can_enable_and_confirm_two_factor_authentication(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('two-factor.enable'))
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Confirm and enable');

        $code = app(TwoFactorAuthentication::class)->code((string) $user->two_factor_secret);

        $this->actingAs($user)
            ->post(route('two-factor.confirm'), ['code' => $code])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('two_factor_recovery_codes');

        $user->refresh();

        $this->assertTrue($user->hasEnabledTwoFactor());
        $this->assertCount(8, $user->two_factor_recovery_codes);
    }

    public function test_login_requires_a_valid_two_factor_code(): void
    {
        [$user, $secret] = $this->confirmedUser();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.login'));

        $this->assertGuest();

        $this->get(route('two-factor.login'))->assertOk()->assertSee('Two-factor authentication');

        $this->post(route('two-factor.login.store'), [
            'code' => app(TwoFactorAuthentication::class)->code($secret),
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_two_factor_code_does_not_log_the_user_in(): void
    {
        [$user] = $this->confirmedUser();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->post(route('two-factor.login.store'), [
            'code' => '000000',
        ])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_a_recovery_code_can_only_be_used_once(): void
    {
        [$user, , $codes] = $this->confirmedUser();
        $recoveryCode = $codes[0];

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->post(route('two-factor.login.store'), [
            'recovery_code' => $recoveryCode,
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->post(route('two-factor.login.store'), [
            'recovery_code' => $recoveryCode,
        ])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_disabling_two_factor_requires_the_password(): void
    {
        [$user] = $this->confirmedUser();

        $this->actingAs($user)
            ->delete(route('two-factor.disable'), ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password');

        $this->assertTrue($user->fresh()->hasEnabledTwoFactor());

        $this->actingAs($user)
            ->delete(route('two-factor.disable'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'));

        $this->assertFalse($user->fresh()->hasEnabledTwoFactor());
    }
}
