<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Cpf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Login do colaborador (ESCOPO seção 3; S-14, S-16, S-22, S-23, S-25).
 */
class LoginColaboradorTest extends TestCase
{
    use RefreshDatabase;

    private function entrar(string $cpf, string $senha, bool $manterConectado = false)
    {
        return $this->post('/entrar', array_filter([
            'cpf' => $cpf,
            'senha' => $senha,
            'manter_conectado' => $manterConectado ? '1' : null,
        ]));
    }

    public function test_tela_de_entrar_abre_em_portugues(): void
    {
        $this->get('/entrar')
            ->assertOk()
            ->assertSee('CPF')
            ->assertSee('Senha')
            ->assertSee('Me mantenha conectado')
            ->assertSee('Entrar');
    }

    public function test_entra_com_cpf_formatado_e_senha_arroba_cpf(): void
    {
        $user = User::factory()->create();

        $this->entrar(Cpf::formatar($user->cpf), '@'.$user->cpf)
            ->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_entra_com_cpf_so_com_numeros(): void
    {
        $user = User::factory()->create();

        $this->entrar($user->cpf, '@'.$user->cpf)->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_senha_errada_mostra_mensagem_generica(): void
    {
        $user = User::factory()->create();

        $this->from('/entrar')->entrar($user->cpf, 'senha-errada')
            ->assertRedirect('/entrar')
            ->assertSessionHasErrors(['cpf' => 'CPF ou senha incorretos.']);

        $this->assertGuest();
    }

    public function test_cpf_inexistente_mostra_a_mesma_mensagem(): void
    {
        $this->from('/entrar')->entrar('219.948.164-65', '@21994816465')
            ->assertSessionHasErrors(['cpf' => 'CPF ou senha incorretos.']);

        $this->assertGuest();
    }

    public function test_inativo_com_senha_certa_mostra_a_mesma_mensagem(): void
    {
        $user = User::factory()->inativo()->create();

        $this->from('/entrar')->entrar($user->cpf, '@'.$user->cpf)
            ->assertSessionHasErrors(['cpf' => 'CPF ou senha incorretos.']);

        $this->assertGuest();
    }

    public function test_campos_vazios_pedem_preenchimento(): void
    {
        $this->from('/entrar')->post('/entrar', [])
            ->assertSessionHasErrors(['cpf' => 'Digite o seu CPF.', 'senha' => 'Digite a sua senha.']);
    }

    public function test_manter_conectado_cria_cookie_de_30_dias(): void
    {
        $user = User::factory()->create();

        $resposta = $this->entrar($user->cpf, '@'.$user->cpf, manterConectado: true);

        $cookie = collect($resposta->headers->getCookies())
            ->first(fn ($c) => $c->getName() === Auth::guard('web')->getRecallerName());

        $this->assertNotNull($cookie, 'Cookie de "Manter conectado" não foi criado.');
        $dias = ($cookie->getExpiresTime() - time()) / 86400;
        $this->assertEqualsWithDelta(30, $dias, 0.1);
        $this->assertTrue($cookie->isHttpOnly());
    }

    public function test_sem_manter_conectado_nao_cria_cookie_e_sessao_termina_ao_fechar(): void
    {
        $user = User::factory()->create();

        $resposta = $this->entrar($user->cpf, '@'.$user->cpf);

        $nomes = collect($resposta->headers->getCookies())->map->getName();
        $this->assertNotContains(Auth::guard('web')->getRecallerName(), $nomes);
        $this->assertTrue(config('session.expire_on_close'));
    }
}
