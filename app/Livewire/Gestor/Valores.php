<?php

namespace App\Livewire\Gestor;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Acao;
use App\Models\Configuracao;
use App\Models\FaixaTempoEmpresa;
use App\Services\Valores as ServicoValores;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Tela "Valores": tabela de ações, faixas de Tempo de empresa e
 * interruptores dos créditos automáticos (ESCOPO 2.4).
 */
class Valores extends Component
{
    use ExigeAdmin;

    // Nova ação
    public string $novaNome = '';

    public string $novoTipo = Acao::CREDITO;

    public string $novoValor = '';

    // Edição de ação
    #[Locked]
    public ?int $editandoAcaoId = null;

    public string $editNome = '';

    public string $editValor = '';

    // Nova faixa
    public string $faixaAnos = '';

    public string $faixaValor = '';

    // Edição de faixa
    #[Locked]
    public ?int $editandoFaixaId = null;

    public string $editFaixaAnos = '';

    public string $editFaixaValor = '';

    public function criarAcao(ServicoValores $servico): void
    {
        $ok = $this->executar(
            fn () => $servico->criarAcao($this->novaNome, $this->novoTipo, $this->inteiro($this->novoValor)),
            'Ação criada.',
        );

        if ($ok) {
            $this->reset('novaNome', 'novoValor', 'novoTipo');
        }
    }

    public function editarAcao(int $id): void
    {
        $acao = Acao::findOrFail($id);
        $this->editandoAcaoId = $acao->id;
        $this->editNome = $acao->nome;
        $this->editValor = (string) $acao->valor;
    }

    public function salvarAcao(ServicoValores $servico): void
    {
        if ($this->editandoAcaoId === null) {
            return;
        }

        $acao = Acao::findOrFail($this->editandoAcaoId);

        if ($this->executar(fn () => $servico->atualizarAcao($acao, $this->editNome, $this->inteiro($this->editValor)), 'Ação alterada. O novo valor vale daqui em diante.')) {
            $this->cancelarAcao();
        }
    }

    public function cancelarAcao(): void
    {
        $this->reset('editandoAcaoId', 'editNome', 'editValor');
    }

    public function alternarAtiva(int $id, ServicoValores $servico): void
    {
        $acao = Acao::findOrFail($id);
        $this->executar(fn () => $servico->definirAtiva($acao, ! $acao->ativa), $acao->ativa ? 'Ação inativada.' : 'Ação ativada.');
    }

    public function excluirAcao(int $id, ServicoValores $servico): void
    {
        $acao = Acao::findOrFail($id);
        $this->executar(fn () => $servico->excluirAcao($acao), 'Ação excluída.');
    }

    public function criarFaixa(ServicoValores $servico): void
    {
        $ok = $this->executar(
            fn () => $servico->salvarFaixa($this->inteiro($this->faixaAnos), $this->inteiro($this->faixaValor)),
            'Faixa criada.',
        );

        if ($ok) {
            $this->reset('faixaAnos', 'faixaValor');
        }
    }

    public function editarFaixa(int $id): void
    {
        $faixa = FaixaTempoEmpresa::findOrFail($id);
        $this->editandoFaixaId = $faixa->id;
        $this->editFaixaAnos = (string) $faixa->anos_minimos;
        $this->editFaixaValor = (string) $faixa->valor;
    }

    public function salvarFaixa(ServicoValores $servico): void
    {
        if ($this->editandoFaixaId === null) {
            return;
        }

        $faixa = FaixaTempoEmpresa::findOrFail($this->editandoFaixaId);

        if ($this->executar(fn () => $servico->salvarFaixa($this->inteiro($this->editFaixaAnos), $this->inteiro($this->editFaixaValor), $faixa), 'Faixa alterada.')) {
            $this->cancelarFaixa();
        }
    }

    public function cancelarFaixa(): void
    {
        $this->reset('editandoFaixaId', 'editFaixaAnos', 'editFaixaValor');
    }

    public function excluirFaixa(int $id, ServicoValores $servico): void
    {
        $faixa = FaixaTempoEmpresa::findOrFail($id);
        $this->executar(fn () => $servico->excluirFaixa($faixa), 'Faixa excluída.');
    }

    public function alternarAutomacao(string $chave, ServicoValores $servico): void
    {
        $ligada = Configuracao::ligada($chave);
        $this->executar(fn () => $servico->definirAutomacao($chave, ! $ligada), $ligada ? 'Crédito automático desligado.' : 'Crédito automático ligado.');
    }

    public function render(): View
    {
        return view('livewire.gestor.valores', [
            'acoes' => Acao::withExists('movimentacoes as usada')
                ->orderByRaw('chave_sistema IS NULL')
                ->orderBy('nome')
                ->get(),
            'faixas' => FaixaTempoEmpresa::orderBy('anos_minimos')->get(),
            'automacoes' => [
                Configuracao::CREDITO_ANIVERSARIO => ['Aniversário', Configuracao::ligada(Configuracao::CREDITO_ANIVERSARIO)],
                Configuracao::CREDITO_TEMPO_EMPRESA => ['Tempo de empresa', Configuracao::ligada(Configuracao::CREDITO_TEMPO_EMPRESA)],
            ],
        ]);
    }

    /** Texto digitado → inteiro (vazio ou inválido vira 0, recusado pelo serviço). */
    private function inteiro(string $valor): int
    {
        $valor = trim($valor);

        return preg_match('/^\d{1,9}$/', $valor) ? (int) $valor : 0;
    }
}
