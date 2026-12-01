<?php

namespace Tests\Feature;

use App\Models\RegistroAuditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * S-24: a sessão do admin expira após 30 minutos sem uso.
 */
class SessaoAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_parado_por_mais_de_30_minutos_precisa_entrar_de_novo(): void
    {
        $admin = User::factory()->admin()->create();
        $this->entrarComo($admin)->get('/gestor')->assertOk();

        $this->travel(31)->minutes();

        $this->get('/gestor')
            ->assertRedirect(route('login'))
            ->assertSessionHas('aviso');
        $this->assertGuest();
        $this->assertTrue(RegistroAuditoria::where('acao', 'sessao_expirada')->exists());
    }

    public function test_admin_em_uso_continua_conectado(): void
    {
        $admin = User::factory()->admin()->create();
        $this->entrarComo($admin)->get('/gestor')->assertOk();

        foreach (range(1, 3) as $vez) {
            $this->travel(20)->minutes();
            $this->get('/gestor')->assertOk();
        }

        $this->assertAuthenticatedAs($admin);
    }

    public function test_limite_vale_tambem_no_meu_painel(): void
    {
        $admin = User::factory()->admin()->create();
        $this->entrarComo($admin)->get('/')->assertOk();

        $this->travel(31)->minutes();

        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_colaborador_nao_tem_o_limite_de_30_minutos(): void
    {
        $user = User::factory()->create();
        $this->entrarComo($user)->get('/')->assertOk();

        $this->travel(60)->minutes();

        $this->get('/')->assertOk();
    }
}
