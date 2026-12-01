<?php

namespace Tests\Feature;

use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\Auditoria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * Auditoria base (S-18, S-60, S-61).
 */
class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_fica_registrado_com_autor_ip_e_navegador(): void
    {
        $user = User::factory()->create();

        $this->withHeader('User-Agent', 'Navegador de teste')
            ->post('/entrar', ['cpf' => $user->cpf, 'senha' => '@'.$user->cpf]);

        $registro = RegistroAuditoria::where('acao', 'login')->sole();
        $this->assertSame($user->id, $registro->user_id);
        $this->assertSame('users', $registro->entidade);
        $this->assertSame($user->id, $registro->entidade_id);
        $this->assertSame('127.0.0.1', $registro->ip);
        $this->assertSame('Navegador de teste', $registro->user_agent);
        $this->assertSame($user->cpf_mascarado, $registro->depois['cpf']);
        $this->assertNotNull($registro->created_at);
    }

    public function test_falha_de_login_nao_grava_cpf_completo_nem_senha(): void
    {
        $user = User::factory()->create();

        $this->post('/entrar', ['cpf' => $user->cpf, 'senha' => 'senha-errada-secreta']);

        $registro = RegistroAuditoria::where('acao', 'login_falhou')->sole();
        $bruto = json_encode($registro->getAttributes());

        $this->assertNull($registro->user_id);
        $this->assertSame('senha_incorreta', $registro->depois['motivo']);
        $this->assertStringNotContainsString($user->cpf, $bruto);
        $this->assertStringNotContainsString('senha-errada-secreta', $bruto);
    }

    public function test_registrar_mascara_cpf_e_remove_campos_de_senha(): void
    {
        $registro = Auditoria::registrar('teste', 'users', ['cpf' => '21994816465', 'password' => 'x'], [
            'cpf' => '21994816465',
            'senha' => 'y',
            'remember_token' => 'z',
            'nome' => 'Fictício',
        ]);

        $this->assertSame(['cpf' => '***.948.164-**'], $registro->antes);
        $this->assertSame(['cpf' => '***.948.164-**', 'nome' => 'Fictício'], $registro->depois);
    }

    public function test_sem_usuario_logado_o_autor_e_o_sistema(): void
    {
        $registro = Auditoria::registrar('acao_automatica');

        $this->assertNull($registro->user_id);
    }

    public function test_auditoria_nao_aceita_alteracao(): void
    {
        $registro = Auditoria::registrar('teste');

        $this->expectException(LogicException::class);
        $registro->update(['acao' => 'alterada']);
    }

    public function test_auditoria_nao_aceita_exclusao(): void
    {
        $registro = Auditoria::registrar('teste');

        $this->expectException(LogicException::class);
        $registro->delete();
    }

    public function test_auditoria_nao_aceita_alteracao_em_massa(): void
    {
        Auditoria::registrar('teste');

        $this->expectException(LogicException::class);
        RegistroAuditoria::query()->update(['acao' => 'alterada']);
    }

    public function test_auditoria_nao_aceita_exclusao_em_massa(): void
    {
        Auditoria::registrar('teste');

        $this->expectException(LogicException::class);
        RegistroAuditoria::where('acao', 'teste')->delete();
    }
}
