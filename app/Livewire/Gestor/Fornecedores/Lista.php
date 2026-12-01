<?php

namespace App\Livewire\Gestor\Fornecedores;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Fornecedor;
use App\Services\Fornecedores;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Lista de fornecedores com o fluxo de entrega de cada um.
 */
class Lista extends Component
{
    use ExigeAdmin;

    /** ativos | inativos | todos */
    public string $situacao = 'ativos';

    public function mount(): void
    {
        $this->aviso = session('aviso');
    }

    public function alternarAtivo(int $id, Fornecedores $servico): void
    {
        $fornecedor = Fornecedor::findOrFail($id);
        $this->executar(fn () => $servico->definirAtivo($fornecedor, ! $fornecedor->ativo), $fornecedor->ativo ? 'Fornecedor inativado.' : 'Fornecedor ativado.');
    }

    public function excluir(int $id, Fornecedores $servico): void
    {
        $fornecedor = Fornecedor::findOrFail($id);
        $this->executar(fn () => $servico->excluir($fornecedor), 'Fornecedor excluído.');
    }

    public function render(): View
    {
        return view('livewire.gestor.fornecedores.lista', [
            'fornecedores' => Fornecedor::with('etapas')->withCount('produtos')
                ->when($this->situacao === 'ativos', fn ($q) => $q->where('ativo', true))
                ->when($this->situacao === 'inativos', fn ($q) => $q->where('ativo', false))
                ->orderBy('nome')->get(),
        ]);
    }
}
