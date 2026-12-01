<?php

namespace App\Services\Importacao;

use App\Exceptions\RegraDeNegocio;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Throwable;

/**
 * Lê a planilha .xlsx da importação (ESCOPO seção 6, S-46).
 *
 * - Só .xlsx (leitor Xlsx explícito: .xls, .csv e .xlsm não passam).
 * - Modo somente dados: nenhuma fórmula é calculada; uma célula com fórmula
 *   chega como o texto "=..." e é recusada na validação.
 * - Cabeçalhos reconhecidos sem diferenciar maiúsculas, acentos ou ordem.
 */
class LeitorPlanilha
{
    public const MAX_LINHAS = 2000;

    /** Cabeçalhos aceitos (já normalizados) → campo interno. */
    private const CABECALHOS = [
        'nome completo' => 'nome',
        'nome' => 'nome',
        'data de nascimento' => 'nascimento',
        'data nascimento' => 'nascimento',
        'nascimento' => 'nascimento',
        'data de admissao' => 'admissao',
        'data admissao' => 'admissao',
        'admissao' => 'admissao',
        'cargo' => 'cargo',
        'celular' => 'celular',
        'telefone' => 'celular',
        'cpf' => 'cpf',
        'setor' => 'setor',
        // Opcional, só na migração da planilha antiga.
        'saldo' => 'saldo',
        'saldo atual' => 'saldo',
        'saldo de moedas' => 'saldo',
        'moedas' => 'saldo',
    ];

    /** Colunas obrigatórias (celular é opcional) e o nome mostrado na mensagem. */
    private const OBRIGATORIAS = [
        'nome' => 'nome completo',
        'nascimento' => 'data de nascimento',
        'admissao' => 'data de admissão',
        'cargo' => 'cargo',
        'cpf' => 'CPF',
        'setor' => 'setor',
    ];

    /**
     * @return array<int, array<string, mixed>> número da linha na planilha → [campo => valor bruto]
     */
    public function ler(string $caminho): array
    {
        try {
            $leitor = new Xlsx;
            if (! $leitor->canRead($caminho)) {
                throw new RegraDeNegocio('O arquivo não é uma planilha .xlsx válida.');
            }
            $leitor->setReadDataOnly(true);
            $leitor->setReadEmptyCells(false);
            $planilha = $leitor->load($caminho);
        } catch (RegraDeNegocio $e) {
            throw $e;
        } catch (Throwable) {
            throw new RegraDeNegocio('Não foi possível ler o arquivo. Confira se é uma planilha .xlsx válida.');
        }

        $aba = $planilha->getSheet(0);
        $ultimaLinha = $aba->getHighestDataRow();
        $ultimaColuna = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($aba->getHighestDataColumn());

        // Cabeçalhos (linha 1).
        $mapa = [];
        for ($coluna = 1; $coluna <= $ultimaColuna; $coluna++) {
            $titulo = self::normalizarCabecalho((string) $aba->getCell([$coluna, 1])->getValue());
            if (isset(self::CABECALHOS[$titulo]) && ! in_array(self::CABECALHOS[$titulo], $mapa, true)) {
                $mapa[$coluna] = self::CABECALHOS[$titulo];
            }
        }

        $faltando = array_diff_key(self::OBRIGATORIAS, array_flip($mapa));
        if ($faltando !== []) {
            $planilha->disconnectWorksheets();
            throw new RegraDeNegocio('A planilha não tem a(s) coluna(s): '.implode(', ', $faltando).'. Confira a primeira linha (cabeçalhos).');
        }

        $linhas = [];
        for ($numero = 2; $numero <= $ultimaLinha; $numero++) {
            $valores = [];
            foreach ($mapa as $coluna => $campo) {
                $valor = $aba->getCell([$coluna, $numero])->getValue();
                $valores[$campo] = is_string($valor) ? trim($valor) : $valor;
            }

            // Linha totalmente vazia é ignorada.
            if (array_filter($valores, fn ($v) => $v !== null && $v !== '') === []) {
                continue;
            }

            $linhas[$numero] = $valores;

            if (count($linhas) > self::MAX_LINHAS) {
                $planilha->disconnectWorksheets();
                throw new RegraDeNegocio('A planilha tem mais de '.number_format(self::MAX_LINHAS, 0, ',', '.').' linhas. Divida em arquivos menores.');
            }
        }

        $planilha->disconnectWorksheets();

        if ($linhas === []) {
            throw new RegraDeNegocio('A planilha não tem nenhuma linha de colaborador abaixo dos cabeçalhos.');
        }

        return $linhas;
    }

    /** "Data de Admissão " → "data de admissao" */
    public static function normalizarCabecalho(string $titulo): string
    {
        $titulo = Str::ascii(mb_strtolower(trim($titulo)));
        $titulo = preg_replace('/[^a-z0-9 ]/', ' ', $titulo);

        return trim(preg_replace('/\s+/', ' ', $titulo));
    }
}
