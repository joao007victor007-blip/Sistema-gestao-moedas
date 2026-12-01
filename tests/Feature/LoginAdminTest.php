<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Login do admin (S-19, S-23, S-24).
 */
class LoginAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_nao_entra_com_arroba_cpf_mesmo_se_a_senha_bater(): void
    {
        $admin = User::factory()->admin()->create();
        // Força o pior caso: a senha gravada é a própria @CPF.
        $admin->forceFill(['password' => Hash::make('@'.$admin->cpf)])->save();

        $this->from('/entrar')->post('/entrar', ['cpf' => $admin->cpf, 'senha' => '@'.$admin->cpf])
            ->assertSessionHasErrors(['cpf' => 'CPF ou senha incorretos.']);

        $this->assertGuest();
    }

    public function test_admin_entra_com_a_senha_propria_e_vai_para_o_gestor(): void
    {
        $admin = User::factory()->admin()->create();

        $this->post('/entrar', ['cpf' => $admin->cpf, 'senha' => UserFactory::SENHA_ADMIN])
            ->assertRedirect(route('gestor.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_manter_conectado_e_ignorado_para_admin(): void
    {
        $admin = User::factory()->admin()->create();

        $resposta = $this->post('/entrar', [
            'cpf' => $admin->cpf,
            'senha' => UserFactory::SENHA_ADMIN,
            'manter_conectado' => '1',
        ]);

        $nomes = collect($resposta->headers->getCookies())->map->getName();
        $this->assertNotContains(Auth::guard('web')->getRecallerName(), $nomes);
    }

    public function test_admin_inativo_nao_entra(): void
    {
        $admin = User::factory()->admin()->inativo()->create();

        $this->from('/entrar')->post('/entrar', ['cpf' => $admin->cpf, 'senha' => UserFactory::SENHA_ADMIN])
            ->assertSessionHasErrors(['cpf' => 'CPF ou senha incorretos.']);

        $this->assertGuest();
    }
}
