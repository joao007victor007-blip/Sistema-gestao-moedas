<?php

namespace Tests\Unit;

use App\Support\Dinheiro;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Valores em R$ (centavos inteiros, sem erro de arredondamento).
 */
class DinheiroTest extends TestCase
{
    public static function validos(): array
    {
        return [
            'brasileiro com milhar' => ['1.234,56', 123456],
            'brasileiro sem milhar' => ['1234,56', 123456],
            'com R$' => ['R$ 1.234,56', 123456],
            'um decimal' => ['1234,5', 123450],
            'inteiro' => ['15000', 1500000],
            'milhar sem centavos' => ['15.000', 1500000],
            'milhões' => ['1.234.567,89', 123456789],
            'ponto decimal' => ['1234.56', 123456],
            'zero' => ['0,00', 0],
        ];
    }

    public static function invalidos(): array
    {
        return [['abc'], [''], ['1,234,56'], ['12,345'], ['-5'], ['1.2.3']];
    }

    #[DataProvider('validos')]
    public function test_converte_texto_em_centavos(string $texto, int $centavos): void
    {
        $this->assertSame($centavos, Dinheiro::paraCentavos($texto));
    }

    #[DataProvider('invalidos')]
    public function test_recusa_texto_invalido(string $texto): void
    {
        $this->assertNull(Dinheiro::paraCentavos($texto));
    }

    public function test_formata_e_volta_para_decimal(): void
    {
        $this->assertSame('R$ 1.234,56', Dinheiro::formatar(123456));
        $this->assertSame('R$ 0,05', Dinheiro::formatar(5));
        $this->assertSame('1234.56', Dinheiro::paraDecimal(123456));
        $this->assertSame('0.05', Dinheiro::paraDecimal(5));
        $this->assertSame('1.234,56', Dinheiro::paraCampo(123456));
        $this->assertSame(123456, Dinheiro::centavosDoDecimal('1234.56'));
    }
}
