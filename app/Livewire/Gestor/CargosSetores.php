<?php

namespace App\Livewire\Gestor;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Cargo;
use App\Models\Setor;
use App\Services\CargosSetores as ServicoCargosSetores;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Tela "Cargos e setores": listas usadas no cadastro e nos filtros.
 */
class CargosSetores extends Component
{
    use ExigeAdmin;

    public string $novoCargo = '';

    public string $novoSetor = '';

    #[Locked]
    public ?string $editandoTipo = null;

    #[Locked]
    public ?int $editandoId = null;

    public string $editandoNome = '';

    public function criar(string $tipo, ServicoCargosSetores $servico): void
    {
        $campo = $tipo === 'cargo' ? 'novoCargo' : 'novoSetor';
        $nome = $this->{$campo};

        if ($this->executar(fn () => $servico->criar($this->tipoValido($tipo), $nome), ucfirst($tipo).' criado.')) {
            $this->{$campo} = '';
        }
    }

    public function editar(string $tipo, int $id): void
    {
        $item = $this->buscar($tipo, $id);
        $this->editandoTipo = $tipo;
        $this->editandoId = $item->id;
        $this->editandoNome = $item->nome;
    }

    public function salvarEdicao(ServicoCargosSetores $servico): void
    {
        if ($this->editandoId === null) {
            return;
        }

        $item = $this->buscar($this->editandoTipo, $this->editandoId);

        if ($this->executar(fn () => $servico->renomear($item, $this->editandoNome), 'Nome alterado.')) {
            $this->cancelarEdicao();
        }
    }

    public function cancelarEdicao(): void
    {
        $this->editandoTipo = null;
        $this->editandoId = null;
        $this->editandoNome = '';
    }

    public function excluir(string $tipo, int $id, ServicoCargosSetores $servico): void
    {
        $item = $this->buscar($tipo, $id);
        $this->executar(fn () => $servico->excluir($item), ucfirst($tipo).' excluído.');
    }

    public function render(): View
    {
        return view('livewire.gestor.cargos-setores', [
            'cargos' => Cargo::withCount('users')->orderBy('nome')->get(),
            'setores' => Setor::withCount('users')->orderBy('nome')->get(),
        ]);
    }

    private function tipoValido(string $tipo): string
    {
        abort_unless(in_array($tipo, ['cargo', 'setor'], true), 404);

        return $tipo;
    }

    private function buscar(?string $tipo, int $id): Cargo|Setor
    {
        return $this->tipoValido((string) $tipo) === 'cargo'
            ? Cargo::findOrFail($id)
            : Setor::findOrFail($id);
    }
}
