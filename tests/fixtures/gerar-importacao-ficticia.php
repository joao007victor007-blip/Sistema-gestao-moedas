<?php

/**
 * Gera tests/fixtures/importacao-ficticia.xlsx (dados 100% FICTÍCIOS, S-06).
 *
 * Uso (na pasta do projeto):
 *   php tests/fixtures/gerar-importacao-ficticia.php
 *
 * Conteúdo: 31 linhas = 20 prontas + 11 recusadas, cobrindo cada tipo de recusa
 * do ESCOPO seção 6 e os formatos aceitos (data do Excel e texto, CPF com e sem
 * pontuação e como número sem o zero à esquerda, cabeçalhos fora de ordem e
 * com maiúsculas/acentos diferentes).
 */

require __DIR__.'/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Shared\Date as DataExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$faker = Faker\Factory::create('pt_BR');
$faker->seed(4242);

$planilha = new Spreadsheet;
$aba = $planilha->getActiveSheet();
$aba->setTitle('Colaboradores');

// Cabeçalhos fora da ordem do escopo, com maiúsculas e acentos variados.
$cabecalhos = ['CPF', 'NOME COMPLETO', 'Setor', 'Data de Admissão', 'data de nascimento', 'Cargo', 'Celular'];
$aba->fromArray($cabecalhos, null, 'A1');

$cargos = ['Pedreiro', 'Carpinteiro', 'Armador', 'Encanador'];
$setores = ['Obras', 'Manutenção'];

$linhas = [];

// 20 linhas prontas.
for ($i = 0; $i < 19; $i++) {
    $cpf = $faker->unique()->cpf($i % 2 === 0); // alterna com e sem pontuação
    $nascimento = $faker->dateTimeBetween('1971-01-01', '2006-06-01'); // intervalos fixos: o arquivo gerado é sempre o mesmo
    $admissao = $faker->dateTimeBetween('2018-01-01', '2026-09-01');

    $linhas[] = [
        $cpf,
        $faker->name(),
        $setores[$i % 2],
        // Alterna: data do Excel (número) e texto dd/mm/aaaa.
        $i % 3 === 0 ? $admissao->format('d/m/Y') : DataExcel::PHPToExcel($admissao),
        $i % 3 === 1 ? $nascimento->format('d/m/Y') : DataExcel::PHPToExcel($nascimento),
        $cargos[$i % 4],
        match ($i % 3) {
            0 => '(11) 9'.$faker->numerify('####-####'),
            1 => (float) ('119'.$faker->numerify('########')), // celular como número
            default => null,                                     // celular é opcional
        },
    ];
}
// CPF como número, sem o zero à esquerda (01234567890 → 1234567890).
$linhas[] = [1234567890, 'Zélia Zero Fictícia', 'Obras', '10/02/2021', '05/06/1993', 'Pedreiro', null];

// 11 linhas recusadas.
$repetido = $faker->unique()->cpf(false);
$linhas[] = ['123.456.789-00', 'Cpf Inválido Fictício', 'Obras', '01/03/2020', '01/01/1990', 'Pedreiro', null];
$linhas[] = [$repetido, 'Repetido Um Fictício', 'Obras', '01/03/2020', '01/01/1990', 'Pedreiro', null];
$linhas[] = [$repetido, 'Repetido Dois Fictício', 'Obras', '01/03/2020', '01/01/1991', 'Pedreiro', null];
$linhas[] = ['219.948.164-65', 'Já Cadastrado Fictício', 'Obras', '01/03/2020', '01/01/1990', 'Pedreiro', null];
$linhas[] = [$faker->unique()->cpf(), 'Data Inválida Fictícia', 'Obras', '01/03/2020', '31/02/1990', 'Pedreiro', null];
$linhas[] = [$faker->unique()->cpf(), 'Data Futura Fictícia', 'Obras', '01/03/2020', '01/01/2090', 'Pedreiro', null];
$linhas[] = [$faker->unique()->cpf(), 'Admissão Antes Fictícia', 'Obras', '01/03/1980', '01/01/1990', 'Pedreiro', null];
$linhas[] = [$faker->unique()->cpf(), '', 'Obras', '01/03/2020', '01/01/1990', 'Pedreiro', null];
$linhas[] = [$faker->unique()->cpf(), 'Sem Cargo Fictício', 'Obras', '01/03/2020', '01/01/1990', '', null];
$linhas[] = [$faker->unique()->cpf(), 'Sem Setor Fictício', '', '01/03/2020', '01/01/1990', 'Pedreiro', null];
$linhas[] = [$faker->unique()->cpf(), 'Celular Ruim Fictício', 'Obras', '01/03/2020', '01/01/1990', 'Pedreiro', '123'];

