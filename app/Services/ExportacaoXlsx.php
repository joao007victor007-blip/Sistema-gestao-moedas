<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exportações .xlsx (só para admins). Cada exportação vai para a auditoria
 * com o filtro usado e a quantidade de linhas (S-59).
 *
 * S-48: textos que começam com =, +, -, @ (ou tabulação/retorno) recebem um
 * apóstrofo na frente e são gravados como texto, para o Excel nunca executar
 * como fórmula.
 */
class ExportacaoXlsx
{
    private const INICIOS_PERIGOSOS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param  array<int, string>  $cabecalhos
     * @param  iterable<array<int, scalar|null>>  $linhas
     * @param  array<string, mixed>  $filtros  filtros usados (vão para a auditoria)
     */
    public function baixar(string $nomeArquivo, string $titulo, array $cabecalhos, iterable $linhas, array $filtros = []): StreamedResponse
    {
        $planilha = $this->montar($titulo, $cabecalhos, $linhas, $quantidade);

        Auditoria::registrar('exportacao', $titulo, depois: [
            'arquivo' => $nomeArquivo,
            'filtros' => $filtros,
            'linhas' => $quantidade,
        ]);

        return response()->streamDownload(function () use ($planilha) {
            (new Xlsx($planilha))->save('php://output');
            $planilha->disconnectWorksheets();
        }, $nomeArquivo, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @param  array<int, string>  $cabecalhos
     * @param  iterable<array<int, scalar|null>>  $linhas
     */
    public function montar(string $titulo, array $cabecalhos, iterable $linhas, ?int &$quantidade = null): Spreadsheet
    {
        $planilha = new Spreadsheet;
        $aba = $planilha->getActiveSheet();
        $aba->setTitle(mb_substr($titulo, 0, 31));

        $this->escreverLinha($aba, 1, $cabecalhos);
        $aba->getStyle('1:1')->getFont()->setBold(true);
        $aba->freezePane('A2');

        $quantidade = 0;
        foreach ($linhas as $linha) {
            $quantidade++;
            $this->escreverLinha($aba, $quantidade + 1, $linha);
        }

        foreach (range(1, count($cabecalhos)) as $coluna) {
            $aba->getColumnDimensionByColumn($coluna)->setAutoSize(true);
        }

        return $planilha;
    }

    /** Escapa um texto para nunca virar fórmula. */
    public static function escapar(mixed $valor): mixed
    {
        if (! is_string($valor) || $valor === '') {
            return $valor;
        }

        return in_array($valor[0], self::INICIOS_PERIGOSOS, true) ? "'".$valor : $valor;
    }

    /**
     * @param  array<int, scalar|null>  $valores
     */
    private function escreverLinha($aba, int $linha, array $valores): void
    {
        $coluna = 1;
        foreach ($valores as $valor) {
            $celula = $aba->getCell([$coluna, $linha]);

            if (is_int($valor) || is_float($valor)) {
                $celula->setValueExplicit($valor, DataType::TYPE_NUMERIC);
            } elseif ($valor === null) {
                $celula->setValueExplicit('', DataType::TYPE_STRING);
            } else {
                $celula->setValueExplicit((string) self::escapar((string) $valor), DataType::TYPE_STRING);
            }

            $coluna++;
        }
    }
}
