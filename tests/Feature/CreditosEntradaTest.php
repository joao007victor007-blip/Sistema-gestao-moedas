<?php

namespace Tests\Feature;

use App\Models\Acao;
use App\Models\Cargo;
use App\Models\Movimentacao;
use App\Models\Setor;
use App\Models\User;
use App\Services\Colaboradores;
use App\Services\Creditos;
use App\Services\Saldo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Créditos de entrada no cadastro (ESCOPO 2.2) e trava anual (S-37).
 */
class CreditosEntradaTest extends TestCase
{
    use RefreshDatabase;

    private function cadastrar(string $nascimento): User
    {
        $this->actingAs(User::factory()->admin()->create());

        return app(Colaboradores::class)->cadastrar([
            'nome' => 'Colaborador Fictício',
            'cpf' => fake('pt_BR')->unique()->cpf(false),
            'data_nascimento' => $nascimento,
            'data_admissao' => '2020-01-10',
            'cargo_id' => Cargo::create(['nome' => 'Cargo '.uniqid()])->id,
            'setor_id' => Setor::create(['nome' => 'Setor '.uniqid()])->id,
        ]);
    }

    private function saldo(User $user): int
    {
        return app(Saldo::class)->de($user)->atual;
    }

    public function test_cadastro_com_aniversario_mais_tarde_no_ano_da_so_boas_vindas(): void
    {
        $this->travelTo('2026-03-10 09:00');

        $user = $this->cadastrar('1990-08-20');

        $this->assertSame(50, $this->saldo($user));
        $this->assertSame(1, $user->movimentacoes()->count());
    }

    public function test_cadastro_com_aniversario_ja_passado_da_50_mais_20(): void
    {
        $this->travelTo('2026-03-10 09:00');

        $user = $this->cadastrar('1990-02-15');

        $this->assertSame(70, $this->saldo($user));
        $this->assertDatabaseHas('movimentacoes', [
            'user_id' => $user->id, 'chave_automatica' => 'aniversario', 'ano_referencia' => 2026, 'valor' => 20, 'autor_id' => null,
        ]);
    }

    public function test_aniversario_no_proprio_dia_do_cadastro_conta_como_passado(): void
    {
        $this->travelTo('2026-03-10 09:00');

        $user = $this->cadastrar('1990-03-10');

        $this->assertSame(70, $this->saldo($user));
    }

    public function test_nascido_em_29_de_fevereiro_faz_aniversario_em_28_nos_anos_nao_bissextos(): void
    {
        $this->travelTo('2027-02-28 09:00');

        $user = $this->cadastrar('2000-02-29');

        $this->assertSame(70, $this->saldo($user));
    }

    public function test_trava_anual_nao_paga_o_mesmo_aniversario_duas_vezes(): void
    {
        $this->travelTo('2026-03-10 09:00');
        $user = $this->cadastrar('1990-02-15');

        $segunda = app(Creditos::class)->aniversarioNoCadastro($user, now());

        $this->assertNull($segunda);
        $this->assertSame(1, $user->movimentacoes()->where('chave_automatica', 'aniversario')->count());
        $this->assertSame(70, $this->saldo($user));
    }

    public function test_o_banco_recusa_credito_automatico_duplicado(): void
    {
        $user = User::factory()->create();
        $acao = Acao::sistema(Acao::ANIVERSARIO);
        $dados = [
            'user_id' => $user->id, 'valor' => 20, 'origem' => 'sistema', 'acao_id' => $acao->id,
            'descricao' => 'Aniversário', 'chave_automatica' => 'aniversario', 'ano_referencia' => 2026,
        ];
        Movimentacao::create($dados);

        $this->expectException(UniqueConstraintViolationException::class);
        Movimentacao::create($dados);
    }

    public function test_boas_vindas_e_paga_uma_vez_na_vida(): void
    {
        $this->travelTo('2026-03-10 09:00');
        $user = $this->cadastrar('1990-08-20');

        $this->assertNull(app(Creditos::class)->boasVindas($user));

        $this->travelTo('2027-05-01 09:00');
        $this->assertNull(app(Creditos::class)->boasVindas($user));
        $this->assertSame(1, $user->movimentacoes()->where('chave_automatica', 'boas_vindas')->count());
    }

    public function test_mudar_boas_vindas_para_60_vale_so_para_os_proximos(): void
    {
        $this->travelTo('2026-03-10 09:00');
        $antigo = $this->cadastrar('1990-08-20');

        Acao::sistema(Acao::BOAS_VINDAS)->update(['valor' => 60]);
        $novo = $this->cadastrar('1991-09-21');

        $this->assertSame(60, $this->saldo($novo));
        $this->assertSame(50, $this->saldo($antigo));
        $this->assertSame(50, $antigo->movimentacoes()->first()->valor);
    }

    public function test_inativo_nao_recebe_credito(): void
    {
        $user = User::factory()->inativo()->create();

        $this->assertNull(app(Creditos::class)->boasVindas($user));
        $this->assertSame(0, $user->movimentacoes()->count());
    }

    public function test_credito_automatico_fica_na_auditoria(): void
    {
        $this->travelTo('2026-03-10 09:00');
        $user = $this->cadastrar('1990-02-15');

        $this->assertDatabaseHas('auditoria', ['acao' => 'credito_automatico', 'entidade' => 'movimentacoes']);
        $this->assertSame(2, \App\Models\RegistroAuditoria::where('acao', 'credito_automatico')->count());
        $this->assertSame(1, \App\Models\RegistroAuditoria::where('acao', 'colaborador_criado')->where('entidade_id', $user->id)->count());
    }
}