$numero = 2;
foreach ($linhas as $linha) {
    foreach ($linha as $indice => $valor) {
        $celula = $aba->getCell([$indice + 1, $numero]);
        if ($valor === null) {
            continue;
        }
        $celula->setValue($valor);
        // Colunas de data com número de série recebem formato de data, como no Excel.
        if (in_array($indice, [3, 4], true) && is_float($valor)) {
            $aba->getStyle($celula->getCoordinate())->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        }
    }
    $numero++;
}

foreach (range('A', 'G') as $coluna) {
    $aba->getColumnDimension($coluna)->setAutoSize(true);
}

$destino = __DIR__.'/importacao-ficticia.xlsx';
(new Xlsx($planilha))->save($destino);

echo 'Gerado: '.$destino.' ('.count($linhas)." linhas)\n";

/*
 * migracao-ficticia.xlsx: migração da planilha antiga (coluna Saldo).
 * 9 linhas = 6 prontas (saldo 500, 0, vazio, -15, "1200" em texto, 300) e
 * 3 recusadas (saldo "abc", 2,5 e 200.000). A linha 7 tem aniversário em
 * 25/11 e admissão em 24/11, para conferir que o comando diário não paga de
 * novo o que aconteceu antes da importação (testes congelam a data em 27/11/2026).
 */
$faker->seed(7777);
$migracao = new Spreadsheet;
$aba = $migracao->getActiveSheet();
$aba->setTitle('Migração');
$aba->fromArray(['Nome completo', 'CPF', 'Data de nascimento', 'Data de admissão', 'Cargo', 'Setor', 'Celular', 'Saldo atual'], null, 'A1');

$linhasMigracao = [
    ['José Migrado Fictício', $faker->unique()->cpf(), '15/03/1985', '10/01/2018', 'Pedreiro', 'Obras', null, 500],
    ['Saldo Zero Fictício', $faker->unique()->cpf(), '20/04/1988', '05/05/2019', 'Pedreiro', 'Obras', null, 0],
    ['Saldo Vazio Fictício', $faker->unique()->cpf(), '11/06/1991', '01/02/2021', 'Carpinteiro', 'Obras', null, null],
    ['Saldo Negativo Fictício', $faker->unique()->cpf(), '02/07/1993', '15/03/2022', 'Pedreiro', 'Obras', null, -15],
    ['Saldo Em Texto Fictício', $faker->unique()->cpf(), '09/08/1980', '20/09/2015', 'Armador', 'Obras', null, '1200'],
    ['Aniversário Recente Fictício', $faker->unique()->cpf(), '25/11/1990', '24/11/2020', 'Pedreiro', 'Obras', null, 300],
    ['Saldo Inválido Fictício', $faker->unique()->cpf(), '01/01/1990', '01/01/2020', 'Pedreiro', 'Obras', null, 'abc'],
    ['Saldo Fracionado Fictício', $faker->unique()->cpf(), '01/01/1990', '01/01/2020', 'Pedreiro', 'Obras', null, 2.5],
    ['Saldo Alto Fictício', $faker->unique()->cpf(), '01/01/1990', '01/01/2020', 'Pedreiro', 'Obras', null, 200000],
];

foreach ($linhasMigracao as $i => $linha) {
    foreach ($linha as $indice => $valor) {
        if ($valor === null) {
            continue;
        }
        $celula = $aba->getCell([$indice + 1, $i + 2]);
        // O saldo "1200" fica como texto, como acontece em planilhas digitadas.
        if ($indice === 7 && is_string($valor)) {
            $celula->setValueExplicit($valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        } elseif ($indice === 1) {
            $celula->setValueExplicit($valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        } else {
            $celula->setValue($valor);
        }
    }
}

$destinoMigracao = __DIR__.'/migracao-ficticia.xlsx';
(new Xlsx($migracao))->save($destinoMigracao);

echo 'Gerado: '.$destinoMigracao.' ('.count($linhasMigracao)." linhas)\n";
