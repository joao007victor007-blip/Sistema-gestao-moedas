<?php

namespace Tests\Feature;

use App\Exceptions\RegraDeNegocio;
use App\Livewire\Gestor\Saldos\Historico;
use App\Models\Acao;
use App\Models\Aviso;
use App\Models\Movimentacao;
use App\Models\User;
use App\Services\Movimentacoes;
use App\Services\Saldo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Estorno (ESCOPO 2.1 e 2.5; S-31, S-38).
 */
class EstornoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $colaborador;

    private Movimentacao $credito;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->entrarComo($this->admin);
        $this->colaborador = User::factory()->create();
        $acao = Acao::create(['nome' => 'Elogio', 'tipo' => 'credito', 'valor' => 30]);
        app(Movimentacoes::class)->lancar($this->colaborador, ['tipo' => 'credito', 'valor' => '50', 'motivo' => 'Entrada'], $this->admin);
        $this->credito = app(Movimentacoes::class)->lancar($this->colaborador, ['acao_id' => $acao->id], $this->admin);
    }

    public function test_estorno_inverte_o_valor_e_liga_a_original(): void
    {
        $estorno = app(Movimentacoes::class)->estornar($this->credito, 'Lançado por engano', $this->admin);

        $this->assertSame(-30, $estorno->valor);
        $this->assertSame('estorno', $estorno->origem);
        $this->assertSame($this->credito->id, $estorno->estorno_de_id);
        $this->assertSame('Lançado por engano', $estorno->observacao);
        $this->assertSame('Estorno: Elogio', $estorno->descricao);
        // O colaborador lê "Correção", nunca "estorno".
        $this->assertSame('Foram descontadas 30 moedas: Correção: Elogio', Aviso::latest('id')->first()->texto);
    }

    public function test_par_estornado_nao_conta_no_acumulado_nem_no_usado(): void
    {
        app(Movimentacoes::class)->estornar($this->credito, 'Engano', $this->admin);

        $resumo = app(Saldo::class)->de($this->colaborador);
        $this->assertSame(50, $resumo->acumulado);
        $this->assertSame(0, $resumo->usado);
        $this->assertSame(50, $resumo->atual);
    }

    public function test_nao_pode_estornar_duas_vezes(): void
    {
        app(Movimentacoes::class)->estornar($this->credito, 'Engano', $this->admin);

        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('Esta movimentação já foi estornada.');
        app(Movimentacoes::class)->estornar($this->credito, 'De novo', $this->admin);
    }

    public function test_o_banco_tambem_impede_segundo_estorno(): void
    {
        app(Movimentacoes::class)->estornar($this->credito, 'Engano', $this->admin);

        $this->expectException(UniqueConstraintViolationException::class);
        Movimentacao::create([
            'user_id' => $this->colaborador->id, 'valor' => -30, 'origem' => 'estorno',
            'descricao' => 'Duplicado', 'estorno_de_id' => $this->credito->id,
        ]);
    }

    public function test_estorno_nao_pode_ser_estornado(): void
    {
        $estorno = app(Movimentacoes::class)->estornar($this->credito, 'Engano', $this->admin);

        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('Um estorno não pode ser estornado.');
        app(Movimentacoes::class)->estornar($estorno, 'x', $this->admin);
    }

    public function test_motivo_e_obrigatorio(): void
    {
        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('Informe o motivo do estorno.');
        app(Movimentacoes::class)->estornar($this->credito, '   ', $this->admin);
    }

    public function test_admin_nao_estorna_o_proprio_saldo(): void
    {
        $outroAdmin = User::factory()->admin()->create();
        $doAdmin = app(Movimentacoes::class)->lancar($this->admin, ['tipo' => 'credito', 'valor' => '10', 'motivo' => 'x'], $outroAdmin);

        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('Você não pode estornar para o seu próprio saldo.');
        app(Movimentacoes::class)->estornar($doAdmin, 'Quero desfazer', $this->admin);
    }

    public function test_debito_de_resgate_nao_e_estornado_pelo_historico(): void
    {
        $resgate = Movimentacao::create(['user_id' => $this->colaborador->id, 'valor' => -40, 'origem' => 'resgate', 'descricao' => 'Pedido']);

        $this->expectException(RegraDeNegocio::class);
        app(Movimentacoes::class)->estornar($resgate, 'x', $this->admin);
    }

    public function test_estorno_pela_tela_do_historico(): void
    {
        Livewire::test(Historico::class, ['user' => $this->colaborador])
            ->assertSee('Elogio')
            ->call('abrirEstorno', $this->credito->id)
            ->set('motivoEstorno', 'Duplicado')
            ->call('estornar')
            ->assertSet('erro', null)
            ->assertSee('Estornada em')
            ->assertSee('Estorno da movimentação de');

        $this->assertTrue($this->credito->estorno()->exists());
    }

    public function test_historico_nao_estorna_movimentacao_de_outra_pessoa(): void
    {
        $outro = User::factory()->create();
        $doOutro = app(Movimentacoes::class)->lancar($outro, ['tipo' => 'credito', 'valor' => '5', 'motivo' => 'x'], $this->admin);

        Livewire::test(Historico::class, ['user' => $this->colaborador])
            ->call('abrirEstorno', $doOutro->id)
            ->assertNotFound();
    }
}
