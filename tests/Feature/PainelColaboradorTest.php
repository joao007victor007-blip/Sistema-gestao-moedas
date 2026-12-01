<?php

namespace Tests\Feature;

use App\Livewire\Colaborador\Avisos as TelaAvisos;
use App\Livewire\Colaborador\Inicio;
use App\Livewire\Colaborador\Loja;
use App\Livewire\Colaborador\Pedido;
use App\Livewire\Colaborador\Pedidos;
use App\Models\Aviso;
use App\Models\Resgate;
use App\Models\User;
use App\Services\Movimentacoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\MontaResgates;
use Tests\TestCase;

/**
 * Painel do colaborador (Moedas Horizonte): Início, Loja, Meus pedidos e Avisos
 * (ESCOPO seção 5; S-30, S-56, S-57).
 */
class PainelColaboradorTest extends TestCase
{
    use MontaResgates, RefreshDatabase;

    private User $admin;

    private User $colaborador;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo('2026-11-20 10:00');
        $this->admin = User::factory()->admin()->create();
        $this->colaborador = $this->comSaldo(120, User::factory()->create(['nome' => 'Carlos Fictício']));
        $this->entrarComo($this->colaborador);
    }

    // ------------------------------------------------------------ páginas

    public function test_paginas_abrem_para_o_colaborador(): void
    {
        $this->get('/')->assertOk()->assertSeeLivewire(Inicio::class);
        $this->get('/loja')->assertOk()->assertSeeLivewire(Loja::class);
        $this->get('/pedidos')->assertOk()->assertSeeLivewire(Pedidos::class);
        $this->get('/avisos')->assertOk()->assertSeeLivewire(TelaAvisos::class);
    }

    // ------------------------------------------------------------ início

    public function test_inicio_mostra_saldo_separado_e_disponivel(): void
    {
        $this->servico()->pedir($this->colaborador, $this->produto(50));

        Livewire::test(Inicio::class)
            ->assertSee('Você tem')
            ->assertSeeHtml('120 <span')
            ->assertSee('Separado para seu pedido')
            ->assertSee('Disponível para trocar');
    }

    public function test_saldo_negativo_e_explicado(): void
    {
        $user = $this->comSaldo(-5);
        $this->entrarComo($user);

        Livewire::test(Inicio::class)->assertSee('Seu saldo está negativo em 5 moedas');
    }

    public function test_extrato_com_sinal_cor_filtros_e_correcao(): void
    {
        $mov = app(Movimentacoes::class);
        $mov->lancar($this->colaborador, ['tipo' => 'credito', 'valor' => '20', 'motivo' => 'Elogio do cliente'], $this->admin);
        $engano = $mov->lancar($this->colaborador, ['tipo' => 'debito', 'valor' => '15', 'motivo' => 'Advertência verbal'], $this->admin);
        $mov->estornar($engano, 'Lançado por engano', $this->admin);
        Aviso::query()->update(['lido_em' => now()]); // confere só o extrato, não os avisos novos

        Livewire::test(Inicio::class)
            ->assertSee('Elogio do cliente')->assertSee('+20')
            ->assertSee('Advertência verbal')->assertSee('−15')
            ->assertSee('Correção: Advertência verbal')
            ->assertDontSee('Estorno')
            ->set('tipo', 'saidas')
            ->assertSee('Advertência verbal')->assertDontSee('Elogio do cliente')
            ->set('tipo', 'entradas')
            // A correção (+15) é uma entrada; a advertência original (−15) não aparece.
            ->assertSee('Elogio do cliente')->assertSee('Correção: Advertência verbal')
            ->assertDontSee('>Advertência verbal</p>', false);
    }

    public function test_extrato_por_periodo(): void
    {
        $this->travelTo('2026-01-10 10:00');
        app(Movimentacoes::class)->lancar($this->colaborador, ['tipo' => 'credito', 'valor' => '5', 'motivo' => 'Antigo de janeiro'], $this->admin);
        $this->travelTo('2026-11-20 10:00');
        Aviso::query()->update(['lido_em' => now()]); // confere só o extrato, não os avisos novos

        Livewire::test(Inicio::class)
            ->assertDontSee('Antigo de janeiro')
            ->set('periodo', '12meses')
            ->assertSee('Antigo de janeiro')
            ->set('periodo', 'mes')
            ->assertDontSee('Antigo de janeiro');
    }

    public function test_extrato_mostra_so_as_proprias_moedas(): void
    {
        $outro = User::factory()->create();
        app(Movimentacoes::class)->lancar($outro, ['tipo' => 'credito', 'valor' => '77', 'motivo' => 'Segredo do outro'], $this->admin);

        Livewire::test(Inicio::class)->assertDontSee('Segredo do outro');
    }

    // ------------------------------------------------------------ loja

    public function test_loja_mostra_o_motivo_de_cada_bloqueio(): void
    {
        $caro = $this->produto(150);
        $esgotado = $this->produto(10, estoque: 0);
        $inativo = $this->produto(10);
        $inativo->update(['ativo' => false]);

        Livewire::test(Loja::class)
            ->assertSee($caro->nome)->assertSee('Faltam 30 moedas')
            ->assertSee('Esgotado')
            ->assertDontSee($inativo->nome);

        $this->servico()->pedir($this->colaborador, $this->produto(10));
        Livewire::test(Loja::class)->assertSee('Você já tem um pedido esperando o RH');
    }

    public function test_loja_mostra_a_data_de_liberacao(): void
    {
        $this->travelTo('2026-03-15 10:00');
        $this->pedidoAprovado($this->colaborador, $this->produto(10), $this->admin);
        $this->travelTo('2026-04-01 10:00');

        Livewire::test(Loja::class)->assertSee('Você pode pedir de novo a partir de 15/06/2026');
    }

    public function test_pedir_pela_loja_com_confirmacao(): void
    {
        $produto = $this->produto(50);

        Livewire::test(Loja::class)
            ->call('ver', $produto->id)
            ->assertSee('Quero trocar')
            ->call('querTrocar')
            ->assertSet('passo', 'confirmar')
            ->assertSee('Depois do pedido, ficam')
            ->assertSee('70 moedas')
            ->call('confirmar')
            ->assertRedirect(route('pedidos'));

        $this->assertSame(1, Resgate::where('user_id', $this->colaborador->id)->where('status', 'pendente')->count());
        $this->assertSame(50, $this->resumo($this->colaborador)->reservado);
        $this->get('/pedidos')->assertSee('Pedido enviado! Acompanhe em Meus pedidos.');
    }

    public function test_quero_trocar_bloqueado_mostra_o_motivo(): void
    {
        $produto = $this->produto(500);

        Livewire::test(Loja::class)
            ->call('ver', $produto->id)
            ->call('querTrocar')
            ->assertSet('passo', 'detalhe')
            ->assertSet('erro', 'Faltam 380 moedas.');
    }

    // ------------------------------------------------------------ meus pedidos

    public function test_lista_so_os_proprios_pedidos_com_situacao_simples(): void
    {
        $meu = $this->servico()->pedir($this->colaborador, $this->produto(10));
        $doOutro = $this->servico()->pedir($this->comSaldo(500), $this->produto(10));

        Livewire::test(Pedidos::class)
            ->assertSee($meu->produto->nome)
            ->assertSee('Esperando o RH')
            ->assertDontSee($doOutro->produto->nome);
    }

    public function test_pedido_de_outra_pessoa_da_404(): void
    {
        $doOutro = $this->servico()->pedir($this->comSaldo(500), $this->produto(10));

        $this->get('/pedidos/'.$doOutro->id)->assertNotFound();
    }

    public function test_detalhe_mostra_comentario_visivel_e_esconde_nota_interna(): void
    {
        $resgate = $this->pedidoAprovado($this->colaborador, $this->produto(10, fornecedor: $this->fornecedor(['Solicitado ao fornecedor'])), $this->admin);
        $this->servico()->comentar($resgate, $this->admin, 'Chega na sexta-feira.');
        $this->servico()->comentar($resgate, $this->admin, 'Fornecedor cobrou a mais, ver com financeiro.', true);

        $this->get('/pedidos/'.$resgate->id)
            ->assertOk()
            ->assertSee('Chega na sexta-feira.')
            ->assertDontSee('Fornecedor cobrou a mais')
            ->assertDontSee('Solicitado ao fornecedor')
            ->assertSee('Aprovado: o RH está providenciando');
    }

    public function test_detalhe_de_pedido_nao_aprovado_mostra_o_motivo(): void
    {
        $resgate = $this->servico()->pedir($this->colaborador, $this->produto(10));
        $this->servico()->reprovar($resgate, $this->admin, 'Produto fora de linha');

        $this->get('/pedidos/'.$resgate->id)->assertSee('Não aprovado')->assertSee('Produto fora de linha');
    }

    public function test_cancelar_pela_tela_so_enquanto_espera_o_rh(): void
    {
        $resgate = $this->servico()->pedir($this->colaborador, $this->produto(10));

        Livewire::test(Pedido::class, ['resgate' => $resgate->id])
            ->assertSee('Cancelar pedido')
            ->call('cancelar')
            ->assertSet('erro', null)
            ->assertDontSee('Cancelar pedido</button>', false);

        $this->assertSame(Resgate::CANCELADO, $resgate->fresh()->status);

        $aprovado = $this->pedidoAprovado($this->comSaldo(500, $this->colaborador), $this->produto(10), $this->admin);
        Livewire::test(Pedido::class, ['resgate' => $aprovado->id])
            ->assertDontSee('Cancelar pedido')
            ->call('cancelar')
            ->assertSet('erro', 'Só dá para cancelar um pedido que ainda está esperando o RH.');
    }

    // ------------------------------------------------------------ avisos

    public function test_sino_conta_e_abrir_a_lista_marca_como_lidos(): void
    {
        $this->servico()->pedir($this->colaborador, $r = $this->produto(10));
        $resgate = Resgate::where('user_id', $this->colaborador->id)->sole();
        $this->servico()->reprovar($resgate, $this->admin, 'Sem estoque');
        app(Movimentacoes::class)->lancar($this->colaborador, ['tipo' => 'credito', 'valor' => '3', 'motivo' => 'Pontualidade'], $this->admin);

        $this->get('/')->assertSee('2 avisos novos');

        $this->get('/avisos')->assertOk()->assertSee('Você ganhou 3 moedas: Pontualidade')->assertSee('Novo');
        $this->assertSame(0, Aviso::where('user_id', $this->colaborador->id)->whereNull('lido_em')->count());
        $this->get('/')->assertDontSee('avisos novos');
    }

    public function test_cada_aviso_leva_a_tela_relacionada(): void
    {
        $resgate = $this->servico()->pedir($this->colaborador, $this->produto(10));
        $this->servico()->reprovar($resgate, $this->admin, 'x');
        app(Movimentacoes::class)->lancar($this->colaborador, ['tipo' => 'credito', 'valor' => '3', 'motivo' => 'Pontualidade'], $this->admin);

        $links = Aviso::where('user_id', $this->colaborador->id)->orderBy('id')->pluck('link')->all();
        $this->assertSame(['/pedidos/'.$resgate->id, '/'], $links);
    }
}
