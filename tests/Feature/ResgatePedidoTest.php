<?php

namespace Tests\Feature;

use App\Exceptions\RegraDeNegocio;
use App\Models\Resgate;
use App\Models\User;
use App\Notifications\NovoPedido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\MontaResgates;
use Tests\TestCase;

/**
 * Pedido, reserva, limites e cancelamento pelo colaborador (ESCOPO 2.6 itens 1, 2, 8 e 12; S-39, S-42, S-43).
 */
class ResgatePedidoTest extends TestCase
{
    use MontaResgates, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
    }

    private function recusa(User $user, $produto): string
    {
        try {
            $this->servico()->pedir($user, $produto);
        } catch (RegraDeNegocio $e) {
            return $e->getMessage();
        }

        $this->fail('O pedido deveria ter sido recusado.');
    }

    public function test_pedido_reserva_o_preco_sem_mudar_o_atual(): void
    {
        $user = $this->comSaldo(500);

        $resgate = $this->servico()->pedir($user, $this->produto(300));

        $this->assertSame(Resgate::PENDENTE, $resgate->status);
        $resumo = $this->resumo($user);
        $this->assertSame(500, $resumo->atual);
        $this->assertSame(300, $resumo->reservado);
        $this->assertSame(200, $resumo->disponivel());
        $this->assertDatabaseHas('auditoria', ['acao' => 'resgate_pedido', 'user_id' => $user->id]);
    }

    public function test_sem_disponivel_suficiente_mostra_quantas_moedas_faltam(): void
    {
        $user = $this->comSaldo(100);

        $this->assertSame('Faltam 200 moedas.', $this->recusa($user, $this->produto(300)));
        $this->assertSame('Faltam 1 moeda', $this->servico()->podePedir($user, $this->produto(101)));
    }

    public function test_segundo_pedido_com_um_pendente_e_recusado(): void
    {
        $user = $this->comSaldo(1000);
        $this->servico()->pedir($user, $this->produto(100));

        $this->assertSame('Você já tem um pedido esperando o RH.', $this->recusa($user, $this->produto(100)));
    }

    public function test_dois_pedidos_seguidos_nao_passam_os_dois(): void
    {
        // Simulação da concorrência: o segundo pedido chega logo depois do primeiro.
        // Em produção, o lockForUpdate no usuário enfileira os dois (S-39).
        $user = $this->comSaldo(300);
        $a = $this->produto(300);
        $b = $this->produto(300);

        $this->servico()->pedir($user, $a);
        $this->recusa($user, $b);

        $this->assertSame(1, Resgate::where('user_id', $user->id)->count());
        $this->assertSame(0, $this->resumo($user)->disponivel());
    }

    public function test_limite_de_3_meses_a_partir_da_aprovacao(): void
    {
        $user = $this->comSaldo(2000);
        $this->travelTo('2026-01-10 09:00');
        $this->pedidoAprovado($user, $this->produto(100), $this->admin);

        $this->travelTo('2026-04-09 18:00');
        $this->assertSame('Você pode pedir de novo a partir de 10/04/2026.', $this->recusa($user, $this->produto(100)));

        $this->travelTo('2026-04-10 08:00');
        $this->assertSame(Resgate::PENDENTE, $this->servico()->pedir($user, $this->produto(100))->status);
    }

    public function test_limite_no_fim_do_mes_nao_pula_de_mes(): void
    {
        $user = $this->comSaldo(2000);
        $this->travelTo('2026-11-30 09:00');
        $this->pedidoAprovado($user, $this->produto(100), $this->admin);
        $this->assertSame('2027-02-28', $this->servico()->liberacao($user)->toDateString());

        $this->travelTo('2027-02-27 09:00');
        $this->recusa($user, $this->produto(100));
        $this->travelTo('2027-02-28 09:00');
        $this->servico()->pedir($user, $this->produto(100));

        // Ano bissexto: 30/11/2027 → 29/02/2028.
        $outro = $this->comSaldo(2000);
        $this->travelTo('2027-11-30 09:00');
        $this->pedidoAprovado($outro, $this->produto(100), $this->admin);
        $this->assertSame('2028-02-29', $this->servico()->liberacao($outro)->toDateString());
    }

    public function test_reprovado_e_cancelado_nao_contam_no_limite(): void
    {
        $user = $this->comSaldo(1000);

        $r1 = $this->servico()->pedir($user, $this->produto(100));
        $this->servico()->reprovar($r1, $this->admin, 'Fora de linha');
        $r2 = $this->servico()->pedir($user, $this->produto(100));
        $this->servico()->cancelarPeloColaborador($r2, $user);

        $this->assertNull($this->servico()->liberacao($user));
        $this->assertNull($this->servico()->podePedir($user, $this->produto(100)));
    }

    public function test_estoque_reservado_esgotado_e_devolvido(): void
    {
        $produto = $this->produto(100, estoque: 1);
        $a = $this->comSaldo(500);
        $b = $this->comSaldo(500);

        $pedidoA = $this->servico()->pedir($a, $produto);
        $this->assertSame(0, $produto->fresh()->estoque);
        $this->assertSame('Esgotado.', $this->recusa($b, $produto->fresh()));

        $this->servico()->reprovar($pedidoA, $this->admin, 'Sem estoque no fornecedor');
        $this->assertSame(1, $produto->fresh()->estoque);
        $this->servico()->pedir($b, $produto->fresh());
        $this->assertSame(0, $produto->fresh()->estoque);
    }

    public function test_preco_fica_congelado_no_pedido(): void
    {
        $user = $this->comSaldo(1000);
        $produto = $this->produto(300, '150.00');
        $resgate = $this->servico()->pedir($user, $produto);

        $produto->update(['valor_moedas' => 999, 'valor_real' => '999.99']);

        $resgate->refresh();
        $this->assertSame(300, $resgate->preco_moedas);
        $this->assertSame('150.00', (string) $resgate->valor_real);
        $this->assertSame(300, $this->resumo($user)->reservado);
    }

    public function test_produto_inativo_nao_pode_ser_pedido(): void
    {
        $produto = $this->produto(100);
        $produto->update(['ativo' => false]);

        $this->assertSame('Este produto não está mais disponível.', $this->recusa($this->comSaldo(500), $produto));
    }

    public function test_cancelamento_pelo_colaborador_so_dono_e_so_pendente(): void
    {
        $dono = $this->comSaldo(500);
        $produto = $this->produto(100, estoque: 3);
        $resgate = $this->servico()->pedir($dono, $produto);

        try {
            $this->servico()->cancelarPeloColaborador($resgate, User::factory()->create());
            $this->fail('Outra pessoa não pode cancelar.');
        } catch (RegraDeNegocio $e) {
            $this->assertSame('Pedido não encontrado.', $e->getMessage());
        }

        $this->servico()->cancelarPeloColaborador($resgate, $dono);
        $this->assertSame(Resgate::CANCELADO, $resgate->fresh()->status);
        $this->assertSame(0, $this->resumo($dono)->reservado);
        $this->assertSame(3, $produto->fresh()->estoque);

        $aprovado = $this->pedidoAprovado($dono, $this->produto(100), $this->admin);
        $this->expectException(RegraDeNegocio::class);
        $this->servico()->cancelarPeloColaborador($aprovado, $dono);
    }

    public function test_admins_recebem_email_sem_cpf_e_quem_pediu_nao(): void
    {
        $outroAdmin = User::factory()->admin()->create();
        $adminQuePede = $this->comSaldo(500, User::factory()->admin()->create());

        $this->servico()->pedir($adminQuePede, $this->produto(100));

        Notification::assertSentTo([$this->admin, $outroAdmin], NovoPedido::class, function (NovoPedido $n, $canais, $admin) use ($adminQuePede) {
            $email = $n->toMail($admin);
            $texto = implode(' ', $email->introLines);

            return $email->subject === 'Novo pedido no Gestor Moedas'
                && str_contains($texto, $adminQuePede->nome)
                && ! str_contains($texto, $adminQuePede->cpf);
        });
        Notification::assertNotSentTo($adminQuePede, NovoPedido::class);
    }
}
