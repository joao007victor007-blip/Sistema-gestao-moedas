<?php

namespace App\Livewire\Colaborador;

use App\Models\Aviso;
use App\Models\Movimentacao;
use App\Models\Parceiro;
use App\Services\Saldo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Início do Moedas Horizonte: saldo, avisos novos, nossos parceiros e extrato.
 * Só os dados de quem está logado (S-30, S-56).
 */
class Inicio extends Component
{
    public const POR_PAGINA = 20;

    public const PERIODOS = ['mes' => 'Este mês', '3meses' => 'Últimos 3 meses', '12meses' => 'Últimos 12 meses', 'tudo' => 'Tudo'];

    public const TIPOS = ['todos' => 'Entradas e saídas', 'entradas' => 'Só entradas', 'saidas' => 'Só saídas'];

    public const PARCEIROS_NO_INICIO = 3;

    public string $periodo = '3meses';

    public string $tipo = 'todos';

    public int $quantidade = self::POR_PAGINA;

    public function updated(string $propriedade): void
    {
        // Valores vindos do navegador: só os conhecidos.
        if (! array_key_exists($this->periodo, self::PERIODOS)) {
            $this->periodo = '3meses';
        }
        if (! array_key_exists($this->tipo, self::TIPOS)) {
            $this->tipo = 'todos';
        }
        if (in_array($propriedade, ['periodo', 'tipo'], true)) {
            $this->quantidade = self::POR_PAGINA;
        }
    }

    public function verMais(): void
    {
        $this->quantidade += self::POR_PAGINA;
    }

    public function render(Saldo $saldo): View
    {
        $user = Auth::user();

        $doPeriodo = Movimentacao::where('user_id', $user->id)
            ->when($this->periodo === 'mes', fn (Builder $q) => $q->where('created_at', '>=', now()->startOfMonth()))
            ->when($this->periodo === '3meses', fn (Builder $q) => $q->where('created_at', '>=', now()->subMonths(3)->startOfDay()))
            ->when($this->periodo === '12meses', fn (Builder $q) => $q->where('created_at', '>=', now()->subMonths(12)->startOfDay()));

        $consulta = (clone $doPeriodo)
            ->when($this->tipo === 'entradas', fn (Builder $q) => $q->where('valor', '>', 0))
            ->when($this->tipo === 'saidas', fn (Builder $q) => $q->where('valor', '<', 0))
            ->orderByDesc('created_at')->orderByDesc('id');

        $total = (clone $consulta)->count();

        return view('livewire.colaborador.inicio', [
            'user' => $user,
            'resumo' => $saldo->de($user),
            'avisosNovos' => Aviso::where('user_id', $user->id)->naoLidos()->latest('id')->limit(3)->get(),
            'parceiros' => Parceiro::ativos()->latest('created_at')->latest('id')->limit(self::PARCEIROS_NO_INICIO)->get(),
            'totalParceiros' => Parceiro::ativos()->count(),
            'extrato' => $consulta->limit($this->quantidade)->get(),
            'temMais' => $total > $this->quantidade,
            'entradasPeriodo' => (int) (clone $doPeriodo)->where('valor', '>', 0)->sum('valor'),
            'saidasPeriodo' => (int) abs((clone $doPeriodo)->where('valor', '<', 0)->sum('valor')),
            'periodos' => self::PERIODOS,
            'tipos' => self::TIPOS,
        ]);
    }
}
