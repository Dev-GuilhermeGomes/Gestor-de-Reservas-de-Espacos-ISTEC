<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('Teste unitário de exemplo')]
class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    #[TestDox('Confirma uma condição verdadeira')]
    public function test_that_true_is_true(): void
    {
        $this->assertTrue(true);
    }
}
