<?php

namespace Tests\Feature;

use App\Models\Aviso;
use App\Models\Configuracao;
use App\Models\FaixaTempoEmpresa;
use App\Models\Movimentacao;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\Creditos;
use App\Services\CreditosAutomaticos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Comando moedas:creditos-automaticos (ESCOPO 2.3, S-65).
 */
class CreditosAutomaticosTest extends TestCase
{
    use RefreshDatabase;

    private function rodar(): void
    {
        $this->artisan('moedas:creditos-automaticos')->assertSuccessful();
    }

    private function aniversarios(User $user): int
    {
        return Movimentacao::where('user_id', $user->id)->where('chave_automatica', 'aniversario')->count();
    }

    private function colaborador(string $nascimento, string $admissao = '2020-01-10', bool $ativo = true): User
    {
        $estado = User::factory();

        // Entrou no sistema bem antes das datas testadas (o comando ignora datas anteriores à entrada).
        return ($ativo ? $estado : $estado->inativo())->create(['data_nascimento' => $nascimento, 'data_admissao' => $admissao, 'created_at' => '2015-01-01 00:00:00']);
    }

    public function test_aniversariante_do_dia_recebe_com_autor_sistema_e_aviso(): void
    {
        $this->travelTo('2026-05-10 06:00');
        $user = $this->colaborador('1990-05-10');

        $this->rodar();

        $mov = Movimentacao::where('user_id', $user->id)->sole();
        $this->assertSame(20, $mov->valor);
        $this->assertSame(2026, $mov->ano_referencia);
        $this->assertNull($mov->autor_id);
        $this->assertSame('Você ganhou 20 moedas: Aniversário', Aviso::where('user_id', $user->id)->sole()->texto);
        $this->assertNull(RegistroAuditoria::where('acao', 'credito_automatico')->sole()->user_id);
    }

    public function test_rodar_de_novo_nao_duplica(): void
    {
        $this->travelTo('2026-05-10 06:00');
        $user = $this->colaborador('1990-05-10');

        $this->rodar();
        $this->rodar();
        $this->travel(5)->hours();
        $this->rodar();

        $this->assertSame(1, $this->aniversarios($user));
    }

    public function test_quem_recebeu_no_cadastro_nao_recebe_de_novo_no_ano(): void
    {
        $this->travelTo('2026-05-12 10:00');
        $user = $this->colaborador('1990-05-10');
        app(Creditos::class)->aniversarioNoCadastro($user, now()); // pago no cadastro (aniversário já passou)

        $this->travelTo('2026-05-13 06:00');
        $this->rodar(); // a janela de 7 dias inclui 10/05

        $this->assertSame(1, $this->aniversarios($user));
    }

    public function test_nascido_em_29_de_fevereiro_recebe_em_28_em_2027(): void
    {
        $user = $this->colaborador('2000-02-29');

        $this->travelTo('2027-02-27 06:00');
        $this->rodar();
        $this->assertSame(0, $this->aniversarios($user));

        $this->travelTo('2027-02-28 06:00');
        $this->rodar();
        $this->assertSame(1, $this->aniversarios($user));

        // Em ano bissexto, recebe no próprio 29/02.
        $this->travelTo('2028-02-29 06:00');
        $this->rodar();
        $this->assertSame(2027, Movimentacao::where('user_id', $user->id)->orderBy('id')->first()->ano_referencia);
        $this->assertSame(2, $this->aniversarios($user));
    }

    public function test_atraso_de_3_dias_e_recuperado(): void
    {
        $user = $this->colaborador('1990-05-10');

        $this->travelTo('2026-05-13 06:00'); // o servidor ficou fora do ar de 10 a 12/05
        $this->rodar();

        $this->assertSame(1, $this->aniversarios($user));
    }

    public function test_atraso_de_10_dias_nao_e_recuperado(): void
    {
        $user = $this->colaborador('1990-05-10');

        $this->travelTo('2026-05-20 06:00');
        $this->rodar();

        $this->assertSame(0, $this->aniversarios($user));
    }

    public function test_a_janela_cobre_exatamente_7_dias(): void
    {
        $seisDias = $this->colaborador('1990-05-04');
        $seteDias = $this->colaborador('1990-05-03');

        $this->travelTo('2026-05-10 06:00');
        $this->rodar();

        $this->assertSame(1, $this->aniversarios($seisDias));
        $this->assertSame(0, $this->aniversarios($seteDias));
    }

    public function test_interruptor_desligado_nao_paga(): void
    {
        Configuracao::where('chave', 'credito_aniversario')->update(['valor' => '0']);
        $user = $this->colaborador('1990-05-10');

        $this->travelTo('2026-05-10 06:00');
        $this->rodar();

        $this->assertSame(0, $this->aniversarios($user));
    }

