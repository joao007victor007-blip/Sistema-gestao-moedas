<?php

namespace Tests\Feature;

use App\Models\Movimentacao;
use App\Models\User;
use App\Services\Saldo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * Saldo como extrato (ESCOPO 2.1, S-35, S-36). Movimentações montadas direto no banco.
 */
class SaldoTest extends TestCase
{
    use RefreshDatabase;

    private function mov(User $user, int $valor, string $origem = 'outro_motivo', ?Movimentacao $estornoDe = null): Movimentacao
    {
        return Movimentacao::create([
            'user_id' => $user->id,
            'valor' => $valor,
            'origem' => $estornoDe ? 'estorno' : $origem,
            'descricao' => 'Teste',
            'estorno_de_id' => $estornoDe?->id,
        ]);
    }

    public function test_sem_movimentacoes_tudo_e_zero(): void
    {
        $resumo = app(Saldo::class)->de(User::factory()->create());

        $this->assertSame([0, 0, 0, 0, 0], [$resumo->acumulado, $resumo->usado, $resumo->reservado, $resumo->atual, $resumo->disponivel()]);
    }

    public function test_entradas_e_saidas(): void
    {
        $user = User::factory()->create();
        $this->mov($user, 50);
        $this->mov($user, 20);
        $this->mov($user, -15);

        $resumo = app(Saldo::class)->de($user);

        $this->assertSame(70, $resumo->acumulado);
        $this->assertSame(15, $resumo->usado);
        $this->assertSame(55, $resumo->atual);
        $this->assertSame(55, $resumo->disponivel());
    }

    public function test_par_estornado_nao_entra_no_acumulado_nem_no_usado(): void
    {
        $user = User::factory()->create();
        $this->mov($user, 50);
        $credito = $this->mov($user, 30);
        $this->mov($user, -30, estornoDe: $credito);   // estorno de entrada
        $debito = $this->mov($user, -15);
        $this->mov($user, 15, estornoDe: $debito);      // estorno de saída
        $this->mov($user, -5);

        $resumo = app(Saldo::class)->de($user);

        $this->assertSame(50, $resumo->acumulado);
        $this->assertSame(5, $resumo->usado);
        $this->assertSame(45, $resumo->atual);
    }

    public function test_saldo_pode_ficar_negativo(): void
    {
        $user = User::factory()->create();
        $this->mov($user, 10);
        $this->mov($user, -25);

        $this->assertSame(-15, app(Saldo::class)->de($user)->atual);
    }

    public function test_varios_colaboradores_sem_uma_consulta_por_pessoa(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create();
        $this->mov($a, 50);
        $this->mov($b, 20);
        $this->mov($b, -5);

        \Illuminate\Support\Facades\DB::enableQueryLog();
        $resumos = app(Saldo::class)->deVarios([$a->id, $b->id, $c->id]);
        $consultas = count(\Illuminate\Support\Facades\DB::getQueryLog());

        // Duas consultas fixas (movimentações e pedidos pendentes), seja qual for o número de pessoas.
        $this->assertSame(2, $consultas);
        $this->assertSame(50, $resumos[$a->id]->atual);
        $this->assertSame(15, $resumos[$b->id]->atual);
        $this->assertSame(0, $resumos[$c->id]->atual);
    }

    public function test_movimentacao_nao_pode_ser_alterada(): void
    {
        $mov = $this->mov(User::factory()->create(), 50);

        $this->expectException(LogicException::class);
        $mov->update(['valor' => 500]);
    }

    public function test_movimentacao_nao_pode_ser_apagada(): void
    {
        $mov = $this->mov(User::factory()->create(), 50);

        $this->expectException(LogicException::class);
        $mov->delete();
    }

    public function test_movimentacoes_nao_podem_ser_alteradas_em_massa(): void
    {
        $this->mov(User::factory()->create(), 50);

        $this->expectException(LogicException::class);
        Movimentacao::query()->update(['valor' => 0]);
    }

    public function test_movimentacoes_nao_podem_ser_apagadas_em_massa(): void
    {
        $this->mov(User::factory()->create(), 50);

        $this->expectException(LogicException::class);
        Movimentacao::where('valor', 50)->delete();
    }

    public function test_tabela_users_nao_tem_coluna_de_saldo(): void
    {
        $colunas = \Illuminate\Support\Facades\Schema::getColumnListing('users');

        $this->assertEmpty(array_filter($colunas, fn ($c) => str_contains($c, 'saldo')));
    }
}
