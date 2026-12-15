<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReservationDecision extends Notification
{
    public function __construct(
        public string $estado,
        public string $justificacao,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $aprovada = $this->estado === 'APROVADA';

        return (new MailMessage)
            ->subject($aprovada ? 'Reserva aprovada' : 'Pedido de reserva recusado')
            ->greeting("Olá, {$notifiable->nome}.")
            ->line($aprovada
                ? 'O teu pedido de reserva foi aprovado pelo gestor do espaço.'
                : 'O teu pedido de reserva foi recusado pelo gestor do espaço.')
            ->line('Justificação: '.$this->justificacao)
            ->action('Consultar as minhas reservas', url('/utilizador/reservas'));
    }
}
