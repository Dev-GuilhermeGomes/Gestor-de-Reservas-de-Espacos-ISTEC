<?php

namespace App\Policies;

use App\Models\Reserva;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReservaPolicy
{
    /**
     * O utilizador pode alterar a reserva? Só se for dele e ainda puder ser modificada.
     */
    public function update(User $user, Reserva $reserva): Response
    {
        if ($reserva->utilizador()->isNot($user)) {
            return Response::denyAsNotFound(); // 404: nem revela que a reserva existe
        }

        return $reserva->podeSerModificada()
            ? Response::allow()
            : Response::deny('Esta reserva já não pode ser alterada ou cancelada.');
    }

    /**
     * Cancelar segue exatamente as mesmas regras que alterar.
     */
    public function delete(User $user, Reserva $reserva): Response
    {
        return $this->update($user, $reserva);
    }
}
