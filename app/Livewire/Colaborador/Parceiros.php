<?php

namespace App\Livewire\Colaborador;

use App\Models\Parceiro;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Nossos parceiros (só informativo). Tocar no parceiro abre as informações.
 */
class Parceiros extends Component
{
    public function render(): View
    {
        return view('livewire.colaborador.parceiros', [
            'parceiros' => Parceiro::ativos()->orderBy('nome')->get(),
        ]);
    }
}
