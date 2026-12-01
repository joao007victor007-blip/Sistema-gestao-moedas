<?php

namespace App\Http\Controllers\Gestor;

use App\Http\Controllers\Controller;
use App\Models\Fornecedor;
use App\Models\Produto;
use App\Models\User;
use Illuminate\View\View;

/**
 * Páginas do Gestor Moedas. Cada página só monta o layout com o componente
 * Livewire; as regras ficam nos serviços. (Controller em vez de closures nas
 * rotas para permitir "route:cache" em produção.)
 */
class PaginasController extends Controller
{
    public function cargosSetores(): View
    {
        return view('gestor.cargos-setores');
    }

    public function valores(): View
    {
        return view('gestor.valores');
    }

    public function movimentacoes(): View
    {
        return view('gestor.movimentacoes');
    }

    public function saldos(): View
    {
        return view('gestor.saldos.index');
    }

    public function historico(User $user): View
    {
        return view('gestor.saldos.historico', ['user' => $user]);
    }

    public function fornecedores(): View
    {
        return view('gestor.fornecedores.index');
    }

    public function novoFornecedor(): View
    {
        return view('gestor.fornecedores.formulario', ['fornecedor' => null]);
    }

    public function editarFornecedor(Fornecedor $fornecedor): View
    {
        return view('gestor.fornecedores.formulario', ['fornecedor' => $fornecedor]);
    }

    public function loja(): View
    {
        return view('gestor.loja.index');
    }

    public function novoProduto(): View
    {
        return view('gestor.loja.formulario', ['produto' => null]);
    }

    public function editarProduto(Produto $produto): View
    {
        return view('gestor.loja.formulario', ['produto' => $produto]);
    }

    public function auditoria(): View
    {
        return view('gestor.auditoria.index');
    }

    public function statusSistema(): View
    {
        return view('gestor.auditoria.status');
    }

    public function backups(): View
    {
        return view('gestor.auditoria.backups');
    }

    public function resgates(): View
    {
        return view('gestor.resgates.index');
    }

    public function parceiros(): View
    {
        return view('gestor.parceiros');
    }

    public function orcamento(): View
    {
        return view('gestor.orcamento');
    }

    public function importacao(): View
    {
        return view('gestor.importacao');
    }

    public function colaboradores(): View
    {
        return view('gestor.colaboradores.index');
    }

    public function novoColaborador(): View
    {
        return view('gestor.colaboradores.formulario', ['user' => null]);
    }

    public function editarColaborador(User $user): View
    {
        return view('gestor.colaboradores.formulario', ['user' => $user]);
    }

    public function fichaColaborador(User $user): View
    {
        return view('gestor.colaboradores.ficha', ['user' => $user]);
    }
}
