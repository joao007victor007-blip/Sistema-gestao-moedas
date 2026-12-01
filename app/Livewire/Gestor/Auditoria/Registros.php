<?php

namespace App\Livewire\Gestor\Auditoria;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\ExportacaoXlsx;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Auditoria somente leitura (S-62): filtros, detalhe com antes/depois e
 * exportação. O CPF já é gravado mascarado (Auditoria::registrar).
 */
class Registros extends Component
{
    use ExigeAdmin, WithPagination;

    public string $inicio = '';

    public string $fim = '';

    /** '' | 'sistema' | id do autor */
    public string $autor = '';

    public string $acao = '';

    public string $entidade = '';

    #[Locked]
    public ?int $abertoId = null;

    public function updated(string $propriedade): void
    {
        if (in_array($propriedade, ['inicio', 'fim', 'autor', 'acao', 'entidade'], true)) {
            $this->resetPage();
        }
    }

    public function abrir(int $id): void
    {
        $this->abertoId = RegistroAuditoria::findOrFail($id)->id;
    }

    public function fechar(): void
    {
        $this->abertoId = null;
    }

    public function exportar(ExportacaoXlsx $exportacao): StreamedResponse
    {
        $linhas = $this->consulta()->with('autor')->lazy()->map(fn (RegistroAuditoria $r) => [
            $r->created_at->format('d/m/Y H:i:s'),
            $r->autor?->nome ?? 'Sistema',
            $r->acao,
            $r->entidade,
            $r->entidade_id,
            $r->antes ? json_encode($r->antes, JSON_UNESCAPED_UNICODE) : null,
            $r->depois ? json_encode($r->depois, JSON_UNESCAPED_UNICODE) : null,
            $r->ip,
        ]);

        return $exportacao->baixar(
            'auditoria-'.now()->format('Y-m-d-His').'.xlsx',
            'Auditoria',
            ['Data e hora', 'Autor', 'Ação', 'Entidade', 'ID', 'Antes', 'Depois', 'IP'],
            $linhas,
            ['inicio' => $this->inicio ?: null, 'fim' => $this->fim ?: null, 'autor' => $this->autor ?: null,
                'acao' => $this->acao ?: null, 'entidade' => $this->entidade ?: null],
        );
    }

    public function render(): View
    {
        return view('livewire.gestor.auditoria.registros', [
            'registros' => $this->consulta()->with('autor')->paginate(30),
            'aberto' => $this->abertoId ? RegistroAuditoria::with('autor')->find($this->abertoId) : null,
            'autores' => User::whereIn('id', RegistroAuditoria::query()->whereNotNull('user_id')->distinct()->pluck('user_id'))->orderBy('nome')->get(['id', 'nome']),
            'acoes' => RegistroAuditoria::query()->distinct()->orderBy('acao')->pluck('acao'),
            'entidades' => RegistroAuditoria::query()->whereNotNull('entidade')->distinct()->orderBy('entidade')->pluck('entidade'),
        ]);
    }

    /** @return Builder<RegistroAuditoria> */
    private function consulta(): Builder
    {
        return RegistroAuditoria::query()
            ->when($this->inicio !== '', fn (Builder $q) => $q->where('created_at', '>=', $this->inicio.' 00:00:00'))
            ->when($this->fim !== '', fn (Builder $q) => $q->where('created_at', '<=', $this->fim.' 23:59:59'))
            ->when($this->autor === 'sistema', fn (Builder $q) => $q->whereNull('user_id'))
            ->when(ctype_digit($this->autor), fn (Builder $q) => $q->where('user_id', (int) $this->autor))
            ->when($this->acao !== '', fn (Builder $q) => $q->where('acao', $this->acao))
            ->when($this->entidade !== '', fn (Builder $q) => $q->where('entidade', $this->entidade))
            ->orderByDesc('created_at')->orderByDesc('id');
    }
}
