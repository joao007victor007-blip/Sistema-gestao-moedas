<?php

namespace Tests\Feature;

use App\Models\RegistroAuditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * S-17 / S-18: bloqueio de 15 minutos após 5 erros no mesmo CPF e limite de
 * 20 tentativas por minuto por IP.
 */
class BloqueioTentativasTest extends TestCase
{
    use RefreshDatabase;

    private function errarSenha(User $user, int $vezes): void
    {
        for ($i = 0; $i < $vezes; $i++) {
            $this->post('/entrar', ['cpf' => $user->cpf, 'senha' => 'errada-'.$i]);
        }
    }

    public function test_sexta_tentativa_e_bloqueada_mesmo_com_a_senha_certa(): void
    {
        $user = User::factory()->create();
        $this->errarSenha($user, 5);

        $this->from('/entrar')->post('/entrar', ['cpf' => $user->cpf, 'senha' => '@'.$user->cpf])
            ->assertSessionHasErrors(['cpf' => 'Muitas tentativas. Tente de novo em 15 minutos.']);

        $this->assertGuest();
    }

    public function test_quatro_erros_ainda_permitem_entrar(): void
    {
        $user = User::factory()->create();
        $this->errarSenha($user, 4);

        $this->post('/entrar', ['cpf' => $user->cpf, 'senha' => '@'.$user->cpf])
            ->assertRedirect(route('inicio'));
    }

    public function test_depois_de_15_minutos_volta_a_aceitar(): void
    {
        $user = User::factory()->create();
        $this->errarSenha($user, 5);

        $this->travel(14)->minutes();
        $this->post('/entrar', ['cpf' => $user->cpf, 'senha' => '@'.$user->cpf])
            ->assertSessionHasErrors(['cpf' => 'Muitas tentativas. Tente de novo em 1 minuto.']);
        $this->assertGuest();

        $this->travel(1)->minutes();
        $this->travel(1)->seconds();
        $this->post('/entrar', ['cpf' => $user->cpf, 'senha' => '@'.$user->cpf])
            ->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_bloqueio_vale_tambem_com_o_cpf_digitado_de_outro_jeito(): void
    {
        $user = User::factory()->create();
        $this->errarSenha($user, 5);

        $formatado = substr($user->cpf, 0, 3).'.'.substr($user->cpf, 3, 3).'.'.substr($user->cpf, 6, 3).'-'.substr($user->cpf, 9);

        $this->post('/entrar', ['cpf' => $formatado, 'senha' => '@'.$user->cpf])
            ->assertSessionHasErrors('cpf');
        $this->assertGuest();
    }

    public function test_bloqueio_de_um_cpf_nao_afeta_outro(): void
    {
        $bloqueado = User::factory()->create();
        $outro = User::factory()->create();
        $this->errarSenha($bloqueado, 5);

        $this->post('/entrar', ['cpf' => $outro->cpf, 'senha' => '@'.$outro->cpf])
            ->assertRedirect(route('inicio'));
    }

    public function test_limite_de_20_tentativas_por_minuto_por_ip(): void
    {
        $user = User::factory()->create();

        // 20 tentativas com CPFs diferentes (nenhum chega a 5 erros).
        for ($i = 0; $i < 20; $i++) {
            $this->post('/entrar', ['cpf' => sprintf('%011d', $i + 1), 'senha' => 'x']);
        }

        $this->post('/entrar', ['cpf' => $user->cpf, 'senha' => '@'.$user->cpf])
            ->assertSessionHasErrors(['cpf' => 'Muitas tentativas. Tente de novo em 1 minuto.']);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post('/entrar', ['cpf' => $user->cpf, 'senha' => '@'.$user->cpf])
            ->assertRedirect(route('inicio'));
    }

    public function test_bloqueio_fica_na_auditoria_com_cpf_mascarado(): void
    {
        $user = User::factory()->create();
        $this->errarSenha($user, 5);

        $falhas = RegistroAuditoria::where('acao', 'login_falhou')->get();
        $bloqueio = RegistroAuditoria::where('acao', 'login_bloqueado')->sole();

        $this->assertCount(5, $falhas);
        $this->assertSame($user->cpf_mascarado, $bloqueio->depois['cpf']);
        $this->assertSame('127.0.0.1', $bloqueio->ip);
        $this->assertSame($user->id, $bloqueio->entidade_id);
        $this->assertNull($bloqueio->user_id);
    }
}
