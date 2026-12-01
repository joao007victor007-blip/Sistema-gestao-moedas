<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Regras de datas do ESCOPO 2.2 e 2.3.
 */
final class Datas
{
    /**
     * Data do aniversário (de nascimento ou de admissão) em um ano.
     * Quem nasceu (ou foi admitido) em 29/02 faz aniversário em 28/02 nos anos não bissextos.
     */
    public static function aniversarioNoAno(CarbonInterface $data, int $ano): CarbonImmutable
    {
        $mes = (int) $data->format('n');
        $dia = (int) $data->format('j');

        if ($mes === 2 && $dia === 29 && ! checkdate(2, 29, $ano)) {
            $dia = 28;
        }

        return CarbonImmutable::create($ano, $mes, $dia)->startOfDay();
    }

    /** Anos completos entre duas datas (ex.: tempo de empresa no dia do aniversário de admissão). */
    public static function anosCompletos(CarbonInterface $inicio, CarbonInterface $em): int
    {
        return (int) floor($inicio->copy()->startOfDay()->diffInYears($em->copy()->startOfDay()));
    }
}
