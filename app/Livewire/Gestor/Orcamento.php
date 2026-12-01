<?php

namespace App\Livewire\Gestor;

use App\Livewire\Concerns\ExigeAdmin;
use App\Services\Orcamento as ServicoOrcamento;
use App\Support\Dinheiro;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Tela "Orçamento": valor em R$ de cada mês do ano, com usado, disponível e
 * o total do ano. Navegação entre anos.
 */
class Orcamento extends Component
{
    use ExigeAdmin;

    public const ANO_MINIMO = 2025;

    public const ANO_MAXIMO = 2100;

    public int $ano;

    /** @var array<int, string> valor digitado de cada mês (1..12) */
    public array $valores = [];

    public function mount(ServicoOrcamento $servico): void
    {
        $this->ano = (int) now()->format('Y');
        $this->carregar($servico);
    }

    public function anoAnterior(ServicoOrcamento $servico): void
    {
        $this->irPara($this->ano - 1, $servico);
    }

    public function proximoAno(ServicoOrcamento $servico): void
    {
        $this->irPara($this->ano + 1, $servico);
    }

    public function salvar(int $mes, ServicoOrcamento $servico): void
    {
        abort_unless($mes >= 1 && $mes <= 12, 404);

        $ok = $this->executar(
            fn () => $servico->definir($this->ano, $mes, (string) ($this->valores[$mes] ?? '')),
            sprintf('Orçamento de %s/%d salvo.', $this->nomeMes($mes), $this->ano),
        );

        if ($ok) {
            $this->carregar($servico);
        }
    }

    public function render(ServicoOrcamento $servico): View
    {
        return view('livewire.gestor.orcamento', [
            'resumo' => $servico->doAno($this->ano),
            'nomes' => array_combine(range(1, 12), array_map(fn ($m) => $this->nomeMes($m), range(1, 12))),
            'mesAtual' => (int) now()->format('Y') === $this->ano ? (int) now()->format('n') : null,
            'podeVoltar' => $this->ano > self::ANO_MINIMO,
            'podeAvancar' => $this->ano < self::ANO_MAXIMO,
        ]);
    }

    private function irPara(int $ano, ServicoOrcamento $servico): void
    {
        $this->ano = max(self::ANO_MINIMO, min(self::ANO_MAXIMO, $ano));
        $this->aviso = null;
        $this->erro = null;
        $this->carregar($servico);
    }

    private function carregar(ServicoOrcamento $servico): void
    {
        $meses = $servico->doAno($this->ano)['meses'];
        $this->valores = array_map(fn ($m) => Dinheiro::paraCampo($m['valor']), $meses);
    }

    private function nomeMes(int $mes): string
    {
        return ['', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'][$mes];
    }
}
