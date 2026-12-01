<?php

namespace Tests\Unit;

use App\Support\Cpf;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Helper Cpf (S-14, S-45, S-54). CPFs fictícios gerados.
 */
class CpfTest extends TestCase
{
    public static function cpfsValidos(): array
    {
        return [
            'com pontuação' => ['219.948.164-65'],
            'só números' => ['21994816465'],
            'com espaços' => [' 621 236 279 33 '],
            'começando com zero' => ['012.345.678-90'],
            'como número, zero à esquerda perdido' => [1234567890],
        ];
    }

    public static function cpfsInvalidos(): array
    {
        return [
            'dígito verificador errado' => ['219.948.164-66'],
            'segundo dígito errado' => ['21994816475'],
            'todos os dígitos iguais' => ['111.111.111-11'],
            'só zeros' => ['00000000000'],
            'curto demais (vira zeros à esquerda e falha)' => ['123'],
            'longo demais' => ['219948164651'],
            'vazio' => [''],
            'nulo' => [null],
            'letras' => ['abc.def.ghi-jk'],
        ];
    }

    #[DataProvider('cpfsValidos')]
    public function test_aceita_cpf_valido(string|int $cpf): void
    {
        $this->assertTrue(Cpf::valido($cpf));
    }

    #[DataProvider('cpfsInvalidos')]
    public function test_recusa_cpf_invalido(?string $cpf): void
    {
        $this->assertFalse(Cpf::valido($cpf));
    }

    public function test_normaliza_para_onze_digitos(): void
    {
        $this->assertSame('21994816465', Cpf::normalizar('219.948.164-65'));
        $this->assertSame('01234567890', Cpf::normalizar(1234567890));
        $this->assertSame('01234567890', Cpf::normalizar('1234567890'));
        $this->assertSame('', Cpf::normalizar(null));
        $this->assertSame('', Cpf::normalizar('abc'));
    }

    public function test_mascara_mostra_so_os_digitos_do_meio(): void
    {
        $this->assertSame('***.948.164-**', Cpf::mascarar('21994816465'));
        $this->assertSame('***.948.164-**', Cpf::mascarar('219.948.164-65'));
        // Mais de 11 dígitos não tem como mascarar: esconde tudo.
        $this->assertSame('***.***.***-**', Cpf::mascarar('219948164651'));
        $this->assertSame('***.***.***-**', Cpf::mascarar(null));
    }

    public function test_formata_cpf_completo(): void
    {
        $this->assertSame('219.948.164-65', Cpf::formatar('21994816465'));
        $this->assertSame('012.345.678-90', Cpf::formatar(1234567890));
    }
}
