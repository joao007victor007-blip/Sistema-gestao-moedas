<?php

namespace App\Support;

/**
 * Valores em R$. Internamente as contas são feitas em centavos (inteiros),
 * para nunca ter erro de arredondamento de número com vírgula.
 */
final class Dinheiro
{
    /**
     * Texto digitado → centavos. Aceita "1.234,56", "1234,56", "1234.56",
     * "R$ 1.234,56", "1234". Devolve null se não for um valor válido.
     */
    public static function paraCentavos(string|int|float|null $texto): ?int
    {
        if ($texto === null) {
            return null;
        }
        if (is_int($texto)) {
            return $texto * 100;
        }
        if (is_float($texto)) {
            return (int) round($texto * 100);
        }

        $texto = trim(str_replace(['R$', ' ', "\u{00A0}"], '', $texto));
        if ($texto === '') {
            return null;
        }

        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $texto) || preg_match('/^\d+(,\d{1,2})?$/', $texto)) {
            // Formato brasileiro: ponto separa milhar, vírgula separa centavos.
            [$inteiro, $centavos] = array_pad(explode(',', str_replace('.', '', $texto)), 2, '0');
        } elseif (preg_match('/^\d+\.\d{1,2}$/', $texto)) {
            // "1234.56" (ponto como decimal, sem separador de milhar).
            [$inteiro, $centavos] = explode('.', $texto);
        } else {
            return null;
        }

        return (int) $inteiro * 100 + (int) str_pad($centavos, 2, '0');
    }

    /** "1234.56" (como vem do banco) → 123456 */
    public static function centavosDoDecimal(string $decimal): int
    {
        return self::paraCentavos($decimal) ?? 0;
    }

    /** 123456 → "1234.56" (para gravar em coluna decimal) */
    public static function paraDecimal(int $centavos): string
    {
        $sinal = $centavos < 0 ? '-' : '';
        $centavos = abs($centavos);

        return $sinal.intdiv($centavos, 100).'.'.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    /** 123456 → "R$ 1.234,56" */
    public static function formatar(int $centavos): string
    {
        $sinal = $centavos < 0 ? '−' : '';

        return $sinal.'R$ '.number_format(abs($centavos) / 100, 2, ',', '.');
    }

    /** 123456 → "1.234,56" (para preencher um campo de formulário) */
    public static function paraCampo(int $centavos): string
    {
        return number_format($centavos / 100, 2, ',', '.');
    }
}
