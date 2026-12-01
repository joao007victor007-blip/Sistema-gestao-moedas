<?php

namespace Tests\Feature;

use App\Exceptions\RegraDeNegocio;
use App\Livewire\Gestor\Colaboradores\Ficha;
use App\Models\Movimentacao;
use App\Models\Resgate;
use App\Models\User;
use App\Services\Colaboradores;
use App\Services\Orcamento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\MontaResgates;
use Tests\TestCase;

/**
 * Inativação com pedidos em aberto (ESCOPO 2.7).
 */
class ResgateInativacaoTest extends TestCase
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
        $this->orcamento('1000.00');
    }

    private function inativar(User $user, array $compras = []): void
    {
        app(Colaboradores::class)->inativar($user, 'Desligamento', null, $compras);
    }

    public function test_pendente_e_cancelado_e_a_reserva_liberada(): void
    {
        $user = $this->comSaldo(500);
        $produto = $this->produto(300, estoque: 2);
        $resgate = $this->servico()->pedir($user, $produto);

        $this->inativar($user);

        $resgate->refresh();
        $this->assertSame(Resgate::CANCELADO, $resgate->status);
        $this->assertSame('Desligamento', $resgate->motivo_cancelamento);
        $this->assertSame(0, $this->resumo($user)->reservado);
        $this->assertSame(500, $this->resumo($user)->atual, 'O saldo fica congelado, não zera.');
        $this->assertSame(2, $produto->fresh()->estoque);
        $this->assertFalse($user->fresh()->ativo);
    }

    public function test_aprovado_com_compra_nao_feita_estorna_e_devolve_orcamento_e_estoque(): void
    {
        $user = $this->comSaldo(500);
        $produto = $this->produto(300, '200.00', estoque: 1);
        $resgate = $this->pedidoAprovado($user, $produto, $this->admin);
        $this->assertSame(20000, app(Orcamento::class)->usado(2026, 11));
        $this->assertSame(200, $this->resumo($user)->atual);

        $this->inativar($user, [$resgate->id => false]);

        $resgate->refresh();
        $this->assertSame(Resgate::CANCELADO, $resgate->status);
        $this->assertFalse($resgate->compra_realizada);
        $this->assertSame(500, $this->resumo($user)->atual, 'As moedas voltam ao saldo congelado.');
        $this->assertSame(0, app(Orcamento::class)->usado(2026, 11));
        $this->assertSame(1, $produto->fresh()->estoque);

        $estorno = Movimentacao::where('resgate_id', $resgate->id)->where('origem', 'estorno')->sole();
        $this->assertSame(300, $estorno->valor);
    }

    public function test_aprovado_com_compra_feita_estorna_e_mantem_o_orcamento(): void
    {
        $user = $this->comSaldo(500);
        $produto = $this->produto(300, '200.00', estoque: 1);
        $resgate = $this->pedidoAprovado($user, $produto, $this->admin);

        $this->inativar($user, [$resgate->id => true]);

        $resgate->refresh();
        $this->assertTrue($resgate->compra_realizada);
        $this->assertSame(500, $this->resumo($user)->atual);
        $this->assertSame(20000, app(Orcamento::class)->usado(2026, 11), 'A compra já feita continua contando no orçamento.');
        $this->assertSame(0, $produto->fresh()->estoque);
    }

    public function test_entregue_nao_muda(): void
    {
        $user = $this->comSaldo(500);
        $resgate = $this->pedidoAprovado($user, $this->produto(300, fornecedor: $this->fornecedor([])), $this->admin);
        $this->servico()->concluirEtapa($resgate, $resgate->etapas()->first(), $this->admin);

        $this->inativar($user);

        $this->assertSame(Resgate::ENTREGUE, $resgate->fresh()->status);
        $this->assertSame(200, $this->resumo($user)->atual);
    }

    public function test_aprovado_sem_resposta_sobre_a_compra_nao_inativa_nada(): void
    {
        $user = $this->comSaldo(500);
        $resgate = $this->pedidoAprovado($user, $this->produto(300), $this->admin);

        try {
            $this->inativar($user);
            $this->fail('Deveria pedir a resposta sobre a compra.');
        } catch (RegraDeNegocio $e) {
            $this->assertStringStartsWith('Informe se a compra do pedido', $e->getMessage());
        }

        $this->assertTrue($user->fresh()->ativo);
        $this->assertSame(Resgate::APROVADO, $resgate->fresh()->status);
    }

    public function test_inativar_pela_ficha_com_a_pergunta_da_compra(): void
    {
        $user = $this->comSaldo(500);
        $resgate = $this->pedidoAprovado($user, $this->produto(300, '200.00'), $this->admin);

        Livewire::test(Ficha::class, ['user' => $user])
            ->call('abrir', 'inativar')
            ->assertSee('A compra já foi feita?')
            ->set('motivoInativacao', 'Fim do contrato')
            ->set('comprasRealizadas.'.$resgate->id, 'nao')
            ->call('inativar')
            ->assertSet('erro', null);

        $this->assertSame(Resgate::CANCELADO, $resgate->fresh()->status);
        $this->assertFalse($user->fresh()->ativo);
    }
}
