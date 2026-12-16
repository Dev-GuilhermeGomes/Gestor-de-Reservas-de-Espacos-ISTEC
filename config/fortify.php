<?php

// O Fortify está instalado mas não é usado: a autenticação, o 2FA e a conta
// são geridos pelo AuthController e AccountController do projeto.
// Sem features ativas, o Fortify não regista rotas (register, forgot-password, etc.).
return [
    'features' => [],
];
