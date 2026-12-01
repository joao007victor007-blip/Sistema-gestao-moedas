<?php

namespace App\Livewire\Colaborador;

use App\Models\Resgate;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Meus pedidos: lista dos pedidos de quem está logado.
 */
class Pedidos extends Component
{
    public ?string $aviso = null;

    public function mount(): void
    {
        $this->aviso = session('aviso');
    }

    public function render(): View
    {
        return view('livewire.colaborador.pedidos', [
            'pedidos' => Resgate::with('produto')
                ->where('user_id', Auth::id())
                ->orderByDesc('solicitado_em')->orderByDesc('id')
                ->get(),
        ]);
    }
}
