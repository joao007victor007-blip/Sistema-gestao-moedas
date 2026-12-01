<?php

namespace App\Livewire\Gestor;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Parceiro;
use App\Services\Parceiros as ServicoParceiros;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Tela "Parceiros": o DP cadastra os parceiros (só informativo).
 */
class Parceiros extends Component
{
    use ExigeAdmin;

    /** null = cadastrando um novo; id = editando. */
    #[Locked]
    public ?int $editandoId = null;

    public bool $formularioAberto = false;

    public string $nome = '';

    public string $beneficio = '';

    public string $informacoes = '';

    public function novo(): void
    {
        $this->reset('editandoId', 'nome', 'beneficio', 'informacoes');
        $this->resetValidation();
        $this->formularioAberto = true;
        $this->aviso = null;
        $this->erro = null;
    }

    public function editar(int $id): void
    {
        $parceiro = Parceiro::findOrFail($id);
        $this->editandoId = $parceiro->id;
        $this->nome = $parceiro->nome;
        $this->beneficio = $parceiro->beneficio;
        $this->informacoes = (string) $parceiro->informacoes;
        $this->resetValidation();
        $this->formularioAberto = true;
    }

    public function cancelar(): void
    {
        $this->reset('editandoId', 'nome', 'beneficio', 'informacoes', 'formularioAberto');
        $this->resetValidation();
    }

    public function salvar(ServicoParceiros $servico): void
    {
        $parceiro = $this->editandoId ? Parceiro::findOrFail($this->editandoId) : null;

        $servico->salvar($parceiro, [
            'nome' => $this->nome,
            'beneficio' => $this->beneficio,
            'informacoes' => $this->informacoes,
        ]);

        $this->cancelar();
        $this->aviso = $parceiro ? 'Parceiro atualizado.' : 'Parceiro cadastrado. Ele já aparece no painel dos colaboradores.';
    }

    public function alternarAtivo(int $id, ServicoParceiros $servico): void
    {
        $parceiro = Parceiro::findOrFail($id);
        $this->executar(fn () => $servico->definirAtivo($parceiro, ! $parceiro->ativo), $parceiro->ativo ? 'Parceiro inativado: não aparece mais para os colaboradores.' : 'Parceiro ativado.');
    }

    public function excluir(int $id, ServicoParceiros $servico): void
    {
        $parceiro = Parceiro::findOrFail($id);
        $this->executar(fn () => $servico->excluir($parceiro), 'Parceiro excluído.');
    }

    public function render(): View
    {
        return view('livewire.gestor.parceiros', [
            'parceiros' => Parceiro::orderByDesc('ativo')->orderBy('nome')->get(),
            'limiteBeneficio' => ServicoParceiros::TAMANHO_BENEFICIO,
            'limiteInformacoes' => ServicoParceiros::TAMANHO_INFORMACOES,
        ]);
    }
}
