<?php

namespace App\Notifications;

use App\Services\Senhas;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail com o link de primeira senha do admin (S-21). Nenhuma senha vai por e-mail.
 */
class LinkPrimeiraSenha extends Notification
{
    public function __construct(private readonly string $url) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Gestor Moedas: crie sua senha de acesso')
            ->greeting('Olá, '.$notifiable->primeiro_nome.'!')
            ->line('Você recebeu acesso de administrador ao Gestor Moedas, o painel das Moedas Horizonte.')
            ->line('Clique no botão abaixo para criar a sua senha.')
            ->action('Criar minha senha', $this->url)
            ->line('O link vale por '.Senhas::DIAS_VALIDADE_LINK.' dias e só pode ser usado uma vez.')
            ->line('Se você não esperava este e-mail, ignore esta mensagem e avise a TI.')
            ->salutation('TI · Construtora Horizonte');
    }
}
