<?php

namespace App\Notifications;

use App\Models\Resgate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail aos admins a cada novo pedido (ESCOPO seção 8). Sem CPF.
 * Vai pela fila, para o pedido do colaborador não esperar o envio.
 */
class NovoPedido extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $resgateId)
    {
        $this->afterCommit();
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $resgate = Resgate::with('user.setor', 'produto')->findOrFail($this->resgateId);

        return (new MailMessage)
            ->subject('Novo pedido no Gestor Moedas')
            ->greeting('Olá, '.$notifiable->primeiro_nome.'!')
            ->line('Um colaborador fez um novo pedido de troca de moedas:')
            ->line('**Colaborador:** '.$resgate->user->nome.($resgate->user->setor ? ' ('.$resgate->user->setor->nome.')' : ''))
            ->line('**Produto:** '.$resgate->produto->nome)
            ->line('**Preço:** '.$resgate->preco_moedas.' moedas · '.$resgate->valor_real_formatado)
            ->action('Abrir os resgates', route('gestor.resgates'))
            ->salutation('Gestor Moedas · Construtora Horizonte');
    }
}
