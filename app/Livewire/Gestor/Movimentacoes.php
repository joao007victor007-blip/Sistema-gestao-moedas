<?php

namespace App\Livewire\Gestor;

use App\Exceptions\RegraDeNegocio;
use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Acao;
use App\Models\Setor;
use App\Models\User;
use App\Services\Movimentacoes as ServicoMovimentacoes;
use App\Services\Saldo;
use App\Support\Cpf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Tela "Movimentações": lançar moedas para um colaborador ou em lote, com
 * prévia antes de confirmar (ESCOPO 2.5). As regras ficam no serviço.
 */
class Movimentacoes extends Component
{
    use ExigeAdmin;

    /** um | lote */
    public string $modo = 'um';

    public string $busca = '';

    #[Locked]
    public ?int $colaboradorId = null;

    /** selecionados | setor | todos */
    public string $criterio = 'selecionados';

    /** @var array<int, int> ids escolhidos no lote (conferidos de novo no servidor) */
    public array $selecionados = [];

    public string $setorId = '';

    /** id da ação ou "outro" */
    public string $acaoId = '';

    public string $outroTipo = 'credito';

    public string $outroValor = '';

    public string $outroMotivo = '';

    public string $observacao = '';

    public bool $emPrevia = false;

    public function updatedModo(): void
    {
        $this->reset('busca', 'colaboradorId', 'selecionados', 'setorId', 'emPrevia');
        $this->criterio = 'selecionados';
    }

    public function updated(string $propriedade): void
    {
        // Qualquer mudança no formulário volta da prévia para a edição.
        if (! in_array($propriedade, ['busca', 'emPrevia', 'modo'], true)) {
            $this->emPrevia = false;
        }
    }

    public function escolher(int $id): void
    {
        $user = $this->buscarDestinatario($id);

        if ($this->modo === 'um') {
            $this->colaboradorId = $user->id;
        } elseif (! in_array($user->id, $this->selecionados, true)) {
            $this->selecionados[] = $user->id;
        }

        $this->busca = '';
        $this->emPrevia = false;
    }

    public function remover(int $id): void
    {
        $this->selecionados = array_values(array_filter($this->selecionados, fn ($s) => (int) $s !== $id));
        $this->emPrevia = false;
    }

    public function trocarColaborador(): void
    {
        $this->colaboradorId = null;
        $this->emPrevia = false;
    }

    public function verPrevia(ServicoMovimentacoes $servico): void
    {
        $this->aviso = null;
        $this->erro = null;

        try {
            $servico->preparar($this->dadosLancamento());

            if ($this->modo === 'um' && $this->colaboradorId === null) {
                throw new RegraDeNegocio('Escolha o colaborador.');
            }
            if ($this->modo === 'lote' && $this->destinatarios($servico)['destinatarios']->isEmpty()) {
                throw new RegraDeNegocio('Nenhum colaborador ativo para receber este lote.');
            }
        } catch (RegraDeNegocio $e) {
            $this->erro = $e->getMessage();

            return;
        }

        $this->emPrevia = true;
    }

    public function confirmar(ServicoMovimentacoes $servico): void
    {
        $autor = Auth::user();

        if ($this->modo === 'um') {
            $ok = $this->executar(function () use ($servico, $autor) {
                $colaborador = User::findOrFail($this->colaboradorId);
                $servico->lancar($colaborador, $this->dadosLancamento(), $autor);
            }, 'Movimentação lançada.');
        } else {
            $resultado = null;
            $ok = $this->executar(function () use ($servico, $autor, &$resultado) {
                $resultado = $servico->lancarLote($this->criterio, $this->selecionados, $this->setorId ? (int) $this->setorId : null, $this->dadosLancamento(), $autor);
            }, 'Lote lançado.');
            if ($ok) {
                $this->aviso = "Lote lançado para {$resultado['quantidade']} colaborador(es).";
            }
        }

        if ($ok) {
            $this->reset('acaoId', 'outroValor', 'outroMotivo', 'observacao', 'emPrevia', 'selecionados', 'setorId');
            $this->outroTipo = 'credito';
            if ($this->modo === 'lote') {
                $this->colaboradorId = null;
            }
        } else {
            $this->emPrevia = false;
        }
    }

    public function render(Saldo $saldo, ServicoMovimentacoes $servico): View
    {
        $colaborador = $this->colaboradorId ? User::with('cargo', 'setor')->find($this->colaboradorId) : null;
        $acao = ctype_digit($this->acaoId) ? Acao::find((int) $this->acaoId) : null;

        $lote = null;
        if ($this->modo === 'lote' && ($this->emPrevia || $this->criterio !== 'selecionados' || $this->selecionados)) {
            try {
                $lote = $this->destinatarios($servico);
            } catch (RegraDeNegocio) {
                $lote = null;
            }
        }

        return view('livewire.gestor.movimentacoes', [
            'resultados' => $this->resultadosBusca(),
            'colaborador' => $colaborador,
            'saldoColaborador' => $colaborador ? $saldo->de($colaborador)->atual : null,
            'escolhidos' => User::whereIn('id', $this->selecionados)->orderBy('nome')->get(),
            'acoes' => Acao::ativas()->where(fn ($q) => $q->whereNull('chave_sistema')->orWhere('chave_sistema', '!=', Acao::TEMPO_EMPRESA))->orderBy('nome')->get(),
            'acao' => $acao,
            'valorPrevia' => $this->valorComSinal($acao),
            'setores' => Setor::orderBy('nome')->get(),
            'lote' => $lote,
        ]);
    }

    /** @return array<string, mixed> */
    private function dadosLancamento(): array
    {
        if ($this->acaoId !== '' && $this->acaoId !== 'outro') {
            return ['acao_id' => (int) $this->acaoId, 'observacao' => $this->observacao];
        }

        if ($this->acaoId === '') {
            throw new RegraDeNegocio('Escolha uma ação ou "Outro motivo".');
        }

        return [
            'tipo' => $this->outroTipo,
            'valor' => $this->outroValor,
            'motivo' => $this->outroMotivo,
            'observacao' => $this->observacao,
        ];
    }

    private function valorComSinal(?Acao $acao): ?int
    {
        if ($acao) {
            return $acao->valorComSinal();
        }
        if ($this->acaoId === 'outro' && ctype_digit(trim($this->outroValor))) {
            return $this->outroTipo === 'credito' ? (int) $this->outroValor : -(int) $this->outroValor;
        }

        return null;
    }

    private function destinatarios(ServicoMovimentacoes $servico): array
    {
        return $servico->destinatariosLote($this->criterio, $this->selecionados, $this->setorId ? (int) $this->setorId : null, Auth::user());
    }

    /** Busca por nome ou CPF completo, só ativos e nunca o próprio admin (S-31). */
    private function resultadosBusca(): Collection
    {
        $termo = trim($this->busca);
        if (mb_strlen($termo) < 2) {
            return collect();
        }

        $digitos = preg_replace('/\D/', '', $termo);

        return User::ativos()
            ->whereKeyNot(Auth::id())
            ->when(
                strlen($digitos) === 11 && preg_match('/^[\d.\-\s]+$/', $termo),
                fn ($q) => $q->where('cpf', Cpf::normalizar($digitos)),
                fn ($q) => $q->where('nome', 'like', '%'.addcslashes($termo, '%_\\').'%'),
            )
            ->with('cargo')
            ->orderBy('nome')
            ->limit(10)
            ->get();
    }

    private function buscarDestinatario(int $id): User
    {
        $user = User::ativos()->whereKeyNot(Auth::id())->find($id);
        abort_if($user === null, 404);

        return $user;
    }
}
