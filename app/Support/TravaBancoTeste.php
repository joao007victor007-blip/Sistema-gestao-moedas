<?php

namespace App\Support;

use RuntimeException;

/**
 * S-04: impede que os testes rodem em um banco que não seja de testes.
 *
 * Os testes apagam e recriam tabelas (RefreshDatabase). Se, por engano, o
 * phpunit.xml ou o .env apontarem para o banco "moedas" (ou para produção),
 * esta trava interrompe tudo antes de qualquer dado ser perdido.
 */
class TravaBancoTeste
{
    public const SUFIXO = '_testing';

    /**
     * @throws RuntimeException quando o nome do banco não termina em "_testing".
     */
    public static function garantir(?string $nomeBanco): void
    {
        if ($nomeBanco === null || ! str_ends_with($nomeBanco, self::SUFIXO)) {
            throw new RuntimeException(sprintf(
                'Testes bloqueados: o banco conectado é "%s", mas os testes só podem rodar em um banco terminado em "%s". Confira o phpunit.xml.',
                $nomeBanco ?? '(vazio)',
                self::SUFIXO,
            ));
        }
    }
}
