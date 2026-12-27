<?php

namespace Tests\Feature;

use App\Models\User;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

#[TestDox('Submissão de reservas')]
class ReservationSubmissionTest extends TestCase
{
    #[TestDox('Redireciona convidados do formulário de reserva para o início de sessão')]
    public function test_guest_request_for_reservation_form_redirects_to_login(): void
    {
        $this->get('/utilizador/reservar')
            ->assertRedirectToRoute('login');
    }

    #[TestDox('Valida os campos obrigatórios ao submeter uma reserva')]
    public function test_authenticated_user_gets_validation_errors_when_submission_fields_are_missing(): void
    {
        $user = (new User)->forceFill([
            'id' => 1,
            'nome' => 'Utilizador QA',
            'email' => 'qa@example.test',
            'perfil' => 'UTILIZADOR',
            'ativo' => true,
        ]);

        $this->actingAs($user)
            ->post('/utilizador/reservar')
            ->assertInvalid(['espaco_id', 'inicio', 'fim', 'participantes', 'motivo']);
    }
}
