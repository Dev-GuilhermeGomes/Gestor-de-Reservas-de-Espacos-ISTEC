<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmAccountEmailChange extends Notification
{
    public function __construct(
        public string $nome,
        public string $url,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirmação de alteração do e-mail')
            ->greeting("Olá, {$this->nome}.")
            ->line('Recebemos um pedido para alterar o e-mail associado à tua conta ISTEC.')
            ->action('Confirmar novo e-mail', $this->url)
            ->line('O teu endereço atual mantém-se até confirmares este pedido.')
            ->line('Este link expira dentro de 60 minutos. Se não pediste esta alteração, ignora esta mensagem.');
    }
}
