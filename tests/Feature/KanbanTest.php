<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Resgates\Kanban;
use App\Models\Resgate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\MontaResgates;
use Tests\TestCase;

/**
 * Kanban de resgates do Gestor Moedas.
 */
class KanbanTest extends TestCase
{
    use MontaResgates, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo('2026-11-15 10:00');
        $this->admin = User::factory()->admin()->create();
        $this->entrarComo($this->admin);
    }

    public function test_pagina_abre_com_o_orcamento_do_mes(): void
    {
        $this->orcamento('1500.00');

        $this->get('/gestor/resgates')->assertOk()->assertSeeLivewire(Kanban::class)
            ->assertSee('Orçamento de 11/2026')->assertSee('R$ 1.500,00');
    }

    public function test_colunas_e_selo_sugerido(): void
    {
        $this->orcamento('100.00');
        $caro = $this->servico()->pedir($this->comSaldo(500, User::factory()->create(['nome' => 'Ana Caro'])), $this->produto(100, '150.00'));
        $this->travel(1)->minutes();
        $barato = $this->servico()->pedir($this->comSaldo(500, User::factory()->create(['nome' => 'Beto Barato'])), $this->produto(100, '50.00'));

        Livewire::test(Kanban::class)
            ->assertSee('Ana Caro')->assertSee('Beto Barato')
            ->assertSee('Sugerido')
            ->assertSee('Não cabe no orçamento do mês')
            ->assertSee('2º na fila');
    }

    public function test_abrir_card_e_aprovar(): void
    {
        $this->orcamento('1000.00');
        $resgate = $this->servico()->pedir($this->comSaldo(500), $this->produto(100, '50.00'));

        Livewire::test(Kanban::class)
            ->call('abrir', $resgate->id)
            ->assertSee('Aprovar')
            ->call('aprovar')
            ->assertSet('erro', null)
            ->assertSee('Etapas da entrega');

        $this->assertSame(Resgate::APROVADO, $resgate->fresh()->status);
    }

    public function test_reprovar_comentar_e_concluir_pela_tela(): void
    {
        $this->orcamento('1000.00');
        $r = $this->servico()->pedir($this->comSaldo(500), $this->produto(100));

        Livewire::test(Kanban::class)
            ->call('abrir', $r->id)
            ->call('reprovar')->assertSet('erro', 'Informe o motivo da reprovação.')
            ->set('motivoReprovacao', 'Sem estoque')->call('reprovar')->assertSet('erro', null);
        $this->assertSame(Resgate::REPROVADO, $r->fresh()->status);

        $aprovado = $this->pedidoAprovado($this->comSaldo(500), $this->produto(100, fornecedor: $this->fornecedor([])), $this->admin);
        $final = $aprovado->etapas()->sole();
        Livewire::test(Kanban::class)
            ->call('abrir', $aprovado->id)
            ->set('comentario', 'Já separamos o produto.')->call('comentar')->assertSet('erro', null)
            ->assertSee('Já separamos o produto.')
            ->call('concluirEtapa', $final->id)->assertSet('erro', null);
        $this->assertSame(Resgate::ENTREGUE, $aprovado->fresh()->status);
    }

    public function test_proprio_pedido_do_admin_nao_mostra_acoes_e_o_servico_bloqueia(): void
    {
        $this->orcamento('1000.00');
        $proprio = $this->servico()->pedir($this->comSaldo(500, $this->admin), $this->produto(100));

        Livewire::test(Kanban::class)
            ->call('abrir', $proprio->id)
            ->assertSee('Este é o seu próprio pedido')
            ->assertDontSee('Motivo da reprovação')
            ->call('aprovar')
            ->assertSet('erro', 'Você não pode aprovar, reprovar, avançar nem comentar o seu próprio pedido.');

        $this->assertSame(Resgate::PENDENTE, $proprio->fresh()->status);
    }


    public function test_etapa_de_outro_resgate_nao_pode_ser_usada(): void
    {
        $this->orcamento('1000.00');
        $a = $this->pedidoAprovado($this->comSaldo(500), $this->produto(100), $this->admin);
        $b = $this->pedidoAprovado($this->comSaldo(500), $this->produto(100), $this->admin);

        Livewire::test(Kanban::class)
            ->call('abrir', $a->id)
            ->call('concluirEtapa', $b->etapas()->first()->id)
            ->assertNotFound();
    }

    public function test_colaborador_nao_acessa(): void
    {
        $this->entrarComo(User::factory()->create());

        $this->get('/gestor/resgates')->assertForbidden();
        Livewire::test(Kanban::class)->assertForbidden();
    }
}
