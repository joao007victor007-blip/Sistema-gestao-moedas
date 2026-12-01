<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * Páginas do Moedas Horizonte (painel do colaborador). Cada página só monta o
 * layout com o componente Livewire.
 */
class ColaboradorController extends Controller
{
    public function inicio(): View
    {
        return view('colaborador.inicio');
    }

    public function loja(): View
    {
        return view('colaborador.loja');
    }

    public function pedidos(): View
    {
        return view('colaborador.pedidos');
    }

    public function pedido(int $resgate): View
    {
        return view('colaborador.pedido', ['resgate' => $resgate]);
    }

    public function parceiros(): View
    {
        return view('colaborador.parceiros');
    }

    public function avisos(): View
    {
        return view('colaborador.avisos');
    }
}
