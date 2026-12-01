<?php

namespace Tests\Feature;

use App\Exceptions\RegraDeNegocio;
use App\Livewire\Gestor\Resgates\Kanban;
use App\Models\Aviso;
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
 * Decisões de 28/11/2026:
 * - "Entregue ao colaborador" em qualquer posição (ex.: voucher antes da nota).
 * - "Desfazer" a última etapa concluída.
 * - Cancelar pedido aprovado ainda não entregue (o colaborador desistiu).
 */
class ResgateEntregaECancelamentoTest extends TestCase
{
    use MontaResgates, RefreshDatabase;

    private User $admin;

    private User $colaborador;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo('2026-11-15 10:00');
        $this->admin = User::factory()->admin()->create();
        $this->colaborador = $this->comSaldo(500);
        $this->orcamento('1000.00');
    }

    /** Pedido aprovado de um fornecedor de voucher: entrega ANTES da nota. */
    private function pedidoVoucher(?int $estoque = null): Resgate
    {
        $fornecedor = $this->fornecedor(['Solicitação do voucher', 'Entregue ao colaborador', 'Emissão da nota']);

        return $this->pedidoAprovado($this->colaborador, $this->produto(300, '200.00', $estoque, $fornecedor), $this->admin);
    }

    private function etapa(Resgate $r, string $nome)
    {
        return $r->etapas()->where('nome', $nome)->sole();
    }

    // ------------------------------------------------------------ entrega antes da nota

    public function test_entrega_antes_da_nota_marca_entregue_e_so_encerra_na_ultima_etapa(): void
    {
        $r = $this->pedidoVoucher();
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Solicitação do voucher'), $this->admin);
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Entregue ao colaborador'), $this->admin);

        $r->refresh();
        $this->assertSame(Resgate::APROVADO, $r->status, 'Ainda falta a nota: o pedido continua em entrega.');
        $this->assertTrue($r->foiEntregueAoColaborador());
        $this->assertStringStartsWith('Seu pedido foi entregue', Aviso::where('user_id', $this->colaborador->id)->latest('id')->first()->texto);

        $avisos = Aviso::where('user_id', $this->colaborador->id)->count();
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Emissão da nota'), $this->admin);

        $r->refresh();
        $this->assertSame(Resgate::ENTREGUE, $r->status);
        $this->assertSame($avisos, Aviso::where('user_id', $this->colaborador->id)->count(), 'Etapa interna não gera aviso.');
    }

    public function test_colaborador_ve_entregue_e_nao_ve_as_etapas_internas(): void
    {
        $r = $this->pedidoVoucher();
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Solicitação do voucher'), $this->admin);
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Entregue ao colaborador'), $this->admin);

        $this->entrarComo($this->colaborador);
        $this->get('/pedidos/'.$r->id)
            ->assertSee('Entregue')
            ->assertDontSee('Solicitação do voucher')
            ->assertDontSee('Emissão da nota')
            ->assertDontSee('o RH está providenciando');
        $this->get('/pedidos')->assertSee('Entregue');
    }

    public function test_kanban_mostra_ja_entregue_com_a_etapa_que_falta(): void
    {
        $r = $this->pedidoVoucher();
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Solicitação do voucher'), $this->admin);
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Entregue ao colaborador'), $this->admin);
        $this->entrarComo($this->admin);

        Livewire::test(Kanban::class)
            ->assertSee('Já entregue ao colaborador')
            ->assertSee('Emissão da nota');
    }

    public function test_etapa_de_entrega_nao_pode_ser_pulada_nem_renomeada_em_qualquer_posicao(): void
    {
        $r = $this->pedidoVoucher();

        try {
            $this->servico()->pularEtapa($r, $this->etapa($r, 'Entregue ao colaborador'), $this->admin);
            $this->fail('Não pode pular a entrega.');
        } catch (RegraDeNegocio) {
        }

        $this->expectException(RegraDeNegocio::class);
        $this->servico()->renomearEtapa($r, $this->etapa($r, 'Entregue ao colaborador'), 'Retirado', $this->admin);
    }

    public function test_desligamento_nao_cancela_pedido_ja_entregue_faltando_a_nota(): void
    {
        $r = $this->pedidoVoucher();
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Solicitação do voucher'), $this->admin);
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Entregue ao colaborador'), $this->admin);

        $this->entrarComo($this->admin);
        app(Colaboradores::class)->inativar($this->colaborador, 'Desligamento');

        $r->refresh();
        $this->assertSame(Resgate::APROVADO, $r->status);
        $this->assertSame(200, $this->resumo($this->colaborador)->atual, 'Sem estorno: o colaborador já recebeu.');

        // O RH conclui a nota normalmente depois.
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Emissão da nota'), $this->admin);
        $this->assertSame(Resgate::ENTREGUE, $r->fresh()->status);
    }

    // ------------------------------------------------------------ desfazer

    public function test_desfazer_a_ultima_etapa_concluida(): void
    {
        $r = $this->pedidoVoucher();
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Solicitação do voucher'), $this->admin);
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Entregue ao colaborador'), $this->admin);

        try {
            $this->servico()->desfazerEtapa($r, $this->etapa($r, 'Solicitação do voucher'), $this->admin);
            $this->fail('Só a última concluída pode ser desfeita.');
        } catch (RegraDeNegocio $e) {
            $this->assertSame('Só a última etapa concluída pode ser desfeita.', $e->getMessage());
        }

        $this->servico()->desfazerEtapa($r, $this->etapa($r, 'Entregue ao colaborador'), $this->admin);

        $r->refresh();
        $this->assertFalse($r->foiEntregueAoColaborador());
        $this->assertNull($this->etapa($r, 'Entregue ao colaborador')->concluida_em);
        $this->assertSame('Entregue ao colaborador', $r->proximaEtapa()->nome);
        $this->assertDatabaseHas('auditoria', ['acao' => 'resgate_etapa_desfeita', 'entidade_id' => $r->id]);
    }

    public function test_desfazer_reabre_um_pedido_encerrado(): void
    {
        $r = $this->pedidoAprovado($this->colaborador, $this->produto(100, fornecedor: $this->fornecedor([])), $this->admin);
        $this->servico()->concluirEtapa($r, $r->etapas()->sole(), $this->admin);
        $this->assertSame(Resgate::ENTREGUE, $r->fresh()->status);

        $this->servico()->desfazerEtapa($r, $r->etapas()->sole(), $this->admin);

        $r->refresh();
        $this->assertSame(Resgate::APROVADO, $r->status);
        $this->assertNull($r->entregue_em);
    }

    public function test_desfazer_etapa_pulada(): void
    {
        $r = $this->pedidoVoucher();
        $this->servico()->pularEtapa($r, $this->etapa($r, 'Solicitação do voucher'), $this->admin);

        $this->servico()->desfazerEtapa($r, $this->etapa($r, 'Solicitação do voucher'), $this->admin);

        $this->assertFalse($this->etapa($r, 'Solicitação do voucher')->pulada);
    }

    // ------------------------------------------------------------ cancelar aprovado

    public function test_cancelar_aprovado_com_compra_nao_feita_devolve_moedas_orcamento_e_estoque(): void
    {
        $r = $this->pedidoVoucher(estoque: 2);
        $produto = $r->produto;
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Solicitação do voucher'), $this->admin);
        $this->assertSame(1, $produto->fresh()->estoque);

        $this->servico()->cancelarAprovado($r, $this->admin, 'Colaborador desistiu', false);

        $r->refresh();
        $this->assertSame(Resgate::CANCELADO, $r->status);
        $this->assertSame('Colaborador desistiu', $r->motivo_cancelamento);
        $this->assertFalse($r->compra_realizada);
        $this->assertSame(500, $this->resumo($this->colaborador)->atual, 'As moedas voltaram.');
        $this->assertSame(0, app(Orcamento::class)->usado(2026, 11));
        $this->assertSame(2, $produto->fresh()->estoque);
        $this->assertSame(300, Movimentacao::where('resgate_id', $r->id)->where('origem', 'estorno')->sole()->valor);
        $this->assertStringContainsString('Motivo: Colaborador desistiu', Aviso::where('user_id', $this->colaborador->id)->latest('id')->first()->texto);
    }

    public function test_cancelar_aprovado_com_compra_feita_mantem_o_orcamento(): void
    {
        $r = $this->pedidoVoucher();

        $this->servico()->cancelarAprovado($r, $this->admin, 'Colaborador desistiu', true);

        $this->assertSame(20000, app(Orcamento::class)->usado(2026, 11));
        $this->assertSame(500, $this->resumo($this->colaborador)->atual);
    }

    public function test_depois_de_cancelar_o_colaborador_pode_pedir_de_novo_na_hora(): void
    {
        $r = $this->pedidoVoucher();
        $this->assertNotNull($this->servico()->podePedir($this->colaborador, $this->produto(10)), 'Antes: limite de 3 meses.');

        $this->servico()->cancelarAprovado($r, $this->admin, 'Desistiu', false);

        $this->assertNull($this->servico()->liberacao($this->colaborador));
        $this->assertNull($this->servico()->podePedir($this->colaborador, $this->produto(10)));
    }

    public function test_nao_cancela_depois_da_entrega(): void
    {
        $r = $this->pedidoVoucher();
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Solicitação do voucher'), $this->admin);
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Entregue ao colaborador'), $this->admin);

        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('já foi entregue ao colaborador e não pode ser cancelado');
        $this->servico()->cancelarAprovado($r, $this->admin, 'Desistiu', false);
    }

    public function test_cancelar_exige_motivo_e_resposta_sobre_a_compra(): void
    {
        $r = $this->pedidoVoucher();

        foreach ([['', false, 'Informe o motivo do cancelamento.'], ['Desistiu', null, 'Informe se a compra já foi feita.']] as [$motivo, $compra, $mensagem]) {
            try {
                $this->servico()->cancelarAprovado($r, $this->admin, $motivo, $compra);
                $this->fail('Deveria recusar.');
            } catch (RegraDeNegocio $e) {
                $this->assertSame($mensagem, $e->getMessage());
            }
        }

        $this->assertSame(Resgate::APROVADO, $r->fresh()->status);
    }

    public function test_admin_nao_cancela_o_proprio_pedido(): void
    {
        $admin = $this->comSaldo(500, User::factory()->admin()->create());
        $proprio = $this->pedidoAprovado($admin, $this->produto(100), $this->admin);

        $this->expectException(RegraDeNegocio::class);
        $this->servico()->cancelarAprovado($proprio, $admin, 'x', false);
    }

    public function test_cancelar_e_desfazer_pela_tela_do_kanban(): void
    {
        $r = $this->pedidoVoucher();
        $this->servico()->concluirEtapa($r, $this->etapa($r, 'Solicitação do voucher'), $this->admin);
        $this->entrarComo($this->admin);

        Livewire::test(Kanban::class)
            ->call('abrir', $r->id)
            ->assertSee('Desfazer')
            ->call('desfazerEtapa', $this->etapa($r, 'Solicitação do voucher')->id)
            ->assertSet('erro', null)
            ->assertSee('Cancelar pedido')
            ->set('motivoCancelamento', 'Colaborador desistiu')
            ->call('cancelarAprovado')
            ->assertSet('erro', 'Informe se a compra já foi feita.')
            ->set('compraRealizada', 'nao')
            ->call('cancelarAprovado')
            ->assertSet('erro', null);

        $this->assertSame(Resgate::CANCELADO, $r->fresh()->status);
    }
}