    public function test_interruptor_desligado_tambem_nao_paga_aniversario_no_cadastro(): void
    {
        Configuracao::where('chave', 'credito_aniversario')->update(['valor' => '0']);
        $this->travelTo('2026-05-12 10:00');
        $user = $this->colaborador('1990-05-10');

        $this->assertNull(app(Creditos::class)->aniversarioNoCadastro($user, now()));
    }

    public function test_inativo_nao_recebe(): void
    {
        $user = $this->colaborador('1990-05-10', ativo: false);

        $this->travelTo('2026-05-10 06:00');
        $this->rodar();

        $this->assertSame(0, Movimentacao::where('user_id', $user->id)->count());
    }

    public function test_virada_de_ano_paga_o_ano_certo(): void
    {
        $user = $this->colaborador('1990-12-30');

        $this->travelTo('2027-01-02 06:00');
        $this->rodar();

        $this->assertSame(2026, Movimentacao::where('user_id', $user->id)->sole()->ano_referencia);
    }

    public function test_registra_a_ultima_execucao_e_um_resumo_na_auditoria(): void
    {
        $this->travelTo('2026-05-10 06:00');
        $this->rodar();

        $this->assertNotNull(Configuracao::where('chave', CreditosAutomaticos::CHAVE_ULTIMA_EXECUCAO)->value('valor'));
        $resumo = RegistroAuditoria::where('acao', 'creditos_automaticos_executados')->sole();
        $this->assertNull($resumo->user_id);
        $this->assertSame('2026-05-04', $resumo->depois['de']);
        $this->assertSame('2026-05-10', $resumo->depois['ate']);
    }

    public function test_comando_esta_agendado_as_6h(): void
    {
        $agendados = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(fn ($e) => str_contains($e->command ?? '', 'moedas:creditos-automaticos'));

        $this->assertCount(1, $agendados);
        $this->assertSame('0 6 * * *', $agendados->first()->expression);
    }

    // ---- Tempo de empresa ----

    private function faixas(array $faixas): void
    {
        foreach ($faixas as $anos => $valor) {
            FaixaTempoEmpresa::create(['anos_minimos' => $anos, 'valor' => $valor]);
        }
    }

    private function tempoDeEmpresa(User $user): ?Movimentacao
    {
        return Movimentacao::where('user_id', $user->id)->where('chave_automatica', 'tempo_empresa')->first();
    }

    public function test_um_ano_de_empresa_com_faixa_de_1_ano(): void
    {
        $this->faixas([1 => 10]);
        $user = $this->colaborador('1990-01-15', '2025-08-20');

        $this->travelTo('2026-08-20 06:00');
        $this->rodar();

        $mov = $this->tempoDeEmpresa($user);
        $this->assertSame(10, $mov->valor);
        $this->assertSame('Tempo de empresa: 1 ano', $mov->descricao);
    }

    public function test_seis_anos_com_faixas_1_2_e_5_paga_a_de_5(): void
    {
        $this->faixas([1 => 10, 2 => 20, 5 => 50]);
        $user = $this->colaborador('1990-01-15', '2020-08-20');

        $this->travelTo('2026-08-20 06:00');
        $this->rodar();

        $this->assertSame(50, $this->tempoDeEmpresa($user)->valor);
        $this->assertSame('Tempo de empresa: 6 anos', $this->tempoDeEmpresa($user)->descricao);
    }

    public function test_sem_faixa_aplicavel_nao_paga(): void
    {
        $this->faixas([5 => 50]);
        $user = $this->colaborador('1990-01-15', '2023-08-20');

        $this->travelTo('2026-08-20 06:00');
        $this->rodar();

        $this->assertNull($this->tempoDeEmpresa($user));
    }

    public function test_no_ano_da_admissao_nao_paga(): void
    {
        $this->faixas([1 => 10]);
        $user = $this->colaborador('1990-01-15', '2026-01-05');

        $this->travelTo('2026-01-05 06:00');
        $this->rodar();

        $this->assertNull($this->tempoDeEmpresa($user));
    }

    public function test_interruptor_de_tempo_de_empresa_desligado_nao_paga(): void
    {
        $this->faixas([1 => 10]);
        Configuracao::where('chave', 'credito_tempo_empresa')->update(['valor' => '0']);
        $user = $this->colaborador('1990-01-15', '2025-08-20');

        $this->travelTo('2026-08-20 06:00');
        $this->rodar();

        $this->assertNull($this->tempoDeEmpresa($user));
    }

    public function test_tempo_de_empresa_nao_duplica(): void
    {
        $this->faixas([1 => 10]);
        $user = $this->colaborador('1990-01-15', '2025-08-20');

        $this->travelTo('2026-08-20 06:00');
        $this->rodar();
        $this->travelTo('2026-08-22 06:00');
        $this->rodar();

        $this->assertSame(1, Movimentacao::where('user_id', $user->id)->where('chave_automatica', 'tempo_empresa')->count());
    }
}
