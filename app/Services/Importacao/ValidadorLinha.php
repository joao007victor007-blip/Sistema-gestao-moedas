<?php

namespace App\Services\Importacao;

use App\Support\Cpf;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date as DataExcel;
use Throwable;

/**
 * Converte e valida uma linha da planilha (ESCOPO seção 6, itens 3 e 8).
 * Devolve os dados normalizados e a lista de motivos de recusa.
 */
class ValidadorLinha
{
    /**
     * @param  array<string, mixed>  $bruto
     * @return array{dados: array<string, mixed>, motivos: array<int, string>}
     */
    public function validar(array $bruto): array
    {
        $motivos = [];

        $nome = trim(preg_replace('/\s+/u', ' ', (string) ($bruto['nome'] ?? '')));
        $cargo = trim(preg_replace('/\s+/u', ' ', (string) ($bruto['cargo'] ?? '')));
        $setor = trim(preg_replace('/\s+/u', ' ', (string) ($bruto['setor'] ?? '')));
        $cpf = self::cpf($bruto['cpf'] ?? null);
        $celular = self::celular($bruto['celular'] ?? null);

        if ($nome === '') {
            $motivos[] = 'Nome completo vazio';
        } elseif (mb_strlen($nome) > 150) {
            $motivos[] = 'Nome com mais de 150 caracteres';
        }

        if ($cpf === '') {
            $motivos[] = 'CPF vazio';
        } elseif (! Cpf::valido($cpf)) {
            $motivos[] = 'CPF inválido';
        }

        $nascimento = $this->data($bruto['nascimento'] ?? null, 'Data de nascimento', $motivos);
        $admissao = $this->data($bruto['admissao'] ?? null, 'Data de admissão', $motivos);

        if ($nascimento && $admissao && $admissao->lt($nascimento)) {
            $motivos[] = 'Data de admissão antes do nascimento';
        }

        if ($cargo === '') {
            $motivos[] = 'Cargo vazio';
        } elseif (mb_strlen($cargo) > 100) {
            $motivos[] = 'Cargo com mais de 100 caracteres';
        }

        if ($setor === '') {
            $motivos[] = 'Setor vazio';
        } elseif (mb_strlen($setor) > 100) {
            $motivos[] = 'Setor com mais de 100 caracteres';
        }

        if ($celular === false) {
            $motivos[] = 'Celular inválido (use DDD + número)';
        }

        $saldo = self::saldo($bruto['saldo'] ?? null);
        if ($saldo === false) {
            $motivos[] = 'Saldo inválido (use um número inteiro entre −'.self::SALDO_MAXIMO_TEXTO.' e '.self::SALDO_MAXIMO_TEXTO.')';
        }

        return [
            'dados' => [
                'nome' => $nome,
                'cpf' => $cpf,
                'data_nascimento' => $nascimento?->toDateString(),
                'data_admissao' => $admissao?->toDateString(),
                'cargo' => $cargo,
                'setor' => $setor,
                'celular' => $celular === false ? null : $celular,
                'saldo' => $saldo === false ? 0 : $saldo,
            ],
            'motivos' => $motivos,
        ];
    }

    public const SALDO_MAXIMO = 100000;

    private const SALDO_MAXIMO_TEXTO = '100.000';

    /**
     * Saldo trazido da planilha antiga (migração). Vazio = 0. Pode ser negativo.
     * Só números inteiros: "1500", -15, 1500.0 (número do Excel). Inválido = false.
     */
    public static function saldo(mixed $valor): int|false
    {
        if ($valor === null || $valor === '') {
            return 0;
        }

        if (is_int($valor)) {
            $numero = $valor;
        } elseif (is_float($valor)) {
            if (floor($valor) !== $valor) {
                return false;
            }
            $numero = (int) $valor;
        } else {
            // Aceita o sinal de menos tipográfico (−) e espaços.
            $texto = str_replace(['−', ' '], ['-', ''], trim((string) $valor));
            if (! preg_match('/^-?\d{1,7}$/', $texto)) {
                return false;
            }
            $numero = (int) $texto;
        }

        return abs($numero) <= self::SALDO_MAXIMO ? $numero : false;
    }

    /**
     * CPF com ou sem pontuação, ou como número (zeros à esquerda perdidos
     * são recompostos até 11 dígitos).
     */
    public static function cpf(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        if (is_int($valor) || is_float($valor)) {
            $valor = sprintf('%.0f', $valor);
        }

        return Cpf::normalizar((string) $valor);
    }

    /**
     * Celular salvo só com números. Vazio = null; inválido = false.
     * Aceita o código do país 55 na frente (removido).
     */
    public static function celular(mixed $valor): string|false|null
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        $digitos = preg_replace('/\D/', '', is_float($valor) ? sprintf('%.0f', $valor) : (string) $valor);

        if (strlen($digitos) >= 12 && str_starts_with($digitos, '55')) {
            $digitos = substr($digitos, 2);
        }

        return preg_match('/^\d{10,11}$/', $digitos) ? $digitos : false;
    }

    /**
     * Data do Excel (número de série) ou texto dd/mm/aaaa. Recusa data
     * inválida e data no futuro.
     *
     * @param  array<int, string>  $motivos
     */
    private function data(mixed $valor, string $rotulo, array &$motivos): ?CarbonImmutable
    {
        if ($valor === null || $valor === '') {
            $motivos[] = "{$rotulo} vazia";

            return null;
        }

        $data = null;

        if (is_int($valor) || is_float($valor) || (is_string($valor) && preg_match('/^\d{4,6}(\.\d+)?$/', $valor))) {
            // Número de série do Excel (ex.: 32874 = 01/01/1990).
            $serie = (float) $valor;
            if ($serie >= 1 && $serie < 2958466) {
                try {
                    $data = CarbonImmutable::instance(DataExcel::excelToDateTimeObject($serie))->startOfDay();
                } catch (Throwable) {
                    $data = null;
                }
            }
        } elseif (is_string($valor) && preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $valor, $p)) {
            if (checkdate((int) $p[2], (int) $p[1], (int) $p[3])) {
                $data = CarbonImmutable::create((int) $p[3], (int) $p[2], (int) $p[1])->startOfDay();
            }
        }

        if ($data === null || $data->year < 1900) {
            $motivos[] = "{$rotulo} inválida (use dd/mm/aaaa)";

            return null;
        }

        if ($data->gt(CarbonImmutable::today())) {
            $motivos[] = "{$rotulo} no futuro";

            return null;
        }

        return $data;
    }
}
