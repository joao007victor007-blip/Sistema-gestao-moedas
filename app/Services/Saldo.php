<?php

namespace App\Services;

use App\Models\Resgate;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saldo SEMPRE calculado pela soma das movimentações (S-36). Não existe coluna de saldo.
 *
 * Regra dos estornos (ESCOPO 2.1): a movimentação estornada e o seu estorno
 * formam um par que não entra no acumulado nem no usado (mas entra no atual,
 * onde os dois se anulam).
 *
 * Reservado: soma do preço em moedas dos pedidos pendentes (ainda não aprovados).
 * Disponível para trocar = atual − reservado.
 */
class Saldo
{
    /**
     * Colaboradores com os números de saldo como colunas (saldo_atual,
     * saldo_acumulado, saldo_usado, saldo_reservado, saldo_disponivel), para
     * listar, filtrar e ordenar na tela Saldos numa consulta só.
     *
     * @return Builder<User>
     */
    public function consultaColaboradores(): Builder
    {
        $somas = DB::table('movimentacoes as m')
            ->leftJoin('movimentacoes as e', 'e.estorno_de_id', '=', 'm.id')
            ->groupBy('m.user_id')
            ->select('m.user_id')
            ->selectRaw('SUM(m.valor) AS atual')
            ->selectRaw('SUM(CASE WHEN m.valor > 0 AND m.estorno_de_id IS NULL AND e.id IS NULL THEN m.valor ELSE 0 END) AS acumulado')
            ->selectRaw('SUM(CASE WHEN m.valor < 0 AND m.estorno_de_id IS NULL AND e.id IS NULL THEN -m.valor ELSE 0 END) AS usado');

        return User::query()
            ->leftJoinSub($somas, 's', 's.user_id', '=', 'users.id')
            ->leftJoinSub($this->consultaReservado(), 'r', 'r.user_id', '=', 'users.id')
            ->select('users.*')
            ->selectRaw('CAST(COALESCE(s.atual, 0) AS SIGNED) AS saldo_atual')
            ->selectRaw('CAST(COALESCE(s.acumulado, 0) AS SIGNED) AS saldo_acumulado')
            ->selectRaw('CAST(COALESCE(s.usado, 0) AS SIGNED) AS saldo_usado')
            ->selectRaw('CAST(COALESCE(r.reservado, 0) AS SIGNED) AS saldo_reservado')
            ->selectRaw('CAST(COALESCE(s.atual, 0) AS SIGNED) - CAST(COALESCE(r.reservado, 0) AS SIGNED) AS saldo_disponivel');
    }

    /** Expressão SQL do saldo atual, para filtros (WHERE não aceita o apelido). */
    public const EXPRESSAO_ATUAL = 'COALESCE(s.atual, 0)';

    public function de(User|int $user): ResumoSaldo
    {
        $id = $user instanceof User ? $user->getKey() : $user;

        return $this->deVarios([$id])->get($id, new ResumoSaldo);
    }

    /**
     * Consultas agregadas para vários colaboradores (sem N+1): uma para as
     * movimentações e uma para os pedidos pendentes.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, ResumoSaldo> chaveada pelo id do usuário
     */
    public function deVarios(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $linhas = DB::table('movimentacoes as m')
            ->leftJoin('movimentacoes as e', 'e.estorno_de_id', '=', 'm.id')
            ->whereIn('m.user_id', $ids)
            ->groupBy('m.user_id')
            ->select('m.user_id')
            ->selectRaw('COALESCE(SUM(m.valor), 0) AS atual')
            ->selectRaw('COALESCE(SUM(CASE WHEN m.valor > 0 AND m.estorno_de_id IS NULL AND e.id IS NULL THEN m.valor ELSE 0 END), 0) AS acumulado')
            ->selectRaw('COALESCE(SUM(CASE WHEN m.valor < 0 AND m.estorno_de_id IS NULL AND e.id IS NULL THEN -m.valor ELSE 0 END), 0) AS usado')
            ->get()
            ->keyBy('user_id');

        $reservados = $this->consultaReservado()->whereIn('user_id', $ids)->pluck('reservado', 'user_id');

        return collect($ids)->mapWithKeys(fn ($id) => [$id => new ResumoSaldo(
            acumulado: (int) ($linhas[$id]->acumulado ?? 0),
            usado: (int) ($linhas[$id]->usado ?? 0),
            reservado: (int) ($reservados[$id] ?? 0),
            atual: (int) ($linhas[$id]->atual ?? 0),
        )]);
    }

    private function consultaReservado(): \Illuminate\Database\Query\Builder
    {
        return DB::table('resgates')
            ->where('status', Resgate::PENDENTE)
            ->groupBy('user_id')
            ->select('user_id')
            ->selectRaw('SUM(preco_moedas) AS reservado');
    }
}
