<?php

namespace Tests\Feature;

use App\Exceptions\RegraDeNegocio;
use App\Livewire\Gestor\Orcamento as TelaOrcamento;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\Orcamento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Orçamento mensal (ESCOPO 2.6 item 4).
 */
class OrcamentoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-28 10:00');
        $this->entrarComo(User::factory()->admin()->create());
    }

    public function test_pagina_abre_no_ano_atual(): void
    {
        $this->get('/gestor/orcamento')->assertOk()->assertSeeLivewire(TelaOrcamento::class)->assertSee('2026');
    }

    public function test_mes_sem_cadastro_vale_zero(): void
    {
        $servico = app(Orcamento::class);

        $this->assertSame(0, $servico->valor(2027, 3));
        $this->assertSame(0, $servico->disponivel(2027, 3));
    }

    public function test_definir_pela_tela_e_total_do_ano(): void
    {
        Livewire::test(TelaOrcamento::class)
            ->set('valores.12', '15.000,00')
            ->call('salvar', 12)
            ->assertSet('erro', null)
            ->assertSee('R$ 15.000,00')
            ->call('proximoAno')
            ->assertSet('ano', 2027)
            ->set('valores.1', '8.500,50')
            ->call('salvar', 1)
            ->assertSee('R$ 8.500,50');

        $servico = app(Orcamento::class);
        $this->assertSame(1500000, $servico->valor(2026, 12));
        $this->assertSame(850050, $servico->valor(2027, 1));
        $this->assertSame(1500000, $servico->doAno(2026)['total']['valor']);

        app(Orcamento::class)->definir(2026, 11, '1.000,00');
        $this->assertSame(1600000, app(Orcamento::class)->doAno(2026)['total']['valor']);
    }

    public function test_valor_invalido_e_recusado(): void
    {
        Livewire::test(TelaOrcamento::class)
            ->set('valores.5', 'muito')
            ->call('salvar', 5)
            ->assertSet('erro', 'Informe o valor em R$ (ex.: 15.000,00).');
    }

    public function test_valor_nao_pode_ficar_abaixo_do_usado(): void
    {
        // "usado" só passa a existir com os resgates (etapa 05); aqui simulamos o consumo.
        $servico = new class extends Orcamento
        {
            public function usado(int $ano, int $mes): int
            {
                return 500000; // R$ 5.000,00
            }
        };

        $servico->definir(2026, 12, '6.000,00');

        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('O orçamento de 12/2026 não pode ser menor que o já usado no mês (R$ 5.000,00).');
        $servico->definir(2026, 12, '4.999,99');
    }

    public function test_alteracao_vai_para_a_auditoria_com_antes_e_depois(): void
    {
        $servico = app(Orcamento::class);
        $servico->definir(2026, 12, '10.000,00');
        $servico->definir(2026, 12, '12.000,00');

        $registros = RegistroAuditoria::where('acao', 'orcamento_alterado')->orderBy('id')->get();
        $this->assertCount(2, $registros);
        $this->assertSame('0.00', $registros[0]->antes['valor']);
        $this->assertSame('10000.00', $registros[1]->antes['valor']);
        $this->assertSame('12000.00', $registros[1]->depois['valor']);
    }

    public function test_colaborador_nao_acessa(): void
    {
        $this->entrarComo(User::factory()->create());

        $this->get('/gestor/orcamento')->assertForbidden();
    }
}
