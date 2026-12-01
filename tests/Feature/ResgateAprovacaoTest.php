<?php

namespace Tests\Feature;

use App\Exceptions\RegraDeNegocio;
use App\Models\Aviso;
use App\Models\Movimentacao;
use App\Models\Resgate;
use App\Models\User;
use App\Services\Orcamento;
use App\Services\Produtos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\MontaResgates;
use Tests\TestCase;

/**
 * Aprovação, orçamento, fila flexível, reprovação e conflito de interesse
 * (ESCOPO 2.6 itens 3 a 7 e 11; S-32, S-40, S-41).
 */
class ResgateAprovacaoTest extends TestCase
{
    use MontaResgates, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo('2026-11-15 10:00');
        $this->admin = User::factory()->admin()->create();
    }

    public function test_aprovacao_cria_debito_do_preco_congelado_e_consome_o_orcamento(): void
    {
        $this->orcamento('1000.00');
        $user = $this->comSaldo(500);
        $resgate = $this->servico()->pedir($user, $this->produto(300, '250.00'));

        $this->servico()->aprovar($resgate, $this->admin);

        $resgate->refresh();
        $this->assertSame(Resgate::APROVADO, $resgate->status);
        $this->assertSame([2026, 11], [$resgate->orcamento_ano, $resgate->orcamento_mes]);
        $this->assertSame($this->admin->id, $resgate->aprovado_por);

        $debito = Movimentacao::where('resgate_id', $resgate->id)->sole();
        $this->assertSame(-300, $debito->valor);
        $this->assertSame('resgate', $debito->origem);

        $resumo = $this->resumo($user);
        $this->assertSame([200, 0, 200], [$resumo->atual, $resumo->reservado, $resumo->disponivel()]);

        $orc = app(Orcamento::class);
        $this->assertSame(25000, $orc->usado(2026, 11));
        $this->assertSame(75000, $orc->disponivel(2026, 11));

        $this->assertSame('Seu pedido foi aprovado: '.$resgate->produto->nome.'. O RH está providenciando.', Aviso::where('user_id', $user->id)->latest('id')->first()->texto);
    }

    public function test_nao_aprova_se_nao_couber_no_orcamento(): void
    {
        $this->orcamento('100.00');
        $resgate = $this->servico()->pedir($this->comSaldo(500), $this->produto(300, '150.00'));

        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('Não cabe no orçamento de 11/2026: o pedido custa R$ 150,00 e o disponível é R$ 100,00.');
        $this->servico()->aprovar($resgate, $this->admin);
    }

    public function test_mes_sem_orcamento_nao_aprova(): void
    {
        $resgate = $this->servico()->pedir($this->comSaldo(500), $this->produto(100, '10.00'));

        $this->expectException(RegraDeNegocio::class);
        $this->servico()->aprovar($resgate, $this->admin);
    }

    public function test_dois_admins_aprovando_nao_estouram_o_orcamento(): void
    {
        // Simulação: a segunda aprovação chega depois da primeira. Em produção,
        // o lockForUpdate no orçamento do mês as enfileira (S-40).
        $this->orcamento('150.00');
        $outroAdmin = User::factory()->admin()->create();
        $r1 = $this->servico()->pedir($this->comSaldo(500), $this->produto(100, '100.00'));
        $r2 = $this->servico()->pedir($this->comSaldo(500), $this->produto(100, '100.00'));

        $this->servico()->aprovar($r1, $this->admin);

        try {
            $this->servico()->aprovar($r2, $outroAdmin);
            $this->fail('A segunda aprovação estouraria o orçamento.');
        } catch (RegraDeNegocio) {
        }

        $this->assertSame(10000, app(Orcamento::class)->usado(2026, 11));
        $this->assertSame(Resgate::PENDENTE, $r2->fresh()->status);
    }

    public function test_fila_flexivel_e_virada_do_mes(): void
    {
        $this->orcamento('100.00');
        $this->orcamento('500.00', 2026, 12);
        $antigo = $this->servico()->pedir($this->comSaldo(500), $this->produto(100, '150.00'));
        $this->travel(1)->hours();
        $novo = $this->servico()->pedir($this->comSaldo(500), $this->produto(100, '50.00'));

        $fila = $this->servico()->fila()->keyBy(fn ($i) => $i['resgate']->id);
        $this->assertFalse($fila[$antigo->id]['cabe']);
        $this->assertTrue($fila[$novo->id]['cabe']);
        $this->assertTrue($fila[$novo->id]['sugerido']);
        $this->assertSame([1, 2], [$fila[$antigo->id]['posicao'], $fila[$novo->id]['posicao']]);

        // O mais novo, que cabe, pode ser aprovado antes do mais antigo.
        $this->servico()->aprovar($novo, $this->admin);

        // Na virada do mês, o antigo passa a caber com o novo orçamento, sem nenhuma ação.
        $this->travelTo('2026-12-01 08:00');
        $item = $this->servico()->fila()->first();
        $this->assertSame($antigo->id, $item['resgate']->id);
        $this->assertTrue($item['cabe']);
        $this->assertTrue($item['sugerido']);
    }

    public function test_sobra_do_mes_nao_passa_para_o_seguinte(): void
    {
        $this->orcamento('1000.00');
        $this->pedidoAprovado($this->comSaldo(500), $this->produto(100, '100.00'), $this->admin);

        $orc = app(Orcamento::class);
        $this->assertSame(90000, $orc->disponivel(2026, 11));
        $this->assertSame(0, $orc->disponivel(2026, 12));
    }

    public function test_orcamento_nao_pode_ficar_abaixo_do_usado(): void
    {
        $this->orcamento('1000.00');
        $this->pedidoAprovado($this->comSaldo(500), $this->produto(100, '400.00'), $this->admin);

        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('não pode ser menor que o já usado no mês (R$ 400,00)');
        app(Orcamento::class)->definir(2026, 11, '399,99');
    }

    public function test_reprovacao_exige_motivo_e_libera_a_reserva(): void
    {
        $user = $this->comSaldo(500);
        $resgate = $this->servico()->pedir($user, $this->produto(300));

        try {
            $this->servico()->reprovar($resgate, $this->admin, '  ');
            $this->fail('Motivo é obrigatório.');
        } catch (RegraDeNegocio $e) {
            $this->assertSame('Informe o motivo da reprovação.', $e->getMessage());
        }

        $this->servico()->reprovar($resgate, $this->admin, 'Produto fora de linha');

        $resgate->refresh();
        $this->assertSame(Resgate::REPROVADO, $resgate->status);
        $this->assertSame('Produto fora de linha', $resgate->motivo_reprovacao);
        $this->assertSame(500, $this->resumo($user)->disponivel());
        $this->assertStringContainsString('Motivo: Produto fora de linha', Aviso::where('user_id', $user->id)->latest('id')->first()->texto);
    }

    public function test_transicoes_invalidas_sao_recusadas(): void
    {
        $resgate = $this->pedidoAprovado($this->comSaldo(500), $this->produto(100), $this->admin);

        foreach (['aprovar' => fn () => $this->servico()->aprovar($resgate, $this->admin),
            'reprovar' => fn () => $this->servico()->reprovar($resgate, $this->admin, 'x')] as $acao => $chamada) {
            try {
                $chamada();
                $this->fail("{$acao} de um aprovado deveria falhar.");
            } catch (RegraDeNegocio $e) {
                $this->assertSame('Este pedido não está mais pendente.', $e->getMessage());
            }
        }

        $this->assertFalse($resgate->podeIrPara(Resgate::PENDENTE));
        $this->assertFalse($resgate->podeIrPara(Resgate::REPROVADO));
        $this->assertTrue($resgate->podeIrPara(Resgate::ENTREGUE));
    }

    public function test_admin_nao_aprova_reprova_nem_comenta_o_proprio_pedido(): void
    {
        $this->orcamento('1000.00');
        $admin = $this->comSaldo(500, $this->admin);
        $outroAdmin = User::factory()->admin()->create();
        $proprio = $this->servico()->pedir($admin, $this->produto(100));

        foreach ([
            fn () => $this->servico()->aprovar($proprio, $admin),
            fn () => $this->servico()->reprovar($proprio, $admin, 'x'),
            fn () => $this->servico()->comentar($proprio, $admin, 'oi'),
        ] as $chamada) {
            try {
                $chamada();
                $this->fail('Conflito de interesse deveria ser recusado.');
            } catch (RegraDeNegocio $e) {
                $this->assertSame('Você não pode aprovar, reprovar, avançar nem comentar o seu próprio pedido.', $e->getMessage());
            }
        }

        $this->servico()->aprovar($proprio, $outroAdmin);
        $this->assertSame(Resgate::APROVADO, $proprio->fresh()->status);
    }

    public function test_produto_com_pedido_nao_pode_ser_excluido(): void
    {
        $produto = $this->produto(100);
        $this->servico()->pedir($this->comSaldo(500), $produto);

        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('Este produto já tem pedidos e não pode ser excluído. Você pode inativá-lo.');
        app(Produtos::class)->excluir($produto);
    }
}
