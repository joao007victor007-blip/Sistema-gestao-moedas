<?php

namespace App\Livewire\Gestor\Loja;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Fornecedor;
use App\Models\Produto;
use App\Services\Produtos;
use App\Support\Dinheiro;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Cadastro e edição de produto, com a foto (S-49).
 */
class Formulario extends Component
{
    use ExigeAdmin, WithFileUploads;

    #[Locked]
    public ?int $produtoId = null;

    public string $nome = '';

    public string $descricao = '';

    public string $fornecedor_id = '';

    public string $valor_real = '';

    public string $valor_moedas = '';

    public bool $controla_estoque = false;

    public string $estoque = '0';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $foto = null;

    public bool $removerFoto = false;

    public function mount(?Produto $produto = null): void
    {
        if ($produto?->exists) {
            $this->produtoId = $produto->id;
            $this->nome = $produto->nome;
            $this->descricao = (string) $produto->descricao;
            $this->fornecedor_id = (string) $produto->fornecedor_id;
            $this->valor_real = Dinheiro::paraCampo(Dinheiro::centavosDoDecimal((string) $produto->valor_real));
            $this->valor_moedas = (string) $produto->valor_moedas;
            $this->controla_estoque = $produto->controla_estoque;
            $this->estoque = (string) $produto->estoque;
        }
    }

    public function salvar(Produtos $servico)
    {
        // Primeiro filtro (tamanho); o tipo real é conferido pelo conteúdo no serviço Fotos.
        $this->validate(['foto' => ['nullable', 'file', 'max:5120']], ['foto.max' => 'A foto pode ter no máximo 5 MB.']);

        $produto = $this->produtoId ? Produto::findOrFail($this->produtoId) : null;

        $ok = $this->executar(fn () => $servico->salvar($produto, [
            'nome' => $this->nome,
            'descricao' => $this->descricao,
            'fornecedor_id' => $this->fornecedor_id === '' ? null : (int) $this->fornecedor_id,
            'valor_real' => $this->valor_real,
            'valor_moedas' => $this->valor_moedas,
            'controla_estoque' => $this->controla_estoque,
            'estoque' => $this->estoque,
        ], $this->foto, $this->removerFoto), 'Produto salvo.');

        if ($ok) {
            session()->flash('aviso', $produto ? 'Produto atualizado. Pedidos já feitos mantêm o preço da época.' : 'Produto cadastrado.');

            return $this->redirectRoute('gestor.loja.index');
        }
    }

    public function render(): View
    {
        $produto = $this->produtoId ? Produto::with('fornecedor')->find($this->produtoId) : null;

        // Fornecedores ativos; ao editar, também o fornecedor atual (mesmo se inativo).
        $fornecedores = Fornecedor::where('ativo', true)
            ->when($produto, fn ($q) => $q->orWhere('id', $produto->fornecedor_id))
            ->orderBy('nome')->get();

        return view('livewire.gestor.loja.formulario', [
            'produto' => $produto,
            'fornecedores' => $fornecedores,
            'editando' => $produto !== null,
        ]);
    }
}
