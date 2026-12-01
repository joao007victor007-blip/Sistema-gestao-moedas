<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocio;
use App\Models\Orcamento as ModeloOrcamento;
use App\Models\Resgate;
use App\Support\Dinheiro;
use Illuminate\Support\Facades\DB;

/**
 * Orçamento mensal em R$ (ESCOPO 2.6 item 4 e 8.1). Valores em centavos.
 *
 * - Mês sem cadastro = orçamento zero.
 * - Usado = soma do valor real dos resgates aprovados/entregues daquele mês de
 *   aprovação, mais os cancelados com compra já feita (etapa 05).
 * - O que sobra no mês não passa para o seguinte.
 */
class Orcamento
{
    public const MAX_CENTAVOS = 99999999; // R$ 999.999,99

    public function valor(int $ano, int $mes): int
    {
        $valor = ModeloOrcamento::where('ano', $ano)->where('mes', $mes)->value('valor');

        return $valor === null ? 0 : Dinheiro::centavosDoDecimal((string) $valor);
    }

    /**
     * Consumo do mês (ESCOPO 8.1): soma do valor real dos resgates com
     * orcamento_ano/mes daquele mês e status aprovado ou entregue, mais os
     * cancelados com compra já realizada. Em centavos.
     */
    public function usado(int $ano, int $mes): int
    {
        return (int) Resgate::where('orcamento_ano', $ano)
            ->where('orcamento_mes', $mes)
            ->where(fn ($q) => $q->whereIn('status', [Resgate::APROVADO, Resgate::ENTREGUE])
                ->orWhere(fn ($c) => $c->where('status', Resgate::CANCELADO)->where('compra_realizada', true)))
            ->sum(DB::raw('ROUND(valor_real * 100)'));
    }

    public function disponivel(int $ano, int $mes): int
    {
        return $this->valor($ano, $mes) - $this->usado($ano, $mes);
    }

    /**
     * Os 12 meses do ano com valor, usado e disponível, e o total do ano.
     *
     * @return array{meses: array<int, array{valor: int, usado: int, disponivel: int}>, total: array{valor: int, usado: int, disponivel: int}}
     */
    public function doAno(int $ano): array
    {
        $valores = ModeloOrcamento::where('ano', $ano)->pluck('valor', 'mes');
        $meses = [];
        $total = ['valor' => 0, 'usado' => 0, 'disponivel' => 0];

        for ($mes = 1; $mes <= 12; $mes++) {
            $valor = isset($valores[$mes]) ? Dinheiro::centavosDoDecimal((string) $valores[$mes]) : 0;
            $usado = $this->usado($ano, $mes);
            $meses[$mes] = ['valor' => $valor, 'usado' => $usado, 'disponivel' => $valor - $usado];

            $total['valor'] += $valor;
            $total['usado'] += $usado;
            $total['disponivel'] += $valor - $usado;
        }

        return ['meses' => $meses, 'total' => $total];
    }

    /**
     * Define o valor do mês (texto em R$, ex.: "15.000,00"). Não pode ficar
     * abaixo do que já foi usado no mês.
     */
    public function definir(int $ano, int $mes, string $valorTexto): void
    {
        if ($ano < 2020 || $ano > 2100 || $mes < 1 || $mes > 12) {
            throw new RegraDeNegocio('Mês inválido.');
        }

        $centavos = Dinheiro::paraCentavos($valorTexto);
        if ($centavos === null || $centavos < 0 || $centavos > self::MAX_CENTAVOS) {
            throw new RegraDeNegocio('Informe o valor em R$ (ex.: 15.000,00).');
        }

        DB::transaction(function () use ($ano, $mes, $centavos) {
            $registro = ModeloOrcamento::where('ano', $ano)->where('mes', $mes)->lockForUpdate()->first();
            $antes = $registro ? Dinheiro::centavosDoDecimal((string) $registro->valor) : 0;

            if ($antes === $centavos) {
                return;
            }

            $usado = $this->usado($ano, $mes);
            if ($centavos < $usado) {
                throw new RegraDeNegocio(sprintf(
                    'O orçamento de %02d/%d não pode ser menor que o já usado no mês (%s).',
                    $mes, $ano, Dinheiro::formatar($usado),
                ));
            }

            $registro = ModeloOrcamento::updateOrCreate(['ano' => $ano, 'mes' => $mes], ['valor' => Dinheiro::paraDecimal($centavos)]);

            Auditoria::registrar('orcamento_alterado', $registro,
                ['ano' => $ano, 'mes' => $mes, 'valor' => Dinheiro::paraDecimal($antes)],
                ['ano' => $ano, 'mes' => $mes, 'valor' => Dinheiro::paraDecimal($centavos)],
            );
        });
    }
}
