<?php

namespace Tests\Unit;

use App\Support\TravaBancoTeste;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * S-04: a trava recusa qualquer banco que não termine em "_testing".
 */
class TravaBancoTesteTest extends TestCase
{
    public static function bancosProibidos(): array
    {
        return [
            'banco local de uso' => ['moedas'],
            'banco de produção' => ['usuario_moedas'],
            'sufixo no meio do nome' => ['moedas_testing_copia'],
            'sufixo sem sublinhado' => ['moedastesting'],
            'nome vazio' => [''],
            'sem nome' => [null],
        ];
    }

    #[DataProvider('bancosProibidos')]
    public function test_recusa_banco_que_nao_termina_em_testing(?string $banco): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Testes bloqueados');

        TravaBancoTeste::garantir($banco);
    }

    public function test_aceita_banco_de_testes(): void
    {
        TravaBancoTeste::garantir('moedas_testing');

        $this->addToAssertionCount(1);
    }
}
