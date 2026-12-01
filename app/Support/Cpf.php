<?php

namespace App\Support;

/**
 * CPF: normalizar, validar, mascarar e formatar (S-14, S-45, S-54).
 *
 * O CPF é sempre guardado no banco só com os 11 dígitos.
 */
final class Cpf
{
    /**
     * Deixa só os dígitos. Recompõe os zeros à esquerda perdidos quando o CPF
     * veio como número (ex.: do Excel): 1234567890 → "01234567890".
     * Mais de 11 dígitos não é alterado (e não passa na validação).
     */
    public static function normalizar(string|int|null $valor): string
    {
        $digitos = preg_replace('/\D/', '', (string) $valor);

        if ($digitos === '') {
            return '';
        }

        return strlen($digitos) < 11 ? str_pad($digitos, 11, '0', STR_PAD_LEFT) : $digitos;
    }

    /**
     * Confere o tamanho e os dois dígitos verificadores.
     * CPFs com todos os dígitos iguais (111.111.111-11) são recusados.
     */
    public static function valido(string|int|null $valor): bool
    {
        $cpf = self::normalizar($valor);

        if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }

        foreach ([9, 10] as $posicao) {
            $soma = 0;
            for ($i = 0; $i < $posicao; $i++) {
                $soma += (int) $cpf[$i] * ($posicao + 1 - $i);
            }
            $digito = (($soma * 10) % 11) % 10;

            if ((int) $cpf[$posicao] !== $digito) {
                return false;
            }
        }

        return true;
    }

    /**
     * Máscara para telas, exportações e auditoria: ***.456.789-**
     */
    public static function mascarar(string|int|null $valor): string
    {
        $cpf = self::normalizar($valor);

        if (strlen($cpf) !== 11) {
            return '***.***.***-**';
        }

        return '***.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-**';
    }

    /**
     * Formato completo: 123.456.789-09 (só na ficha do colaborador, para admins).
     */
    public static function formatar(string|int|null $valor): string
    {
        $cpf = self::normalizar($valor);

        if (strlen($cpf) !== 11) {
            return $cpf;
        }

        return substr($cpf, 0, 3).'.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-'.substr($cpf, 9, 2);
    }
}
