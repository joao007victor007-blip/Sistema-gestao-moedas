<?php

namespace Tests\Feature;

use App\Livewire\Colaborador\Inicio;
use App\Livewire\Gestor\Parceiros as TelaParceiros;
use App\Models\Movimentacao;
use App\Models\Parceiro;
use App\Models\RegistroAuditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Parceiros (decisão de 30/11/2026): cadastro só informativo no Gestor,
 * card no Início do colaborador e tela "Nossos parceiros".
 * Também confere o novo filtro do extrato (duas caixas de seleção).
 */
class ParceirosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-30 10:00');
        $this->admin = User::factory()->admin()->create();
        $this->entrarComo($this->admin);
    }

    private function parceiro(string $nome, string $beneficio = 'Desconto especial', ?string $informacoes = null, bool $ativo = true): Parceiro
    {
        return Parceiro::create(['nome' => $nome, 'beneficio' => $beneficio, 'informacoes' => $informacoes, 'ativo' => $ativo]);
    }

    // ------------------------------------------------------------ Gestor

    public function test_pagina_do_gestor_abre_e_aparece_no_menu(): void
    {
        $this->get('/gestor/parceiros')->assertOk()->assertSeeLivewire(TelaParceiros::class);
        $this->get('/gestor')->assertSee(route('gestor.parceiros'));
    }

    public function test_cadastrar_editar_e_auditar(): void
    {
        Livewire::test(TelaParceiros::class)
            ->call('novo')
            ->set('nome', 'Ótica Visão')
            ->set('beneficio', '15% de desconto em óculos')
            ->set('informacoes', "Apresente o crachá.\n<b>Rua das Flores</b>, 100")
            ->call('salvar')
            ->assertHasNoErrors()
            ->assertSee('Ótica Visão');

        $parceiro = Parceiro::sole();
        $this->assertSame("Apresente o crachá.\nRua das Flores, 100", $parceiro->informacoes, 'Sem HTML, mantendo as linhas.');
        $this->assertDatabaseHas('auditoria', ['acao' => 'parceiro_criado', 'entidade_id' => $parceiro->id]);

        Livewire::test(TelaParceiros::class)
            ->call('editar', $parceiro->id)
            ->set('beneficio', '20% de desconto em óculos')
            ->call('salvar')
            ->assertHasNoErrors();

        $registro = RegistroAuditoria::where('acao', 'parceiro_alterado')->sole();
        $this->assertSame('15% de desconto em óculos', $registro->antes['beneficio']);
        $this->assertSame('20% de desconto em óculos', $registro->depois['beneficio']);
    }

    public function test_informacoes_sao_opcionais(): void
    {
        Livewire::test(TelaParceiros::class)
            ->call('novo')->set('nome', 'Academia Forte')->set('beneficio', 'Matrícula grátis')
            ->call('salvar')->assertHasNoErrors();

        $this->assertNull(Parceiro::sole()->informacoes);
    }

    public function test_campos_obrigatorios_limites_e_nome_repetido(): void
    {
        $this->parceiro('Existente');

        Livewire::test(TelaParceiros::class)->call('novo')->call('salvar')->assertHasErrors(['nome', 'beneficio']);
        Livewire::test(TelaParceiros::class)->call('novo')->set('nome', 'Existente')->set('beneficio', 'x')->call('salvar')->assertHasErrors(['nome']);
        Livewire::test(TelaParceiros::class)->call('novo')->set('nome', 'Novo')->set('beneficio', str_repeat('a', 101))->call('salvar')->assertHasErrors(['beneficio']);

        $this->assertSame(1, Parceiro::count());
    }

    public function test_inativar_e_excluir(): void
    {
        $p = $this->parceiro('Farmácia Bem');
        $outro = $this->parceiro('Padaria Pão');

        Livewire::test(TelaParceiros::class)
            ->call('alternarAtivo', $p->id)->assertSet('erro', null)
            ->call('excluir', $outro->id)->assertSet('erro', null);

        $this->assertFalse($p->fresh()->ativo);
        $this->assertModelMissing($outro);
        $this->assertDatabaseHas('auditoria', ['acao' => 'parceiro_excluido']);
    }

    public function test_colaborador_nao_acessa_o_cadastro(): void
    {
        $this->entrarComo(User::factory()->create());

        $this->get('/gestor/parceiros')->assertForbidden();
        Livewire::test(TelaParceiros::class)->assertForbidden();
    }

    // ------------------------------------------------------------ Colaborador

    public function test_inicio_mostra_os_3_parceiros_mais_recentes_e_esconde_inativos(): void
    {
        $this->parceiro('Mais Antigo');
        $this->travel(1)->minutes();
        $this->parceiro('Segundo');
        $this->travel(1)->minutes();
        $this->parceiro('Terceiro');
        $this->travel(1)->minutes();
        $this->parceiro('Mais Novo', 'Frete grátis');
        $this->parceiro('Encerrado', ativo: false);

        $this->entrarComo(User::factory()->create());

        Livewire::test(Inicio::class)
            ->assertSee('Nossos parceiros')
            ->assertSeeInOrder(['Mais Novo', 'Frete grátis', 'Terceiro', 'Segundo'])
            ->assertDontSee('Mais Antigo')
            ->assertDontSee('Encerrado')
            ->assertSee('Ver todos os parceiros (4)');
    }

    public function test_sem_parceiros_o_card_nao_aparece(): void
    {
        $this->entrarComo(User::factory()->create());

        Livewire::test(Inicio::class)->assertDontSee('Nossos parceiros');
    }

    public function test_tela_nossos_parceiros_com_as_informacoes(): void
    {
        $this->parceiro('Ótica Visão', '15% de desconto em óculos', "Apresente o crachá.\nRua das Flores, 100");
        $this->parceiro('Encerrado', ativo: false);
        $this->entrarComo(User::factory()->create());

        $this->get('/parceiros')
            ->assertOk()
            ->assertSee('Ótica Visão')
            ->assertSee('15% de desconto em óculos')
            ->assertSee('Apresente o crachá.')
            ->assertDontSee('Encerrado');
    }

    // ------------------------------------------------------------ filtro do extrato

    public function test_filtro_do_extrato_com_caixas_de_selecao_e_resumo_do_periodo(): void
    {
        $user = User::factory()->create();
        Movimentacao::create(['user_id' => $user->id, 'valor' => 50, 'origem' => 'sistema', 'descricao' => 'Boas-vindas']);
        Movimentacao::create(['user_id' => $user->id, 'valor' => -15, 'origem' => 'outro_motivo', 'descricao' => 'Atraso']);
        $this->entrarComo($user);

        Livewire::test(Inicio::class)
            ->assertSeeHtml('id="periodo"')->assertSeeHtml('id="tipo"')
            ->assertSee('Neste período:')->assertSee('+50')->assertSee('−15')
            ->set('tipo', 'saidas')
            ->assertSee('Atraso')->assertDontSee('Boas-vindas</p>', false)
            ->set('periodo', 'valor-inventado')
            ->assertSet('periodo', '3meses');
    }
}
