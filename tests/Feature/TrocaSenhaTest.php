<?php

namespace Tests\Feature;

use App\Models\RegistroAuditoria;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Minha conta e troca de senha (S-20, S-26, S-55).
 */
class TrocaSenhaTest extends TestCase
{
    use RefreshDatabase;

    public function test_minha_conta_mostra_os_dados_com_cpf_mascarado(): void
    {
        $user = User::factory()->create(['nome' => 'Fulano Fictício']);

        $this->entrarComo($user)->get('/minha-conta')
            ->assertOk()
            ->assertSee('Fulano Fictício')
            ->assertSee($user->cpf_mascarado)
            ->assertDontSee($user->cpf)
            ->assertSee('Trocar senha');
    }

    public function test_troca_exige_a_senha_atual(): void
    {
        $user = User::factory()->create();

        $this->entrarComo($user)->from('/minha-conta')->put('/minha-conta/senha', [
            'senha_atual' => 'errada',
            'password' => 'minhanova123',
            'password_confirmation' => 'minhanova123',
        ])->assertSessionHasErrorsIn('senha', ['senha_atual' => 'A senha atual está incorreta.']);

        $this->assertTrue(Hash::check('@'.$user->cpf, $user->fresh()->password));
    }

    public function test_depois_de_trocar_a_arroba_cpf_deixa_de_funcionar(): void
    {
        $user = User::factory()->create();

        $this->entrarComo($user)->put('/minha-conta/senha', [
            'senha_atual' => '@'.$user->cpf,
            'password' => 'minhanova123',
            'password_confirmation' => 'minhanova123',
        ])->assertRedirect(route('minha-conta'))->assertSessionHas('aviso');

        $this->assertFalse($user->fresh()->usaSenhaPadrao());
        $this->post('/sair');

        $this->from('/entrar')->post('/entrar', ['cpf' => $user->cpf, 'senha' => '@'.$user->cpf])
            ->assertSessionHasErrors(['cpf' => 'CPF ou senha incorretos.']);

        $this->post('/entrar', ['cpf' => $user->cpf, 'senha' => 'minhanova123'])
            ->assertRedirect(route('inicio'));
    }

    public function test_nova_senha_do_colaborador_precisa_de_8_caracteres(): void
    {
        $user = User::factory()->create();

        $this->entrarComo($user)->put('/minha-conta/senha', [
            'senha_atual' => '@'.$user->cpf,
            'password' => 'curta',
            'password_confirmation' => 'curta',
        ])->assertSessionHasErrorsIn('senha', 'password');
    }

    public function test_admin_troca_seguindo_as_regras_de_senha_forte(): void
    {
        $admin = User::factory()->admin()->create();

        $this->entrarComo($admin)->put('/minha-conta/senha', [
            'senha_atual' => UserFactory::SENHA_ADMIN,
            'password' => 'curta12345',
            'password_confirmation' => 'curta12345',
        ])->assertSessionHasErrorsIn('senha', 'password');

        $this->entrarComo($admin)->put('/minha-conta/senha', [
            'senha_atual' => UserFactory::SENHA_ADMIN,
            'password' => 'OutraSenhaForte2027',
            'password_confirmation' => 'OutraSenhaForte2027',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('OutraSenhaForte2027', $admin->fresh()->password));
    }

    public function test_trocar_a_senha_encerra_as_outras_sessoes(): void
    {
        $user = User::factory()->create();
        $tokenLembrarAntes = $user->remember_token;
        DB::table('sessions')->insert([
            'id' => 'sessao-em-outro-celular',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.2',
            'user_agent' => 'Celular de teste',
            'payload' => base64_encode('a:0:{}'),
            'last_activity' => now()->getTimestamp(),
        ]);

        $this->entrarComo($user)->put('/minha-conta/senha', [
            'senha_atual' => '@'.$user->cpf,
            'password' => 'minhanova123',
            'password_confirmation' => 'minhanova123',
        ]);

        $this->assertDatabaseMissing('sessions', ['id' => 'sessao-em-outro-celular']);
        $this->assertNotSame($tokenLembrarAntes, $user->fresh()->remember_token);
        $this->assertAuthenticatedAs($user);
    }

    public function test_troca_de_senha_fica_na_auditoria_sem_a_senha(): void
    {
        $user = User::factory()->create();

        $this->entrarComo($user)->put('/minha-conta/senha', [
            'senha_atual' => '@'.$user->cpf,
            'password' => 'minhanova123',
            'password_confirmation' => 'minhanova123',
        ]);

        $registro = RegistroAuditoria::where('acao', 'senha_trocada')->sole();
        $this->assertSame($user->id, $registro->user_id);
        $this->assertStringNotContainsString('minhanova123', json_encode($registro->getAttributes()));
    }
}
