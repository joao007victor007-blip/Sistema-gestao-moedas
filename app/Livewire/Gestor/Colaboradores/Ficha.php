<?php

namespace App\Livewire\Gestor\Colaboradores;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\User;
use App\Services\Colaboradores;
use App\Services\Saldo;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Ficha do colaborador: dados completos (único lugar com o CPF completo, S-54),
 * saldo resumido e as ações de inativar, reativar, perfil de admin e senha.
 */
class Ficha extends Component
{
    use ExigeAdmin;

    #[Locked]
    public int $userId;

    /** Painel de ação aberto: inativar | reativar | admin */
    public ?string $painel = null;

    public string $motivoInativacao = '';

    public string $dataInativacao = '';

    public string $novaAdmissao = '';

    public string $emailAdmin = '';

    /** @var array<int|string, string> id do resgate aprovado → "sim" | "nao" (a compra já foi feita?) */
    public array $comprasRealizadas = [];

    public function mount(User $user): void
    {
        $this->userId = $user->id;
        $this->aviso = session('aviso');
    }

    public function abrir(string $painel): void
    {
        abort_unless(in_array($painel, ['inativar', 'reativar', 'admin'], true), 404);

        $user = $this->user();
        $this->painel = $painel;
        $this->erro = null;
        $this->resetValidation();
        $this->dataInativacao = now()->toDateString();
        $this->novaAdmissao = $user->data_admissao->toDateString();
        $this->emailAdmin = (string) $user->email;
    }

    public function fechar(): void
    {
        $this->reset('painel', 'motivoInativacao', 'dataInativacao', 'novaAdmissao', 'emailAdmin', 'comprasRealizadas');
    }

    public function inativar(Colaboradores $servico): void
    {
        $compras = [];
        foreach ($this->comprasRealizadas as $id => $resposta) {
            if (in_array($resposta, ['sim', 'nao'], true)) {
                $compras[(int) $id] = $resposta === 'sim';
            }
        }

        $mensagem = 'Colaborador inativado. O acesso foi bloqueado, o saldo ficou congelado e os pedidos em aberto foram cancelados.';
        if ($this->executar(fn () => $servico->inativar($this->user(), $this->motivoInativacao, $this->dataInativacao ?: null, $compras), $mensagem)) {
            $this->fechar();
        }
    }

    public function reativar(Colaboradores $servico): void
    {
        $user = $this->user();
        $novaAdmissao = $this->novaAdmissao !== $user->data_admissao->toDateString() ? $this->novaAdmissao : null;

        if ($this->executar(fn () => $servico->reativar($user, $novaAdmissao), 'Colaborador reativado. O acesso voltou a funcionar.')) {
            $this->fechar();
        }
    }

    public function marcarAdmin(Colaboradores $servico): void
    {
        if ($this->executar(fn () => $servico->marcarAdmin($this->user(), $this->emailAdmin), 'Marcado como admin. O link para criar a senha foi enviado ao e-mail.')) {
            $this->fechar();
        }
    }

    public function desmarcarAdmin(Colaboradores $servico): void
    {
        $this->executar(fn () => $servico->desmarcarAdmin($this->user()), 'Perfil de admin retirado.');
    }

    public function voltarSenhaPadrao(Colaboradores $servico): void
    {
        $this->executar(fn () => $servico->voltarSenhaPadrao($this->user()), 'A senha voltou a ser @ seguido dos números do CPF. As sessões abertas da pessoa foram encerradas.');
    }

    public function reenviarLink(Colaboradores $servico): void
    {
        $this->executar(fn () => $servico->reenviarLink($this->user()), 'Novo link enviado. O link anterior deixou de valer.');
    }

    public function render(Saldo $saldo): View
    {
        $user = $this->user()->load('cargo', 'setor');

        return view('livewire.gestor.colaboradores.ficha', [
            'user' => $user,
            'saldo' => $saldo->de($user),
            'pedidosEmAberto' => $this->painel === 'inativar' ? app(\App\Services\Resgates::class)->pedidosEmAberto($user) : collect(),
            'eVoce' => $user->is(Auth::user()),
        ]);
    }

    private function user(): User
    {
        return User::findOrFail($this->userId);
    }
}
