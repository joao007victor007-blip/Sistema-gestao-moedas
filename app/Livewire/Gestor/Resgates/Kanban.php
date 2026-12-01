<?php

namespace App\Livewire\Gestor\Resgates;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Fornecedor;
use App\Models\Resgate;
use App\Models\ResgateEtapa;
use App\Models\Setor;
use App\Services\Orcamento;
use App\Services\Resgates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Kanban dos resgates (ESCOPO seção 4). Colunas fixas; a etapa de entrega
 * aparece dentro do card. As regras ficam no serviço Resgates.
 */
class Kanban extends Component
{
    use ExigeAdmin;

    public const DIAS_RECENTES = 30;

    // Filtros
    public string $setor = '';

    public string $fornecedor = '';

    public string $inicio = '';

    public string $fim = '';

    public bool $mostrarTodos = false;

    // Resgate aberto
    #[Locked]
    public ?int $abertoId = null;

    public string $motivoReprovacao = '';

    public string $comentario = '';

    public bool $comentarioInterno = false;

    public string $comentarioEtapaId = '';

    public string $novaEtapa = '';

    #[Locked]
    public ?int $renomeandoEtapaId = null;

    public string $nomeEtapa = '';

    public string $motivoCancelamento = '';

    /** '' | 'sim' | 'nao' — a compra já foi feita? */
    public string $compraRealizada = '';

    public function abrir(int $id): void
    {
        $this->abertoId = Resgate::findOrFail($id)->id;
        $this->reset('motivoReprovacao', 'comentario', 'comentarioInterno', 'comentarioEtapaId', 'novaEtapa', 'renomeandoEtapaId', 'nomeEtapa', 'motivoCancelamento', 'compraRealizada');
        $this->erro = null;
    }

    public function fechar(): void
    {
        $this->abertoId = null;
    }

    public function aprovar(Resgates $servico): void
    {
        $this->executar(fn () => $servico->aprovar($this->aberto(), Auth::user()), 'Pedido aprovado. O débito foi lançado e o orçamento consumido.');
    }

    public function reprovar(Resgates $servico): void
    {
        if ($this->executar(fn () => $servico->reprovar($this->aberto(), Auth::user(), $this->motivoReprovacao), 'Pedido reprovado. A reserva foi liberada.')) {
            $this->motivoReprovacao = '';
        }
    }

    public function concluirEtapa(int $etapaId, Resgates $servico): void
    {
        $this->executar(fn () => $servico->concluirEtapa($this->aberto(), $this->etapa($etapaId), Auth::user()), 'Etapa concluída.');
    }

    public function desfazerEtapa(int $etapaId, Resgates $servico): void
    {
        $this->executar(fn () => $servico->desfazerEtapa($this->aberto(), $this->etapa($etapaId), Auth::user()), 'Etapa desfeita.');
    }

    public function cancelarAprovado(Resgates $servico): void
    {
        $compra = match ($this->compraRealizada) {
            'sim' => true,
            'nao' => false,
            default => null,
        };

        if ($this->executar(fn () => $servico->cancelarAprovado($this->aberto(), Auth::user(), $this->motivoCancelamento, $compra), 'Pedido cancelado. As moedas voltaram para o colaborador.')) {
            $this->reset('motivoCancelamento', 'compraRealizada');
        }
    }

    public function pularEtapa(int $etapaId, Resgates $servico): void
    {
        $this->executar(fn () => $servico->pularEtapa($this->aberto(), $this->etapa($etapaId), Auth::user()), 'Etapa pulada.');
    }

    public function incluirEtapa(Resgates $servico): void
    {
        if ($this->executar(fn () => $servico->incluirEtapa($this->aberto(), $this->novaEtapa, Auth::user()), 'Etapa incluída neste pedido.')) {
            $this->novaEtapa = '';
        }
    }

    public function editarEtapa(int $etapaId): void
    {
        $etapa = $this->etapa($etapaId);
        $this->renomeandoEtapaId = $etapa->id;
        $this->nomeEtapa = $etapa->nome;
    }

    public function renomearEtapa(Resgates $servico): void
    {
        if ($this->renomeandoEtapaId === null) {
            return;
        }

        if ($this->executar(fn () => $servico->renomearEtapa($this->aberto(), $this->etapa($this->renomeandoEtapaId), $this->nomeEtapa, Auth::user()), 'Etapa renomeada.')) {
            $this->reset('renomeandoEtapaId', 'nomeEtapa');
        }
    }

