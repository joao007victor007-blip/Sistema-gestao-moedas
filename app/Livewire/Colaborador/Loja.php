<?php

namespace App\Livewire\Colaborador;

use App\Exceptions\RegraDeNegocio;
use App\Models\Produto;
use App\Services\Resgates;
use App\Services\Saldo;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Loja (troca de moedas). Lista → detalhe → confirmação → pedido.
 * O motivo de cada bloqueio vem do serviço (mesma regra do pedido).
 */
class Loja extends Component
{
    #[Locked]
    public ?int $produtoId = null;

    /** lista | detalhe | confirmar */
    #[Locked]
    public string $passo = 'lista';

    public ?string $erro = null;

    public function ver(int $id): void
    {
        $this->produtoId = Produto::ativos()->find($id)?->id ?? abort(404);
        $this->passo = 'detalhe';
        $this->erro = null;
    }

    public function querTrocar(Resgates $servico): void
    {
        $produto = $this->produto();
        $motivo = $servico->podePedir(Auth::user(), $produto);

        if ($motivo !== null) {
            $this->erro = rtrim($motivo, '.').'.';

            return;
        }

        $this->passo = 'confirmar';
    }

    public function voltar(): void
    {
        $this->passo = $this->passo === 'confirmar' ? 'detalhe' : 'lista';
        $this->erro = null;
        if ($this->passo === 'lista') {
            $this->produtoId = null;
        }
    }

    public function confirmar(Resgates $servico)
    {
        try {
            $servico->pedir(Auth::user(), $this->produto());
        } catch (RegraDeNegocio $e) {
            $this->erro = $e->getMessage();
            $this->passo = 'detalhe';

            return null;
        }

        session()->flash('aviso', 'Pedido enviado! Acompanhe em Meus pedidos.');

        return $this->redirectRoute('pedidos');
    }

    public function render(Resgates $servico, Saldo $saldo): View
    {
        $user = Auth::user();
        $produtos = Produto::ativos()->orderBy('valor_moedas')->orderBy('nome')->get();
        $resumo = $saldo->de($user);

        return view('livewire.colaborador.loja', [
            'produtos' => $produtos,
            'motivos' => $servico->motivosDaLoja($user, $produtos),
            'produto' => $this->produtoId ? $produtos->firstWhere('id', $this->produtoId) : null,
            'resumo' => $resumo,
        ]);
    }

    private function produto(): Produto
    {
        return Produto::ativos()->find($this->produtoId) ?? abort(404);
    }
}
