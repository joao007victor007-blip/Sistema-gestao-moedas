<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Valores;
use App\Models\Acao;
use App\Models\Configuracao;
use App\Models\FaixaTempoEmpresa;
use App\Models\Movimentacao;
use App\Models\RegistroAuditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tela Valores: ações, faixas e interruptores (ESCOPO 2.4).
 */
class ValoresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entrarComo(User::factory()->admin()->create());
    }

    public function test_acoes_do_sistema_nascem_com_os_valores_iniciais(): void
    {
        $this->assertSame(50, Acao::sistema('boas_vindas')->valor);
        $this->assertSame(20, Acao::sistema('aniversario')->valor);
        $this->assertTrue(Configuracao::ligada('credito_aniversario'));
        $this->assertTrue(Configuracao::ligada('credito_tempo_empresa'));
    }

    public function test_cria_acao_de_debito_que_aparece_como_menos_15(): void
    {
        Livewire::test(Valores::class)
            ->set('novaNome', 'Advertência verbal')
            ->set('novoTipo', 'debito')
            ->set('novoValor', '15')
            ->call('criarAcao')
            ->assertSet('erro', null)
            ->assertSee('Advertência verbal')
            ->assertSee('−15');

        $acao = Acao::where('nome', 'Advertência verbal')->sole();
        $this->assertSame(-15, $acao->valorComSinal());
        $this->assertDatabaseHas('auditoria', ['acao' => 'acao_criada', 'entidade_id' => $acao->id]);
    }

    public function test_valor_invalido_e_recusado(): void
    {
        Livewire::test(Valores::class)
            ->set('novaNome', 'Teste')
            ->set('novoValor', '0')
            ->call('criarAcao')
            ->assertSet('erro', 'O valor precisa ser um número inteiro entre 1 e 100.000.');

        $this->assertDatabaseMissing('acoes', ['nome' => 'Teste']);
    }

    public function test_acao_do_sistema_nao_pode_ser_excluida_nem_inativada(): void
    {
        $aniversario = Acao::sistema('aniversario');

        Livewire::test(Valores::class)
            ->call('excluirAcao', $aniversario->id)
            ->assertSet('erro', 'As ações do sistema não podem ser excluídas.')
            ->call('alternarAtiva', $aniversario->id)
            ->assertSet('erro', 'As ações do sistema não podem ser inativadas.');

        $this->assertTrue($aniversario->fresh()->ativa);
    }

    public function test_acao_usada_nao_pode_ser_excluida_mas_pode_ser_inativada(): void
    {
        $acao = Acao::create(['nome' => 'Elogio', 'tipo' => 'credito', 'valor' => 10]);
        Movimentacao::create(['user_id' => User::factory()->create()->id, 'valor' => 10, 'origem' => 'acao', 'acao_id' => $acao->id, 'descricao' => 'Elogio']);

        Livewire::test(Valores::class)
            ->call('excluirAcao', $acao->id)
            ->assertSet('erro', 'Esta ação já foi usada em movimentações e não pode ser excluída. Você pode inativá-la.')
            ->call('alternarAtiva', $acao->id)
            ->assertSet('erro', null);

        $this->assertFalse($acao->fresh()->ativa);
    }

    public function test_acao_nao_usada_pode_ser_excluida(): void
    {
        $acao = Acao::create(['nome' => 'Temporária', 'tipo' => 'credito', 'valor' => 5]);

        Livewire::test(Valores::class)->call('excluirAcao', $acao->id)->assertSet('erro', null);

        $this->assertModelMissing($acao);
    }

    public function test_alterar_valor_grava_antes_e_depois_na_auditoria(): void
    {
        $acao = Acao::sistema('boas_vindas');

        Livewire::test(Valores::class)
            ->call('editarAcao', $acao->id)
            ->set('editValor', '60')
            ->call('salvarAcao')
            ->assertSet('erro', null);

        $registro = RegistroAuditoria::where('acao', 'acao_alterada')->sole();
        $this->assertSame(50, $registro->antes['valor']);
        $this->assertSame(60, $registro->depois['valor']);
    }

    public function test_nome_de_acao_do_sistema_nao_muda(): void
    {
        $acao = Acao::sistema('aniversario');

        Livewire::test(Valores::class)
            ->call('editarAcao', $acao->id)
            ->set('editNome', 'Niver')
            ->call('salvarAcao')
            ->assertSet('erro', 'O nome das ações do sistema não pode ser alterado.');
    }

    public function test_faixas_de_tempo_de_empresa_e_faixa_repetida_recusada(): void
    {
        $tela = Livewire::test(Valores::class);

        $tela->set('faixaAnos', '1')->set('faixaValor', '10')->call('criarFaixa')->assertSet('erro', null);
        $tela->set('faixaAnos', '5')->set('faixaValor', '30')->call('criarFaixa')->assertSet('erro', null);
        $tela->set('faixaAnos', '5')->set('faixaValor', '40')->call('criarFaixa')->assertSet('erro', 'Já existe uma faixa para 5 ano(s).');

        $this->assertSame(2, FaixaTempoEmpresa::count());
        $this->assertSame(30, FaixaTempoEmpresa::paraAnos(6)->valor);
        $this->assertSame(10, FaixaTempoEmpresa::paraAnos(4)->valor);
        $this->assertNull(FaixaTempoEmpresa::paraAnos(0));
    }

    public function test_liga_e_desliga_credito_automatico_com_auditoria(): void
    {
        Livewire::test(Valores::class)->call('alternarAutomacao', 'credito_aniversario');
        $this->assertFalse(Configuracao::ligada('credito_aniversario'));
        $this->assertDatabaseHas('auditoria', ['acao' => 'automacao_desligada']);

        Livewire::test(Valores::class)->call('alternarAutomacao', 'credito_aniversario');
        $this->assertTrue(Configuracao::ligada('credito_aniversario'));
        $this->assertDatabaseHas('auditoria', ['acao' => 'automacao_ligada']);
    }
}