    public function comentar(Resgates $servico): void
    {
        $etapaId = ctype_digit($this->comentarioEtapaId) ? (int) $this->comentarioEtapaId : null;

        if ($this->executar(fn () => $servico->comentar($this->aberto(), Auth::user(), $this->comentario, $this->comentarioInterno, $etapaId), $this->comentarioInterno ? 'Nota interna registrada.' : 'Comentário enviado ao colaborador.')) {
            $this->reset('comentario', 'comentarioInterno', 'comentarioEtapaId');
        }
    }

    public function render(Resgates $servico, Orcamento $orcamento): View
    {
        $ano = (int) now()->format('Y');
        $mes = (int) now()->format('n');

        $fila = $servico->fila()->filter(fn (array $item) => $this->passaFiltros($item['resgate']));

        $aberto = $this->abertoId
            ? Resgate::with(['user.setor', 'user.cargo', 'produto.fornecedor', 'etapas.concluidaPor', 'comentarios.autor', 'comentarios.etapa', 'aprovador', 'reprovador'])->find($this->abertoId)
            : null;

        return view('livewire.gestor.resgates.kanban', [
            'orcamentoMes' => ['valor' => $orcamento->valor($ano, $mes), 'usado' => $orcamento->usado($ano, $mes), 'disponivel' => $orcamento->disponivel($ano, $mes)],
            'mesAtual' => sprintf('%02d/%d', $mes, $ano),
            'pendentes' => $fila->where('cabe', true)->values(),
            'aguardando' => $fila->where('cabe', false)->values(),
            'emEntrega' => $this->consulta([Resgate::APROVADO])->orderBy('aprovado_em')->get(),
            'entregues' => $this->consulta([Resgate::ENTREGUE], 'entregue_em')->orderByDesc('entregue_em')->get(),
            'encerrados' => $this->consulta([Resgate::REPROVADO, Resgate::CANCELADO], 'updated_at')->orderByDesc('updated_at')->get(),
            'aberto' => $aberto,
            'filaDoAberto' => $aberto ? $fila->firstWhere(fn ($i) => $i['resgate']->id === $aberto->id) : null,
            'eMeu' => $aberto && $aberto->user_id === Auth::id(),
            'setores' => Setor::orderBy('nome')->get(['id', 'nome']),
            'fornecedores' => Fornecedor::orderBy('nome')->get(['id', 'nome']),
        ]);
    }

    /** @param array<int, string> $status */
    private function consulta(array $status, ?string $campoRecentes = null): Builder
    {
        return Resgate::with('user.setor', 'produto.fornecedor', 'etapas')
            ->whereIn('status', $status)
            ->when($this->setor !== '', fn (Builder $q) => $q->whereHas('user', fn ($u) => $u->where('setor_id', (int) $this->setor)))
            ->when($this->fornecedor !== '', fn (Builder $q) => $q->whereHas('produto', fn ($p) => $p->where('fornecedor_id', (int) $this->fornecedor)))
            ->when($this->inicio !== '', fn (Builder $q) => $q->where('solicitado_em', '>=', $this->inicio.' 00:00:00'))
            ->when($this->fim !== '', fn (Builder $q) => $q->where('solicitado_em', '<=', $this->fim.' 23:59:59'))
            ->when($campoRecentes && ! $this->mostrarTodos && $this->inicio === '' && $this->fim === '',
                fn (Builder $q) => $q->where($campoRecentes, '>=', now()->subDays(self::DIAS_RECENTES)));
    }

    private function passaFiltros(Resgate $r): bool
    {
        return ($this->setor === '' || (int) $r->user->setor_id === (int) $this->setor)
            && ($this->fornecedor === '' || (int) $r->produto->fornecedor_id === (int) $this->fornecedor)
            && ($this->inicio === '' || $r->solicitado_em->toDateString() >= $this->inicio)
            && ($this->fim === '' || $r->solicitado_em->toDateString() <= $this->fim);
    }

    private function aberto(): Resgate
    {
        abort_if($this->abertoId === null, 404);

        return Resgate::findOrFail($this->abertoId);
    }

    private function etapa(int $id): ResgateEtapa
    {
        return ResgateEtapa::where('resgate_id', $this->abertoId)->find($id) ?? abort(404);
    }
}
