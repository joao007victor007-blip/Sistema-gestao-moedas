<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Saldos\Historico;
use App\Livewire\Gestor\Saldos\Lista;
use App\Models\Aviso;
use App\Models\Movimentacao;
use App\Models\User;
use App\Services\Avisos;
use App\Services\Movimentacoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Telas Saldos e Histórico, e o serviço de avisos.
 */
class SaldosTelaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['nome' => 'Ze Admin']);
        $this->entrarComo($this->admin);
    }

    private function lancar(User $user, int $valor, string $motivo = 'Teste'): Movimentacao
    {
        return app(Movimentacoes::class)->lancar($user, [
            'tipo' => $valor > 0 ? 'credito' : 'debito', 'valor' => (string) abs($valor), 'motivo' => $motivo,
        ], $this->admin);
    }

    public function test_paginas_abrem(): void
    {
        $user = User::factory()->create();

        $this->get('/gestor/saldos')->assertOk()->assertSeeLivewire(Lista::class);
        $this->get("/gestor/saldos/{$user->id}")->assertOk()->assertSeeLivewire(Historico::class);
    }

    public function test_lista_mostra_os_numeros_de_cada_colaborador(): void
    {
        $ana = User::factory()->create(['nome' => 'Ana Fictícia']);
        $this->lancar($ana, 50);
        $estornar = $this->lancar($ana, 30);
        app(Movimentacoes::class)->estornar($estornar, 'Engano', $this->admin);
        $this->lancar($ana, -15);

        $linha = app(\App\Services\Saldo::class)->consultaColaboradores()->where('users.id', $ana->id)->sole();

        $this->assertSame(50, (int) $linha->saldo_acumulado);
        $this->assertSame(15, (int) $linha->saldo_usado);
        $this->assertSame(35, (int) $linha->saldo_atual);
        $this->assertSame(0, (int) $linha->saldo_reservado);
        $this->assertSame(35, (int) $linha->saldo_disponivel);

        Livewire::test(Lista::class)->assertSee('Ana Fictícia')->assertSee('+50');
    }

    public function test_filtro_de_negativos_e_ordenacao(): void
    {
        $negativo = User::factory()->create(['nome' => 'Bruno Negativo']);
        $positivo = User::factory()->create(['nome' => 'Carla Positiva']);
        $this->lancar($negativo, -20);
        $this->lancar($positivo, 80);

        Livewire::test(Lista::class)
            ->set('faixa', 'negativos')
            ->assertSee('Bruno Negativo')
            ->assertDontSee('Carla Positiva')
            ->set('faixa', 'todos')
            ->set('minimo', '50')
            ->assertSee('Carla Positiva')
            ->assertDontSee('Bruno Negativo')
            ->set('minimo', '')
            ->call('ordenar', 'saldo_atual')
            ->call('ordenar', 'saldo_atual')
            ->assertSeeInOrder(['Carla Positiva', 'Ze Admin', 'Bruno Negativo']);
    }

    public function test_ordenacao_por_campo_invalido_e_recusada(): void
    {
        Livewire::test(Lista::class)->call('ordenar', 'password')->assertNotFound();
    }

    public function test_exportacao_de_saldos(): void
    {
        $this->lancar(User::factory()->create(), 10);

        Livewire::test(Lista::class)->call('exportar')->assertFileDownloaded();
        $this->assertDatabaseHas('auditoria', ['acao' => 'exportacao', 'entidade' => 'Saldos']);
    }

    public function test_historico_filtra_por_tipo_autor_e_periodo(): void
    {
        $user = User::factory()->create();
        $this->travelTo('2026-03-01 10:00');
        $this->lancar($user, 40, 'Entrada de março');
        $this->travelTo('2026-04-01 10:00');
        $this->lancar($user, -10, 'Saída de abril');
        app(\App\Services\Creditos::class)->boasVindas($user); // autor Sistema

        Livewire::test(Historico::class, ['user' => $user])
            ->assertSee('Entrada de março')->assertSee('Saída de abril')->assertSee('Boas-vindas')
            ->set('tipo', 'saidas')
            ->assertSee('Saída de abril')->assertDontSee('Entrada de março')
            ->set('tipo', 'todos')->set('autor', 'sistema')
            ->assertSee('Boas-vindas')->assertDontSee('Saída de abril')
            ->set('autor', '')->set('inicio', '2026-03-01')->set('fim', '2026-03-31')
            ->assertSee('Entrada de março')->assertDontSee('Saída de abril');
    }

    public function test_exportacao_do_historico(): void
    {
        $user = User::factory()->create();
        $this->lancar($user, 10);

        Livewire::test(Historico::class, ['user' => $user])->call('exportar')->assertFileDownloaded();
    }

    public function test_avisos_contam_e_marcam_como_lidos(): void
    {
        $user = User::factory()->create();
        $this->lancar($user, 1, 'Pontualidade');
        $this->lancar($user, -1, 'Atraso');

        $avisos = app(Avisos::class);
        $this->assertSame(2, $avisos->naoLidos($user));
        $this->assertSame(['Foi descontada 1 moeda: Atraso', 'Você ganhou 1 moeda: Pontualidade'], $avisos->listar($user)->pluck('texto')->all());

        $avisos->marcarTodosComoLidos($user);
        $this->assertSame(0, $avisos->naoLidos($user));
        $this->assertSame(2, Aviso::whereNotNull('lido_em')->count());
    }
}
