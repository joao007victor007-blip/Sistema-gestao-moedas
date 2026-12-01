<?php

namespace App\Livewire\Gestor\Loja;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Fornecedor;
use App\Models\Produto;
use App\Services\ExportacaoXlsx;
use App\Services\Produtos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Produtos da loja com filtros e exportação.
 */
class Lista extends Component
{
    use ExigeAdmin, WithPagination;

    public string $busca = '';

    public string $fornecedor = '';

    /** ativos | inativos | todos */
    public string $situacao = 'todos';

    public string $minimo = '';

    public string $maximo = '';

    public function mount(): void
    {
        $this->aviso = session('aviso');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function alternarAtivo(int $id, Produtos $servico): void
    {
        $produto = Produto::findOrFail($id);
        $this->executar(fn () => $servico->definirAtivo($produto, ! $produto->ativo), $produto->ativo ? 'Produto inativado.' : 'Produto ativado.');
    }

    public function excluir(int $id, Produtos $servico): void
    {
        $produto = Produto::findOrFail($id);
        $this->executar(fn () => $servico->excluir($produto), 'Produto excluído.');
    }

    public function exportar(ExportacaoXlsx $exportacao): StreamedResponse
    {
        $linhas = $this->consulta()->with('fornecedor')->lazy()->map(fn (Produto $p) => [
            $p->nome, $p->fornecedor?->nome, (float) $p->valor_real, $p->valor_moedas,
            $p->controla_estoque ? $p->estoque : 'Não controla', $p->ativo ? 'Ativo' : 'Inativo',
        ]);

        return $exportacao->baixar(
            'produtos-'.now()->format('Y-m-d-His').'.xlsx',
            'Produtos',
            ['Produto', 'Fornecedor', 'Valor real (R$)', 'Moedas', 'Estoque', 'Situação'],
            $linhas,
            ['busca' => $this->busca ?: null, 'fornecedor_id' => $this->fornecedor ?: null, 'situacao' => $this->situacao,
                'minimo' => $this->minimo ?: null, 'maximo' => $this->maximo ?: null],
        );
    }

    public function render(): View
    {
        return view('livewire.gestor.loja.lista', [
            'produtos' => $this->consulta()->with('fornecedor')->paginate(20),
            'fornecedores' => Fornecedor::orderBy('nome')->get(['id', 'nome']),
        ]);
    }

    /** @return Builder<Produto> */
    private function consulta(): Builder
    {
        return Produto::query()
            ->when(trim($this->busca) !== '', fn (Builder $q) => $q->where('nome', 'like', '%'.addcslashes(trim($this->busca), '%_\\').'%'))
            ->when($this->fornecedor !== '', fn (Builder $q) => $q->where('fornecedor_id', (int) $this->fornecedor))
            ->when($this->situacao === 'ativos', fn (Builder $q) => $q->where('ativo', true))
            ->when($this->situacao === 'inativos', fn (Builder $q) => $q->where('ativo', false))
            ->when(ctype_digit(trim($this->minimo)), fn (Builder $q) => $q->where('valor_moedas', '>=', (int) $this->minimo))
            ->when(ctype_digit(trim($this->maximo)), fn (Builder $q) => $q->where('valor_moedas', '<=', (int) $this->maximo))
            ->orderBy('nome');
    }
}
