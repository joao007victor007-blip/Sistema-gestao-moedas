<?php

namespace App\Livewire\Gestor\Saldos;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Cargo;
use App\Models\Setor;
use App\Models\User;
use App\Services\ExportacaoXlsx;
use App\Services\Saldo;
use App\Support\Cpf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tela "Saldos": todos os colaboradores com acumulado, usado, reservado,
 * atual e disponível. Clicar abre o histórico da pessoa.
 */
class Lista extends Component
{
    use ExigeAdmin, WithPagination;

    private const ORDENACOES = ['nome', 'saldo_acumulado', 'saldo_usado', 'saldo_reservado', 'saldo_atual', 'saldo_disponivel'];

    public string $busca = '';

    public string $setor = '';

    public string $cargo = '';

    public string $situacao = 'ativos';

    /** todos | negativos | zerados | positivos */
    public string $faixa = 'todos';

    public string $minimo = '';

    public string $maximo = '';

    public string $ordenarPor = 'nome';

    public string $direcao = 'asc';

    public function updated(string $propriedade): void
    {
        $this->resetPage();
    }

    public function ordenar(string $campo): void
    {
        abort_unless(in_array($campo, self::ORDENACOES, true), 404);

        $this->direcao = $this->ordenarPor === $campo && $this->direcao === 'asc' ? 'desc' : 'asc';
        $this->ordenarPor = $campo;
        $this->resetPage();
    }

    public function exportar(ExportacaoXlsx $exportacao, Saldo $saldo): StreamedResponse
    {
        $linhas = $this->consulta($saldo)->with('cargo', 'setor')->lazy()->map(fn (User $u) => [
            $u->nome, $u->cpf_mascarado, $u->cargo?->nome, $u->setor?->nome, $u->ativo ? 'Ativo' : 'Inativo',
            (int) $u->saldo_acumulado, (int) $u->saldo_usado, (int) $u->saldo_reservado, (int) $u->saldo_atual, (int) $u->saldo_disponivel,
        ]);

        return $exportacao->baixar(
            'saldos-'.now()->format('Y-m-d-His').'.xlsx',
            'Saldos',
            ['Nome', 'CPF', 'Cargo', 'Setor', 'Situação', 'Acumulado', 'Usado', 'Reservado', 'Atual', 'Disponível'],
            $linhas,
            ['setor_id' => $this->setor ?: null, 'cargo_id' => $this->cargo ?: null, 'situacao' => $this->situacao,
                'faixa' => $this->faixa, 'minimo' => $this->minimo ?: null, 'maximo' => $this->maximo ?: null,
                'busca' => $this->busca === '' ? null : (strlen(preg_replace('/\D/', '', $this->busca)) === 11 ? '(CPF)' : $this->busca)],
        );
    }

    public function render(Saldo $saldo): View
    {
        return view('livewire.gestor.saldos.lista', [
            'colaboradores' => $this->consulta($saldo)->with('cargo', 'setor')->paginate(25),
            'cargos' => Cargo::orderBy('nome')->get(),
            'setores' => Setor::orderBy('nome')->get(),
        ]);
    }

    /** @return Builder<User> */
    private function consulta(Saldo $saldo): Builder
    {
        $atual = Saldo::EXPRESSAO_ATUAL;
        $termo = trim($this->busca);
        $digitos = preg_replace('/\D/', '', $termo);
        $campo = in_array($this->ordenarPor, self::ORDENACOES, true) ? $this->ordenarPor : 'nome';

        return $saldo->consultaColaboradores()
            ->when($termo !== '', function (Builder $q) use ($termo, $digitos) {
                if (strlen($digitos) === 11 && preg_match('/^[\d.\-\s]+$/', $termo)) {
                    $q->where('users.cpf', Cpf::normalizar($digitos));
                } else {
                    $q->where('users.nome', 'like', '%'.addcslashes($termo, '%_\\').'%');
                }
            })
            ->when($this->setor !== '', fn (Builder $q) => $q->where('users.setor_id', (int) $this->setor))
            ->when($this->cargo !== '', fn (Builder $q) => $q->where('users.cargo_id', (int) $this->cargo))
            ->when($this->situacao === 'ativos', fn (Builder $q) => $q->where('users.ativo', true))
            ->when($this->situacao === 'inativos', fn (Builder $q) => $q->where('users.ativo', false))
            ->when($this->faixa === 'negativos', fn (Builder $q) => $q->whereRaw("{$atual} < 0"))
            ->when($this->faixa === 'zerados', fn (Builder $q) => $q->whereRaw("{$atual} = 0"))
            ->when($this->faixa === 'positivos', fn (Builder $q) => $q->whereRaw("{$atual} > 0"))
            ->when(preg_match('/^-?\d{1,7}$/', trim($this->minimo)), fn (Builder $q) => $q->whereRaw("{$atual} >= ?", [(int) $this->minimo]))
            ->when(preg_match('/^-?\d{1,7}$/', trim($this->maximo)), fn (Builder $q) => $q->whereRaw("{$atual} <= ?", [(int) $this->maximo]))
            ->orderBy($campo === 'nome' ? 'users.nome' : $campo, $this->direcao === 'desc' ? 'desc' : 'asc')
            ->orderBy('users.nome');
    }
}
