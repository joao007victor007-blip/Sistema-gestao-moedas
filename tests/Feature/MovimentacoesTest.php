<?php

namespace Tests\Feature;

use App\Exceptions\RegraDeNegocio;
use App\Livewire\Gestor\Movimentacoes as TelaMovimentacoes;
use App\Models\Acao;
use App\Models\Aviso;
use App\Models\Movimentacao;
use App\Models\User;
use App\Services\Movimentacoes;
use App\Services\Saldo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Movimentações manuais para um colaborador (ESCOPO 2.5; S-31, S-44, S-53).
 */
class MovimentacoesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Acao $elogio;

    private Acao $advertencia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->entrarComo($this->admin);
        $this->elogio = Acao::create(['nome' => 'Elogio do cliente', 'tipo' => 'credito', 'valor' => 20]);
        $this->advertencia = Acao::create(['nome' => 'Advertência verbal', 'tipo' => 'debito', 'valor' => 15]);
    }

    private function servico(): Movimentacoes
    {
        return app(Movimentacoes::class);
    }

    private function saldo(User $user): int
    {
        return app(Saldo::class)->de($user)->atual;
    }

    public function test_credito_por_acao(): void
    {
        $user = User::factory()->create();

        $mov = $this->servico()->lancar($user, ['acao_id' => $this->elogio->id, 'observacao' => 'Obra Centro'], $this->admin);

        $this->assertSame(20, $mov->valor);
        $this->assertSame('acao', $mov->origem);
        $this->assertSame('Elogio do cliente', $mov->descricao);
        $this->assertSame('Obra Centro', $mov->observacao);
        $this->assertSame($this->admin->id, $mov->autor_id);
        $this->assertSame(20, $this->saldo($user));
    }

    public function test_debito_por_acao_e_saldo_pode_ficar_negativo(): void
    {
        $user = User::factory()->create();

        $this->servico()->lancar($user, ['acao_id' => $this->advertencia->id], $this->admin);

        $this->assertSame(-15, $this->saldo($user));
    }

    public function test_outro_motivo_exige_tipo_valor_e_motivo(): void
    {
        $user = User::factory()->create();

        foreach ([
            [['tipo' => 'credito', 'valor' => '10', 'motivo' => ''], 'Em "Outro motivo", o motivo é obrigatório.'],
            [['tipo' => 'credito', 'valor' => '', 'motivo' => 'Mutirão'], 'O valor precisa ser um número inteiro entre 1 e 100.000.'],
            [['tipo' => 'credito', 'valor' => '0', 'motivo' => 'Mutirão'], 'O valor precisa ser um número inteiro entre 1 e 100.000.'],
            [['tipo' => 'credito', 'valor' => '100001', 'motivo' => 'Mutirão'], 'O valor precisa ser um número inteiro entre 1 e 100.000.'],
            [['tipo' => 'credito', 'valor' => '2.5', 'motivo' => 'Mutirão'], 'O valor precisa ser um número inteiro entre 1 e 100.000.'],
            [['valor' => '10', 'motivo' => 'Mutirão'], 'Escolha uma ação ou, em "Outro motivo", informe se é crédito ou débito.'],
        ] as [$dados, $mensagem]) {
            try {
                $this->servico()->lancar($user, $dados, $this->admin);
                $this->fail('Deveria recusar: '.json_encode($dados));
            } catch (RegraDeNegocio $e) {
                $this->assertSame($mensagem, $e->getMessage());
            }
        }

        $mov = $this->servico()->lancar($user, ['tipo' => 'debito', 'valor' => '30', 'motivo' => 'Ferramenta perdida'], $this->admin);
        $this->assertSame(-30, $mov->valor);
        $this->assertSame('outro_motivo', $mov->origem);
        $this->assertSame('Ferramenta perdida', $mov->descricao);
    }

    public function test_admin_nao_lanca_para_si_mesmo_no_servico(): void
    {
        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('Você não pode lançar moedas para o seu próprio saldo.');

        $this->servico()->lancar($this->admin, ['acao_id' => $this->elogio->id], $this->admin);
    }

    public function test_nao_lanca_para_inativo(): void
    {
        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('Este colaborador está inativo: não é possível movimentar o saldo.');

        $this->servico()->lancar(User::factory()->inativo()->create(), ['acao_id' => $this->elogio->id], $this->admin);
    }

    public function test_acao_inativa_nao_pode_ser_usada(): void
    {
        $this->elogio->update(['ativa' => false]);

        $this->expectException(RegraDeNegocio::class);
        $this->servico()->lancar(User::factory()->create(), ['acao_id' => $this->elogio->id], $this->admin);
    }

    public function test_textos_sem_html_e_ate_500_caracteres(): void
    {
        $user = User::factory()->create();

        $mov = $this->servico()->lancar($user, ['tipo' => 'credito', 'valor' => '5', 'motivo' => '<b>Ajuda</b> <script>x</script>no canteiro'], $this->admin);
        $this->assertSame('Ajuda xno canteiro', $mov->descricao);

        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('A observação pode ter no máximo 500 caracteres.');
        $this->servico()->lancar($user, ['acao_id' => $this->elogio->id, 'observacao' => str_repeat('a', 501)], $this->admin);
    }

    public function test_cada_movimentacao_gera_aviso_e_auditoria(): void
    {
        $user = User::factory()->create();

        $this->servico()->lancar($user, ['acao_id' => $this->elogio->id], $this->admin);
        $this->servico()->lancar($user, ['acao_id' => $this->advertencia->id], $this->admin);

        $this->assertSame(
            ['Você ganhou 20 moedas: Elogio do cliente', 'Foram descontadas 15 moedas: Advertência verbal'],
            Aviso::where('user_id', $user->id)->orderBy('id')->pluck('texto')->all(),
        );
        $this->assertSame(2, \App\Models\RegistroAuditoria::where('acao', 'movimentacao_lancada')->where('user_id', $this->admin->id)->count());
    }

    public function test_tela_um_colaborador_com_previa_e_confirmacao(): void
    {
        $user = User::factory()->create(['nome' => 'Colaborador Alvo']);

        Livewire::test(TelaMovimentacoes::class)
            ->set('busca', 'Alvo')
            ->assertSee('Colaborador Alvo')
            ->call('escolher', $user->id)
            ->assertSee($user->cpf_mascarado)
            ->set('acaoId', (string) $this->elogio->id)
            ->assertSee('+20 moedas')
            ->call('verPrevia')
            ->assertSet('emPrevia', true)
            ->assertSee('Saldo depois')
            ->call('confirmar')
            ->assertSet('erro', null)
            ->assertSet('aviso', 'Movimentação lançada.');

        $this->assertSame(20, $this->saldo($user));
    }

    public function test_busca_mostra_o_cargo_do_colaborador(): void
    {
        // Pedido do RH (01/12/2026): na busca aparece o cargo, não o setor.
        $cargo = \App\Models\Cargo::create(['nome' => 'Mestre de obras']);
        $setor = \App\Models\Setor::create(['nome' => 'Setor Escondido']);
        User::factory()->create(['nome' => 'Adeildo Fictício', 'cargo_id' => $cargo->id, 'setor_id' => $setor->id]);

        Livewire::test(TelaMovimentacoes::class)
            ->set('busca', 'Adeil')
            ->assertSee('Adeildo Fictício')
            ->assertSee('Mestre de obras')
            ->assertDontSee('Setor Escondido');
    }

    public function test_admin_nao_aparece_na_propria_busca_nem_pode_ser_escolhido(): void
    {
        Livewire::test(TelaMovimentacoes::class)
            ->set('busca', $this->admin->nome)
            ->assertDontSee($this->admin->cpf_mascarado)
            ->call('escolher', $this->admin->id)
            ->assertNotFound();
    }

    public function test_tela_mostra_debito_em_vermelho_com_sinal_de_menos(): void
    {
        $user = User::factory()->create();

        Livewire::test(TelaMovimentacoes::class)
            ->call('escolher', $user->id)
            ->set('acaoId', (string) $this->advertencia->id)
            ->assertSee('−15 moedas')
            ->assertSeeHtml('text-saida');
    }

    public function test_colaborador_nao_usa_a_tela(): void
    {
        $this->entrarComo(User::factory()->create());

        Livewire::test(TelaMovimentacoes::class)->assertForbidden();
        $this->get('/gestor/movimentacoes')->assertForbidden();
    }

    public function test_tempo_de_empresa_nao_pode_ser_lancado_a_mao(): void
    {
        $this->expectException(RegraDeNegocio::class);

        $this->servico()->lancar(User::factory()->create(), ['acao_id' => Acao::sistema('tempo_empresa')->id], $this->admin);
    }

    public function test_movimentacao_guarda_o_valor_da_epoca(): void
    {
        $user = User::factory()->create();
        $this->servico()->lancar($user, ['acao_id' => $this->elogio->id], $this->admin);

        $this->elogio->update(['valor' => 99]);

        $this->assertSame(20, Movimentacao::where('user_id', $user->id)->sole()->valor);
    }
}
