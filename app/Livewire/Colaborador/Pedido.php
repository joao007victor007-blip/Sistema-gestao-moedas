<?php

namespace App\Livewire\Colaborador;

use App\Exceptions\RegraDeNegocio;
use App\Models\Resgate;
use App\Services\Resgates;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Detalhe de um pedido: linha do tempo, comentários visíveis do RH e
 * cancelamento enquanto espera o RH. Pedido de outra pessoa → 404 (S-30).
 * Notas internas nunca aparecem (S-57).
 */
class Pedido extends Component
{
    #[Locked]
    public int $resgateId;

    public ?string $aviso = null;

    public ?string $erro = null;

    public function mount(int $resgate): void
    {
        $this->resgateId = $this->doColaborador($resgate)->id;
    }

    public function cancelar(Resgates $servico): void
    {
        $this->erro = null;

        try {
            $servico->cancelarPeloColaborador($this->doColaborador($this->resgateId), Auth::user());
            $this->aviso = 'Pedido cancelado. As moedas separadas voltaram para você.';
        } catch (RegraDeNegocio $e) {
            $this->erro = $e->getMessage();
        }
    }

    public function render(): View
    {
        $resgate = $this->doColaborador($this->resgateId);
        $resgate->load(['produto', 'etapas', 'comentarios' => fn ($q) => $q->where('interno', false)]);

        return view('livewire.colaborador.pedido', ['pedido' => $resgate]);
    }

    private function doColaborador(int $id): Resgate
    {
        return Resgate::where('user_id', Auth::id())->find($id) ?? abort(404);
    }
}
