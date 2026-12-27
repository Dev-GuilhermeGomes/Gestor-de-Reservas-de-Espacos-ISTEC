<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

#[TestDox('Autenticação de dois fatores opcional')]
class OptionalTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    #[TestDox('Permite iniciar sessão sem configurar autenticação de dois fatores')]
    public function test_user_can_sign_in_without_configuring_two_factor_authentication(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])
            ->assertRedirect('/painel')
            ->assertSessionMissing('two_factor.pending_user_id')
            ->assertSessionMissing('two_factor.setup_secret');

        $this->assertAuthenticatedAs($user);
    }

    #[TestDox('Permite ativar a autenticação de dois fatores nas definições de segurança')]
    public function test_user_can_enable_two_factor_authentication_from_account_security(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/utilizador/seguranca')
            ->assertOk()
            ->assertSee('user.security');

        $this->get('/two-factor/setup')
            ->assertOk()
            ->assertSee('user.security');

        $secret = $this->app['session.store']->get('two_factor.setup_secret');
        $this->assertIsString($secret);

        $code = app(Google2FA::class)->getCurrentOtp($secret);
        $this->post('/two-factor/setup', ['code' => $code])
            ->assertRedirect('/utilizador/seguranca');

        $user->refresh();
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertAuthenticatedAs($user);
    }

    #[TestDox('Exige o código autenticador no início de sessão quando a autenticação de dois fatores está ativa')]
    public function test_enabled_user_must_complete_the_authenticator_challenge_at_login(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/two-factor/challenge');

        $this->assertGuest();

        $code = app(Google2FA::class)->getCurrentOtp($secret);
        $this->post('/two-factor/challenge', ['code' => $code])
            ->assertRedirect('/painel');

        $this->assertAuthenticatedAs($user);
    }

    #[TestDox('Permite desativar a autenticação de dois fatores com palavra-passe e código válidos')]
    public function test_user_can_disable_two_factor_with_password_and_authenticator_code(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($user)
            ->post('/two-factor/disable', [
                'password' => 'password',
                'code' => app(Google2FA::class)->getCurrentOtp($secret),
            ])
            ->assertRedirect('/utilizador/seguranca');

        $user->refresh();
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
    }

    #[TestDox('Impede convidados de gerir as definições de autenticação de dois fatores')]
    public function test_guest_cannot_manage_two_factor_settings(): void
    {
        $this->get('/utilizador/seguranca')->assertRedirect('/login');
        $this->get('/two-factor/setup')->assertRedirect('/login');
        $this->post('/two-factor/setup', ['code' => '123456'])->assertRedirect('/login');
    }
}
