<?php

namespace Tests\Feature;

use App\Models\RegistroAuditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Separação dos painéis (S-25, S-28) e logout (S-22).
 */
class PerfisEPaineisTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitante_e_levado_para_a_tela_de_entrar(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/gestor')->assertRedirect(route('login'));
        $this->get('/minha-conta')->assertRedirect(route('login'));
    }

    public function test_colaborador_nao_acessa_o_gestor(): void
    {
        $this->entrarComo(User::factory()->create())
            ->get('/gestor')
            ->assertForbidden()
            ->assertSee('Acesso não permitido');
    }

    public function test_admin_acessa_os_dois_paineis(): void
    {
        $admin = User::factory()->admin()->create();

        $this->entrarComo($admin)->get('/gestor')->assertOk();
        $this->entrarComo($admin)->get('/')->assertOk()->assertSee('Gestor Moedas');
    }

    public function test_botao_gestor_moedas_aparece_so_para_admin(): void
    {
        $this->entrarComo(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertDontSee(route('gestor.dashboard'));
    }

    public function test_quem_ja_esta_logado_e_abre_entrar_vai_para_o_seu_painel(): void
    {
        $this->entrarComo(User::factory()->create())->get('/entrar')->assertRedirect(route('inicio'));
        $this->entrarComo(User::factory()->admin()->create())->get('/entrar')->assertRedirect(route('gestor.dashboard'));
    }

    public function test_colaborador_inativado_com_sessao_aberta_perde_o_acesso(): void
    {
        $user = User::factory()->create();
        $this->entrarComo($user)->get('/')->assertOk();

        $user->update(['ativo' => false, 'inativado_em' => now()]);

        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_sair_encerra_a_sessao_e_registra_na_auditoria(): void
    {
        $user = User::factory()->create();

        $this->entrarComo($user)->post('/sair')->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertTrue(RegistroAuditoria::where('acao', 'logout')->where('user_id', $user->id)->exists());
    }

    public function test_sair_exige_post(): void
    {
        $this->entrarComo(User::factory()->create())->get('/sair')->assertStatus(405);
    }
}
