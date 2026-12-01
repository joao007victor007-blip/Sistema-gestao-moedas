<?php

namespace App\Livewire\Colaborador;

use App\Models\Aviso;
use App\Services\Avisos as ServicoAvisos;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Lista de avisos. Abrir a lista marca todos como lidos (ESCOPO seção 5);
 * os que eram novos ficam destacados nesta visita.
 */
class Avisos extends Component
{
    /** @var array<int, int> */
    #[Locked]
    public array $novos = [];

    public function mount(ServicoAvisos $avisos): void
    {
        $user = Auth::user();
        $this->novos = Aviso::where('user_id', $user->id)->naoLidos()->pluck('id')->all();
        $avisos->marcarTodosComoLidos($user);
    }

    public function render(ServicoAvisos $avisos): View
    {
        return view('livewire.colaborador.avisos', ['avisos' => $avisos->listar(Auth::user(), 50)]);
    }
}
