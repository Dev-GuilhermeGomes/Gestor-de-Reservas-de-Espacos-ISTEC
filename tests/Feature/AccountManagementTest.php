<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ConfirmAccountEmailChange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

#[TestDox('Gestão da conta')]
class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    #[TestDox('Convidados são redirecionados ao tentar gerir a conta')]
    public function test_guest_is_redirected_from_account_management(): void
    {
        $this->get('/utilizador/conta')
            ->assertRedirectToRoute('login');
    }

    #[TestDox('Utilizadores autenticados podem consultar a gestão da conta')]
    public function test_authenticated_user_can_view_account_management(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => 'totp-secret',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/utilizador/conta')
            ->assertOk()
            ->assertSee('account.profile')
            ->assertSee($user->email);
    }

    #[TestDox('Atualiza dados pessoais e fotografia sem permitir alterar o perfil')]
    public function test_user_can_update_personal_details_and_profile_photo_without_changing_role(): void
    {
        Storage::fake('public');
        Notification::fake();
        $user = User::factory()->create();
        $currentEmail = $user->email;

        $response = $this->actingAs($user)->put('/utilizador/conta', [
            'nome' => 'Nome Atualizado',
            'email' => 'atualizado@example.test',
            'morada' => 'Rua do ISTEC, Porto',
            'data_nascimento' => '2000-01-15',
            'profile_photo' => UploadedFile::fake()->createWithContent(
                'perfil.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a5xoAAAAASUVORK5CYII='),
            ),
            'perfil' => 'ADMINISTRADOR',
            'ativo' => false,
        ]);

        $response->assertRedirect();
        $user->refresh();

        $this->assertSame('Nome Atualizado', $user->nome);
        $this->assertSame($currentEmail, $user->email);
        $this->assertSame('atualizado@example.test', $user->pending_email);
        $this->assertSame('Rua do ISTEC, Porto', $user->morada);
        $this->assertSame('2000-01-15', $user->data_nascimento->format('Y-m-d'));
        $this->assertSame('UTILIZADOR', $user->perfil);
        $this->assertTrue($user->ativo);
        $this->assertNotNull($user->profile_photo_path);
        Storage::disk('public')->assertExists($user->profile_photo_path);
    }

    #[TestDox('Rejeita um email que pertence a outro utilizador')]
    public function test_user_cannot_change_email_to_another_users_email(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $response = $this->actingAs($user)->put('/utilizador/conta', [
            'nome' => 'Nome Atualizado',
            'email' => $otherUser->email,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertSame($user->email, $user->fresh()->email);
    }

    #[TestDox('Pede confirmação do novo email e mantém o atual ativo até à confirmação')]
    public function test_email_change_sends_confirmation_and_keeps_the_current_email_active(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $newEmail = 'new-address@example.test';

        $response = $this->actingAs($user)->put('/utilizador/conta', [
            'nome' => $user->nome,
            'email' => $newEmail,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('utilizadores', [
            'id' => $user->id,
            'email' => $user->email,
            'pending_email' => $newEmail,
        ]);
        Notification::assertSentOnDemand(
            ConfirmAccountEmailChange::class,
            fn (ConfirmAccountEmailChange $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === [$newEmail => $user->nome]
                && in_array('mail', $channels, true)
                && str_contains($notification->url, 'utilizador/conta/email/verificar'),
        );
    }

    #[TestDox('Ativa o novo email através de uma ligação assinada válida')]
    public function test_signed_email_confirmation_activates_the_new_address(): void
    {
        $newEmail = 'new-address@example.test';
        $user = User::factory()->create(['pending_email' => $newEmail]);
        $url = URL::temporarySignedRoute(
            'account.email.verify',
            now()->addHour(),
            ['user' => $user->getKey(), 'hash' => sha1($newEmail)],
        );

        $response = $this->get($url);

        $response->assertRedirectToRoute('login');
        $this->assertDatabaseHas('utilizadores', [
            'id' => $user->id,
            'email' => $newEmail,
            'pending_email' => null,
        ]);
    }

    #[TestDox('Rejeita confirmações de email inválidas, expiradas ou desatualizadas')]
    public function test_email_confirmation_rejects_an_invalid_signature_or_outdated_request(): void
    {
        $newEmail = 'new-address@example.test';
        $user = User::factory()->create(['pending_email' => $newEmail]);
        $unsignedUrl = route('account.email.verify', [
            'user' => $user->getKey(),
            'hash' => sha1($newEmail),
        ]);

        $this->get($unsignedUrl)->assertForbidden();

        $expiredUrl = URL::temporarySignedRoute(
            'account.email.verify',
            now()->subMinute(),
            ['user' => $user->getKey(), 'hash' => sha1($newEmail)],
        );
        $this->get($expiredUrl)->assertForbidden();

        $user->pending_email = 'another-address@example.test';
        $user->save();
        $staleUrl = URL::temporarySignedRoute(
            'account.email.verify',
            now()->addHour(),
            ['user' => $user->getKey(), 'hash' => sha1($newEmail)],
        );

        $this->get($staleUrl)->assertForbidden();
        $this->assertSame($user->email, $user->fresh()->email);
    }

    #[TestDox('Permite reenviar ou cancelar a confirmação de email pendente')]
    public function test_user_can_resend_or_cancel_pending_email_confirmation(): void
    {
        Notification::fake();
        $pendingEmail = 'new-address@example.test';
        $user = User::factory()->create(['pending_email' => $pendingEmail]);

        $this->actingAs($user)
            ->post('/utilizador/conta/email/reenviar')
            ->assertRedirect();

        Notification::assertSentOnDemand(ConfirmAccountEmailChange::class);

        $this->delete('/utilizador/conta/email')
            ->assertRedirect();

        $this->assertNull($user->fresh()->pending_email);
    }

    #[TestDox('Rejeita fotografias num formato não suportado')]
    public function test_user_cannot_upload_an_unsupported_profile_photo(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->put('/utilizador/conta', [
            'nome' => $user->nome,
            'email' => $user->email,
            'profile_photo' => UploadedFile::fake()->create('perfil.svg', 10, 'image/svg+xml'),
        ]);

        $response->assertSessionHasErrors('profile_photo');
        $this->assertNull($user->fresh()->profile_photo_path);
        $this->assertSame([], Storage::disk('public')->allFiles('profile-photos'));
    }

    #[TestDox('Rejeita uma data de nascimento futura')]
    public function test_user_cannot_set_a_future_birth_date(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->put('/utilizador/conta', [
            'nome' => $user->nome,
            'email' => $user->email,
            'data_nascimento' => now()->addDay()->toDateString(),
        ]);

        $response->assertSessionHasErrors('data_nascimento');
        $this->assertNull($user->fresh()->data_nascimento);
    }

    #[TestDox('Exige a palavra-passe atual correta antes de a alterar')]
    public function test_user_must_confirm_the_current_password_before_changing_it(): void
    {
        $user = User::factory()->create(['password' => 'password-atual']);

        $response = $this->actingAs($user)->put('/utilizador/conta/palavra-passe', [
            'current_password' => 'password-incorreta',
            'password' => 'password-nova-segura',
            'password_confirmation' => 'password-nova-segura',
        ]);

        $response->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('password-atual', $user->fresh()->password));
    }

    #[TestDox('Altera a palavra-passe após confirmar a palavra-passe atual')]
    public function test_user_can_change_password_after_confirming_the_current_password(): void
    {
        $user = User::factory()->create(['password' => 'password-atual']);

        $response = $this->actingAs($user)->put('/utilizador/conta/palavra-passe', [
            'current_password' => 'password-atual',
            'password' => 'password-nova-segura',
            'password_confirmation' => 'password-nova-segura',
        ]);

        $response->assertRedirect();
        $this->assertTrue(Hash::check('password-nova-segura', $user->fresh()->password));
    }
}
