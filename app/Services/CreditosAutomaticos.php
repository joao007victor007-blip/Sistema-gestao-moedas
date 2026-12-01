<?php

namespace App\Services;

use App\Models\Configuracao;
use App\Models\User;
use App\Support\Datas;
use Carbon\CarbonImmutable;

/**
 * Créditos automáticos diários (ESCOPO 2.3, S-65).
 *
 * Para cada dia entre (hoje − 6) e hoje, paga Aniversário (nascimento) e Tempo
 * de empresa (admissão) aos ativos. Assim, se o Cron deixar de rodar alguns
 * dias, a execução seguinte recupera até 7 dias. A trava anual (índice único)
 * garante que rodar de novo nunca paga duas vezes. Datas anteriores à entrada
 * da pessoa no sistema (users.created_at) nunca são pagas.
 */
class CreditosAutomaticos
{
    public const DIAS_RECUPERADOS = 7;

    public const CHAVE_ULTIMA_EXECUCAO = 'ultima_execucao_creditos_automaticos';

    public function __construct(private readonly Creditos $creditos) {}

    /**
     * @return array{aniversario: int, tempo_empresa: int, dias: array<int, string>}
     */
    public function executar(?CarbonImmutable $hoje = null): array
    {
        $hoje = ($hoje ?? CarbonImmutable::today())->startOfDay();
        $aniversarioLigado = Configuracao::ligada(Configuracao::CREDITO_ANIVERSARIO);
        $tempoLigado = Configuracao::ligada(Configuracao::CREDITO_TEMPO_EMPRESA);

        $pagos = ['aniversario' => 0, 'tempo_empresa' => 0, 'dias' => []];
        $ativos = User::ativos()->get();

        for ($atras = self::DIAS_RECUPERADOS - 1; $atras >= 0; $atras--) {
            $dia = $hoje->subDays($atras);
            $ano = (int) $dia->format('Y');
            $pagos['dias'][] = $dia->toDateString();

            foreach ($ativos as $user) {
                // Só datas a partir da entrada no sistema: o que aconteceu antes
                // já está no saldo importado da planilha antiga (migração) ou foi
                // pago no próprio cadastro (ESCOPO 2.2 e 2.3).
                if ($dia->lt($user->created_at->copy()->startOfDay())) {
                    continue;
                }

                if ($aniversarioLigado
                    && Datas::aniversarioNoAno($user->data_nascimento, $ano)->equalTo($dia)
                    && $this->creditos->aniversario($user, $ano)) {
                    $pagos['aniversario']++;
                }

                if ($tempoLigado && Datas::aniversarioNoAno($user->data_admissao, $ano)->equalTo($dia)) {
                    $anos = $ano - (int) $user->data_admissao->format('Y');
                    if ($this->creditos->tempoDeEmpresa($user, $ano, $anos)) {
                        $pagos['tempo_empresa']++;
                    }
                }
            }
        }

        Configuracao::updateOrCreate(['chave' => self::CHAVE_ULTIMA_EXECUCAO], ['valor' => now()->toIso8601String()]);

        Auditoria::registrar('creditos_automaticos_executados', 'movimentacoes', depois: [
            'de' => $pagos['dias'][0],
            'ate' => $hoje->toDateString(),
            'aniversario_ligado' => $aniversarioLigado,
            'tempo_empresa_ligado' => $tempoLigado,
            'aniversarios_pagos' => $pagos['aniversario'],
            'tempos_de_empresa_pagos' => $pagos['tempo_empresa'],
        ]);

        return $pagos;
    }
}
