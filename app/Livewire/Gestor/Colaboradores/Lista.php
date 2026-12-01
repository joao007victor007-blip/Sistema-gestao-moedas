<?php

namespace App\Livewire\Gestor\Colaboradores;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Cargo;
use App\Models\Setor;
use App\Models\User;
use App\Services\ExportacaoXlsx;
use App\Support\Cpf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lista de colaboradores com busca, filtros e exportação (S-48, S-54).
 * A busca aceita o nome ou o CPF completo; a lista mostra sempre o CPF mascarado.
 */
class Lista extends Component
{
    use ExigeAdmin, WithPagination;

    public string $busca = '';

    public string $setor = '';

    public string $cargo = '';

    /** ativos | inativos | todos */
    public string $situacao = 'ativos';

    /** todos | admins | colaboradores */
    public string $perfil = 'todos';

    public function updated(string $propriedade): void
    {
        if (in_array($propriedade, ['busca', 'setor', 'cargo', 'situacao', 'perfil'], true)) {
            $this->resetPage();
        }
    }

    public function limparFiltros(): void
    {
        $this->reset('busca', 'setor', 'cargo', 'situacao', 'perfil');
        $this->resetPage();
    }

    public function exportar(ExportacaoXlsx $exportacao): StreamedResponse
    {
        $linhas = $this->consulta()->with('cargo', 'setor')->lazy()->map(fn (User $u) => [
            $u->nome,
            $u->cpf_mascarado,
            $u->cargo?->nome,
            $u->setor?->nome,
            $u->data_admissao?->format('d/m/Y'),
            $u->ativo ? 'Ativo' : 'Inativo',
            $u->is_admin ? 'Admin' : 'Colaborador',
        ]);

        return $exportacao->baixar(
            'colaboradores-'.now()->format('Y-m-d-His').'.xlsx',
            'Colaboradores',
            ['Nome', 'CPF', 'Cargo', 'Setor', 'Admissão', 'Situação', 'Perfil'],
            $linhas,
            $this->filtrosParaAuditoria(),
        );
    }

    public function render(): View
    {
        return view('livewire.gestor.colaboradores.lista', [
            'colaboradores' => $this->consulta()->with('cargo', 'setor')->paginate(25),
            'cargos' => Cargo::orderBy('nome')->get(),
            'setores' => Setor::orderBy('nome')->get(),
        ]);
    }

    /** @return Builder<User> */
    private function consulta(): Builder
    {
        $termo = trim($this->busca);
        $digitos = preg_replace('/\D/', '', $termo);

        return User::query()
            ->when($termo !== '', function (Builder $q) use ($termo, $digitos) {
                // CPF completo (com ou sem pontuação): busca exata. Senão, pelo nome.
                if (strlen($digitos) === 11 && preg_match('/^[\d.\-\s]+$/', $termo)) {
                    $q->where('cpf', Cpf::normalizar($digitos));
                } else {
                    $q->where('nome', 'like', '%'.addcslashes($termo, '%_\\').'%');
                }
            })
            ->when($this->setor !== '', fn (Builder $q) => $q->where('setor_id', (int) $this->setor))
            ->when($this->cargo !== '', fn (Builder $q) => $q->where('cargo_id', (int) $this->cargo))
            ->when($this->situacao === 'ativos', fn (Builder $q) => $q->where('ativo', true))
            ->when($this->situacao === 'inativos', fn (Builder $q) => $q->where('ativo', false))
            ->when($this->perfil === 'admins', fn (Builder $q) => $q->where('is_admin', true))
            ->when($this->perfil === 'colaboradores', fn (Builder $q) => $q->where('is_admin', false))
            ->orderBy('nome');
    }

    /** @return array<string, mixed> */
    private function filtrosParaAuditoria(): array
    {
        $termo = trim($this->busca);

        return [
            // Nunca grava um CPF digitado na busca: só indica que houve busca por CPF.
            'busca' => $termo === '' ? null : (strlen(preg_replace('/\D/', '', $termo)) === 11 ? '(CPF)' : $termo),
            'setor_id' => $this->setor ?: null,
            'cargo_id' => $this->cargo ?: null,
            'situacao' => $this->situacao,
            'perfil' => $this->perfil,
        ];
    }
}
