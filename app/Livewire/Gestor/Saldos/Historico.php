<?php

namespace App\Livewire\Gestor\Saldos;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Acao;
use App\Models\Movimentacao;
use App\Models\User;
use App\Services\ExportacaoXlsx;
use App\Services\Movimentacoes;
use App\Services\Saldo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Histórico completo de um colaborador (extrato) com filtros e estorno.
 */
class Historico extends Component
{
    use ExigeAdmin, WithPagination;

    #[Locked]
    public int $userId;

    public string $inicio = '';

    public string $fim = '';

    /** todos | entradas | saidas */
    public string $tipo = 'todos';

    public string $acaoId = '';

    /** '' | 'sistema' | id do autor */
    public string $autor = '';

    #[Locked]
    public ?int $estornandoId = null;

    public string $motivoEstorno = '';

    public function mount(User $user): void
    {
        $this->userId = $user->id;
    }

    public function updated(string $propriedade): void
    {
        if (in_array($propriedade, ['inicio', 'fim', 'tipo', 'acaoId', 'autor'], true)) {
            $this->resetPage();
        }
    }

    public function abrirEstorno(int $movimentacaoId): void
    {
        // Só movimentações deste colaborador; qualquer outro id → 404.
        $mov = Movimentacao::where('user_id', $this->userId)->find($movimentacaoId) ?? abort(404);
        $this->estornandoId = $mov->id;
        $this->motivoEstorno = '';
        $this->erro = null;
    }

    public function cancelarEstorno(): void
    {
        $this->reset('estornandoId', 'motivoEstorno');
    }

    public function estornar(Movimentacoes $servico): void
    {
        if ($this->estornandoId === null) {
            return;
        }

        $mov = Movimentacao::where('user_id', $this->userId)->find($this->estornandoId) ?? abort(404);

        if ($this->executar(fn () => $servico->estornar($mov, $this->motivoEstorno, Auth::user()), 'Estorno lançado. O saldo foi corrigido.')) {
            $this->cancelarEstorno();
        }
    }

    public function exportar(ExportacaoXlsx $exportacao): StreamedResponse
    {
        $user = User::findOrFail($this->userId);

        $linhas = $this->consulta()->with('autor', 'original')->lazy()->map(fn (Movimentacao $m) => [
            $m->created_at->format('d/m/Y H:i'),
            $m->descricao,
            $m->valor,
            $m->autor?->nome ?? 'Sistema',
            $m->observacao,
            $m->lote_id,
            $m->original ? 'Estorno da movimentação de '.$m->original->created_at->format('d/m/Y H:i') : null,
        ]);

        return $exportacao->baixar(
            'historico-'.$user->id.'-'.now()->format('Y-m-d-His').'.xlsx',
            'Histórico',
            ['Data e hora', 'Descrição', 'Moedas', 'Autor', 'Observação', 'Lote', 'Estorno'],
            $linhas,
            ['colaborador_id' => $user->id, 'inicio' => $this->inicio ?: null, 'fim' => $this->fim ?: null,
                'tipo' => $this->tipo, 'acao_id' => $this->acaoId ?: null, 'autor' => $this->autor ?: null],
        );
    }

    public function render(Saldo $saldo): View
    {
        $user = User::with('cargo', 'setor')->findOrFail($this->userId);

        $autores = User::whereIn('id', Movimentacao::where('user_id', $user->id)->whereNotNull('autor_id')->distinct()->pluck('autor_id'))
            ->orderBy('nome')->get(['id', 'nome']);

        return view('livewire.gestor.saldos.historico', [
            'user' => $user,
            'resumo' => $saldo->de($user),
            'movimentacoes' => $this->consulta()->with('autor', 'acao', 'estorno.autor', 'original')->paginate(30),
            'acoes' => Acao::orderBy('nome')->get(['id', 'nome']),
            'autores' => $autores,
            'eVoce' => $user->id === Auth::id(),
        ]);
    }

    /** @return Builder<Movimentacao> */
    private function consulta(): Builder
    {
        return Movimentacao::where('user_id', $this->userId)
            ->when($this->inicio !== '', fn (Builder $q) => $q->where('created_at', '>=', $this->inicio.' 00:00:00'))
            ->when($this->fim !== '', fn (Builder $q) => $q->where('created_at', '<=', $this->fim.' 23:59:59'))
            ->when($this->tipo === 'entradas', fn (Builder $q) => $q->where('valor', '>', 0))
            ->when($this->tipo === 'saidas', fn (Builder $q) => $q->where('valor', '<', 0))
            ->when(ctype_digit($this->acaoId), fn (Builder $q) => $q->where('acao_id', (int) $this->acaoId))
            ->when($this->autor === 'sistema', fn (Builder $q) => $q->whereNull('autor_id'))
            ->when(ctype_digit($this->autor), fn (Builder $q) => $q->where('autor_id', (int) $this->autor))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
