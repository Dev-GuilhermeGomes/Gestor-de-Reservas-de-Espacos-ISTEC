<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

#[TestDox('Teste de exemplo da aplicação')]
class ExampleTest extends TestCase
{
    #[TestDox('Redireciona convidados da página inicial para o início de sessão')]
    public function test_guest_request_to_root_redirects_to_login(): void
    {
        $this->get('/')
            ->assertRedirect('/login');
    }
}
