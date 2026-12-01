<?php

namespace Tests\Feature;

use App\Exceptions\RegraDeNegocio;
use App\Livewire\Gestor\Colaboradores\Ficha;
use App\Models\User;
use App\Notifications\LinkPrimeiraSenha;
use App\Services\Colaboradores;
use App\Services\Creditos;
use Illuminate\Support\Facades\Auth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Inativação, reativação (ESCOPO 2.7, S-25), perfil de admin (S-33) e
 * "Voltar senha para @CPF" (S-27).
 */
class InativacaoEPerfilAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
        $this->entrarComo($this->admin);
    }

    private function ficha(User $user)
    {
        return Livewire::test(Ficha::class, ['user' => $user]);
    }

    private function sessaoAberta(User $user, string $id = 'sessao-do-colaborador'): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'ip_address' => '10.0.0.9', 'user_agent' => 'Teste',
            'payload' => base64_encode('a:0:{}'), 'last_activity' => now()->getTimestamp(),
        ]);
    }

    public function test_inativar_bloqueia_login_encerra_sessoes_e_congela_saldo(): void
    {
        $user = User::factory()->create();
        app(Creditos::class)->boasVindas($user);
        $this->sessaoAberta($user);

        $this->ficha($user)
            ->call('abrir', 'inativar')
            ->set('motivoInativacao', 'Fim do contrato')
            ->call('inativar')
            ->assertSet('erro', null);

        $user->refresh();
        $this->assertFalse($user->ativo);
        $this->assertSame('Fim do contrato', $user->motivo_inativacao);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertSame(1, $user->movimentacoes()->count(), 'O saldo não pode ser zerado.');
        $this->assertDatabaseHas('auditoria', ['acao' => 'colaborador_inativado', 'entidade_id' => $user->id]);

        $this->post('/sair');
        $this->post('/entrar', ['cpf' => $user->cpf, 'senha' => '@'.$user->cpf])
            ->assertSessionHasErrors(['cpf' => 'CPF ou senha incorretos.']);
    }

    public function test_motivo_e_obrigatorio(): void
    {
        $user = User::factory()->create();

        $this->ficha($user)->call('abrir', 'inativar')->call('inativar')
            ->assertSet('erro', 'Informe o motivo da inativação (até 500 caracteres).');

        $this->assertTrue($user->fresh()->ativo);
    }

    public function test_reativar_volta_o_login_sem_pagar_boas_vindas_de_novo(): void
    {
        $user = User::factory()->create(['data_admissao' => '2019-03-11']);
        app(Creditos::class)->boasVindas($user);
        $this->ficha($user)->call('abrir', 'inativar')->set('motivoInativacao', 'Desligado')->call('inativar');

        $this->ficha($user->fresh())
            ->call('abrir', 'reativar')
            ->set('novaAdmissao', '2026-01-05')
            ->call('reativar')
            ->assertSet('erro', null);

        $user->refresh();
        $this->assertTrue($user->ativo);
        $this->assertNull($user->inativado_em);
        $this->assertSame('2026-01-05', $user->data_admissao->toDateString());
        $this->assertSame(1, $user->movimentacoes()->where('chave_automatica', 'boas_vindas')->count());

        $this->post('/sair');
        $this->post('/entrar', ['cpf' => $user->cpf, 'senha' => '@'.$user->cpf])->assertRedirect(route('inicio'));
    }

    public function test_admin_nao_inativa_a_si_mesmo(): void
    {
        $this->ficha($this->admin)->call('abrir', 'inativar')->set('motivoInativacao', 'x')->call('inativar')
            ->assertSet('erro', 'Você não pode inativar o seu próprio cadastro.');
    }

    public function test_admin_inativa_outro_admin_quando_sobra_admin_ativo(): void
    {
        $outro = User::factory()->admin()->create();

        $this->ficha($outro)->call('abrir', 'inativar')->set('motivoInativacao', 'Desligado')->call('inativar')
            ->assertSet('erro', null);

        $this->assertFalse($outro->fresh()->ativo);
    }

    public function test_ultimo_admin_ativo_nao_pode_ser_inativado(): void
    {
        // Pela tela isso não acontece (quem inativa já é um admin ativo e ninguém
        // se inativa), mas o serviço garante a regra para qualquer chamada.
        Auth::forgetUser();

        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('Não é possível inativar o último admin ativo.');
        app(Colaboradores::class)->inativar($this->admin, 'Teste');
    }

    public function test_marcar_admin_sem_email_e_recusado_e_com_email_envia_link(): void
    {
        $user = User::factory()->create();

        $this->ficha($user)->call('abrir', 'admin')->set('emailAdmin', '')->call('marcarAdmin')
            ->assertSet('erro', 'Para marcar como admin, informe o e-mail corporativo da pessoa.');
        $this->assertFalse($user->fresh()->is_admin);

        $this->sessaoAberta($user);
        $this->ficha($user)->call('abrir', 'admin')->set('emailAdmin', 'novo.admin@exemplo.test')->call('marcarAdmin')
            ->assertSet('erro', null);

        $user->refresh();
        $this->assertTrue($user->is_admin);
        $this->assertSame('novo.admin@exemplo.test', $user->email);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        Notification::assertSentTo($user, LinkPrimeiraSenha::class);

        // A @CPF deixa de valer para quem virou admin.
        $this->post('/sair');
        $this->post('/entrar', ['cpf' => $user->cpf, 'senha' => '@'.$user->cpf])->assertSessionHasErrors('cpf');
    }

    public function test_email_de_admin_repetido_e_recusado(): void
    {
        $user = User::factory()->create();

        $this->ficha($user)->call('abrir', 'admin')->set('emailAdmin', $this->admin->email)->call('marcarAdmin')
            ->assertHasErrors(['email']);
        $this->assertFalse($user->fresh()->is_admin);
    }

    public function test_ninguem_retira_o_proprio_perfil_de_admin(): void
    {
        User::factory()->admin()->create();

        $this->ficha($this->admin)->call('desmarcarAdmin')
            ->assertSet('erro', 'Você não pode retirar o seu próprio perfil de admin.');
        $this->assertTrue($this->admin->fresh()->is_admin);
    }

    public function test_admin_retira_o_perfil_de_outro_admin(): void
    {
        $outro = User::factory()->admin()->create();

        $this->ficha($outro)->call('desmarcarAdmin')->assertSet('erro', null);

        $this->assertFalse($outro->fresh()->is_admin);
        $this->assertDatabaseHas('auditoria', ['acao' => 'admin_desmarcado', 'entidade_id' => $outro->id]);
    }

    public function test_sempre_fica_pelo_menos_um_admin_ativo(): void
    {
        // Um admin inativo não conta: o admin logado é o único admin ativo.
        User::factory()->admin()->inativo()->create();
        Auth::forgetUser();

        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('Precisa haver pelo menos 1 admin ativo.');
        app(Colaboradores::class)->desmarcarAdmin($this->admin);
    }

    public function test_voltar_senha_para_arroba_cpf(): void
    {
        $user = User::factory()->create(['password' => Hash::make('senhaescolhida'), 'senha_padrao' => false]);
        $this->sessaoAberta($user);

        $this->ficha($user)->call('voltarSenhaPadrao')->assertSet('erro', null);

        $user->refresh();
        $this->assertTrue($user->senha_padrao);
        $this->assertTrue(Hash::check('@'.$user->cpf, $user->password));
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('auditoria', ['acao' => 'senha_voltou_para_padrao', 'entidade_id' => $user->id]);
    }

    public function test_voltar_senha_nao_vale_para_admin(): void
    {
        $outro = User::factory()->admin()->create();

        $this->ficha($outro)->call('voltarSenhaPadrao')
            ->assertSet('erro', 'Para admins não existe senha @CPF. Use "Reenviar link".');
    }

    public function test_reenviar_link_para_admin(): void
    {
        $outro = User::factory()->admin()->create();

        $this->ficha($outro)->call('reenviarLink')->assertSet('erro', null);

        Notification::assertSentTo($outro, LinkPrimeiraSenha::class);
    }
}
