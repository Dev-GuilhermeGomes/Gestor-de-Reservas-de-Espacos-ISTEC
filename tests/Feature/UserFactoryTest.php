<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Factories\UserFactory;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

#[TestDox('Factory de utilizadores')]
class UserFactoryTest extends TestCase
{
    #[TestDox('Confirma que o modelo de utilizador disponibiliza uma factory')]
    public function test_user_model_exposes_its_factory(): void
    {
        $this->assertTrue(method_exists(User::class, 'factory'));
    }

    #[TestDox('Confirma que a factory preenche o atributo de nome personalizado')]
    public function test_factory_uses_the_custom_user_name_attribute(): void
    {
        $user = (new User)->fill((new UserFactory)->definition());

        $this->assertNotEmpty($user->nome);
    }
}
