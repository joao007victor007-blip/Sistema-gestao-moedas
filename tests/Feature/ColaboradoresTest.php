<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Colaboradores\Ficha;
use App\Livewire\Gestor\Colaboradores\Formulario;
use App\Livewire\Gestor\Colaboradores\Lista;
use App\Models\Cargo;
use App\Models\RegistroAuditoria;
use App\Models\Setor;
use App\Models\User;
use App\Support\Cpf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Cadastro, edição, lista e ficha de colaboradores (S-45, S-54, S-55).
 */
class ColaboradoresTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Cargo $cargo;

    private Setor $setor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->entrarComo($this->admin);
        $this->cargo = Cargo::create(['nome' => 'Pedreiro']);
        $this->setor = Setor::create(['nome' => 'Obras']);
    }

    private function preencher(array $extra = [])
    {
        $dados = array_merge([
            'nome' => 'Joana Fictícia',
            'cpf' => '219.948.164-65',
            'data_nascimento' => '1990-08-20',
            'data_admissao' => '2020-01-10',
            'cargo_id' => (string) $this->cargo->id,
            'setor_id' => (string) $this->setor->id,
            'celular' => '(11) 98888-7777',
            'email' => '',
        ], $extra);

        $tela = Livewire::test(Formulario::class);
        foreach ($dados as $campo => $valor) {
            $tela->set($campo, $valor);
        }

        return $tela;
    }

    public function test_paginas_abrem(): void
    {
        $user = User::factory()->create();

        $this->get('/gestor/colaboradores')->assertOk()->assertSeeLivewire(Lista::class);
        $this->get('/gestor/colaboradores/novo')->assertOk()->assertSeeLivewire(Formulario::class);
        $this->get("/gestor/colaboradores/{$user->id}")->assertOk()->assertSeeLivewire(Ficha::class);
        $this->get("/gestor/colaboradores/{$user->id}/editar")->assertOk();
    }

    public function test_cadastro_cria_login_com_arroba_cpf_e_vai_para_a_ficha(): void
    {
        $tela = $this->preencher()->call('salvar')->assertHasNoErrors();

        $user = User::where('cpf', '21994816465')->sole();
        $tela->assertRedirect(route('gestor.colaboradores.ficha', $user));
        $this->assertSame('11988887777', $user->celular);
        $this->assertTrue($user->usaSenhaPadrao());
        $this->assertFalse($user->isAdmin());

        $this->post('/sair');
        $this->post('/entrar', ['cpf' => '219.948.164-65', 'senha' => '@21994816465'])->assertRedirect(route('inicio'));
    }

    public function test_cpf_invalido_mostra_erro_no_campo(): void
    {
        $this->preencher(['cpf' => '219.948.164-66'])
            ->call('salvar')
            ->assertHasErrors(['cpf'])
            ->assertSee('O CPF informado não é válido.');

        $this->assertSame(1, User::count());
    }

    public function test_cpf_ja_existente_e_recusado(): void
    {
        User::factory()->create(['cpf' => '21994816465']);

        $this->preencher()->call('salvar')->assertHasErrors(['cpf'])->assertSee('CPF já cadastrado.');
    }

    public function test_admissao_antes_do_nascimento_e_recusada(): void
    {
        $this->preencher(['data_admissao' => '1980-01-01'])->call('salvar')->assertHasErrors(['data_admissao']);
    }

    public function test_editar_grava_antes_e_depois_com_cpf_mascarado(): void
    {
        $user = User::factory()->create(['cargo_id' => $this->cargo->id, 'setor_id' => $this->setor->id, 'nome' => 'Nome Antigo']);

        Livewire::test(Formulario::class, ['user' => $user])
            ->set('nome', 'Nome Novo')
            ->call('salvar')
            ->assertHasNoErrors();

        $this->assertSame('Nome Novo', $user->fresh()->nome);
        $registro = RegistroAuditoria::where('acao', 'colaborador_editado')->sole();
        $this->assertSame('Nome Antigo', $registro->antes['nome']);
        $this->assertSame('Nome Novo', $registro->depois['nome']);
        $this->assertSame($user->cpf_mascarado, $registro->depois['cpf']);
        $this->assertSame($this->admin->id, $registro->user_id);
    }

    public function test_email_e_obrigatorio_ao_editar_um_admin(): void
    {
        $outroAdmin = User::factory()->admin()->create(['cargo_id' => $this->cargo->id, 'setor_id' => $this->setor->id]);

        Livewire::test(Formulario::class, ['user' => $outroAdmin])
            ->set('email', '')
            ->call('salvar')
            ->assertHasErrors(['email']);
    }

    public function test_busca_pelo_cpf_completo_encontra_e_lista_mostra_mascarado(): void
    {
        $user = User::factory()->create(['nome' => 'Pessoa Buscada']);
        User::factory()->create(['nome' => 'Outra Pessoa']);

        Livewire::test(Lista::class)
            ->set('busca', Cpf::formatar($user->cpf))
            ->assertSee('Pessoa Buscada')
            ->assertDontSee('Outra Pessoa')
            ->assertSee($user->cpf_mascarado)
            ->assertDontSee(Cpf::formatar($user->cpf).'<', false);
    }

    public function test_busca_por_pedaco_do_cpf_nao_encontra(): void
    {
        $user = User::factory()->create(['nome' => 'Pessoa Buscada']);

        Livewire::test(Lista::class)
            ->set('busca', substr($user->cpf, 0, 6))
            ->assertDontSee('Pessoa Buscada');
    }

    public function test_filtros_de_situacao_e_perfil(): void
    {
        User::factory()->create(['nome' => 'Ativo Comum']);
        User::factory()->inativo()->create(['nome' => 'Inativo Comum']);

        Livewire::test(Lista::class)
            ->assertSee('Ativo Comum')->assertDontSee('Inativo Comum')
            ->set('situacao', 'inativos')->assertSee('Inativo Comum')->assertDontSee('Ativo Comum')
            ->set('situacao', 'todos')->set('perfil', 'admins')->assertSee($this->admin->nome)->assertDontSee('Ativo Comum');
    }

    public function test_ficha_mostra_cpf_completo_e_lista_nao(): void
    {
        $user = User::factory()->create();

        $this->get("/gestor/colaboradores/{$user->id}")->assertSee(Cpf::formatar($user->cpf));
        $this->get('/gestor/colaboradores')->assertDontSee(Cpf::formatar($user->cpf))->assertSee($user->cpf_mascarado);
    }

    public function test_colaborador_nao_usa_componentes_do_gestor(): void
    {
        $this->entrarComo(User::factory()->create());

        Livewire::test(Lista::class)->assertForbidden();
        Livewire::test(Formulario::class)->assertForbidden();
    }
}
