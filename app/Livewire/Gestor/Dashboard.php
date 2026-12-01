<?php

namespace App\Livewire\Gestor;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Resgate;
use App\Models\User;
use App\Services\Orcamento;
use App\Services\Resgates;
use App\Services\Status;
use App\Support\Datas;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Dashboard do Gestor Moedas (ESCOPO seção 4).
 */
class Dashboard extends Component
{
    use ExigeAdmin;

    public function render(Resgates $resgates, Orcamento $orcamento, Status $status): View
    {
        $hoje = now();
        $ano = (int) $hoje->format('Y');
        $mes = (int) $hoje->format('n');

        $fila = $resgates->fila();
        $ativos = User::ativos()->with('setor')->get(['id', 'nome', 'data_nascimento', 'data_admissao', 'setor_id']);

        $aniversariantes = $ativos
            ->filter(fn (User $u) => (int) $u->data_nascimento->format('n') === $mes)
            ->map(fn (User $u) => ['user' => $u, 'dia' => (int) Datas::aniversarioNoAno($u->data_nascimento, $ano)->format('j')])
            ->sortBy(fn ($i) => sprintf('%02d %s', $i['dia'], $i['user']->nome))
            ->values();

        $tempoDeEmpresa = $ativos
            ->filter(fn (User $u) => (int) $u->data_admissao->format('n') === $mes && $ano - (int) $u->data_admissao->format('Y') >= 1)
            ->map(fn (User $u) => [
                'user' => $u,
                'dia' => (int) Datas::aniversarioNoAno($u->data_admissao, $ano)->format('j'),
                'anos' => $ano - (int) $u->data_admissao->format('Y'),
            ])
            ->sortBy(fn ($i) => sprintf('%02d %s', $i['dia'], $i['user']->nome))
            ->values();

        $valor = $orcamento->valor($ano, $mes);
        $usado = $orcamento->usado($ano, $mes);

        return view('livewire.gestor.dashboard', [
            'pendentes' => $fila->where('cabe', true)->count(),
            'aguardando' => $fila->where('cabe', false)->count(),
            'emEntrega' => Resgate::where('status', Resgate::APROVADO)->count(),
            'orcamento' => ['valor' => $valor, 'usado' => $usado, 'disponivel' => $valor - $usado,
                'percentual' => $valor > 0 ? min(100, intdiv($usado * 100, $valor)) : 0],
            'mesAtual' => $hoje->translatedFormat('F \\d\\e Y'),
            'aniversariantes' => $aniversariantes,
            'tempoDeEmpresa' => $tempoDeEmpresa,
            'ativos' => $ativos->count(),
            'inativos' => User::where('ativo', false)->count(),
            'alertaStatus' => $status->temAlerta(),
        ]);
    }
}
