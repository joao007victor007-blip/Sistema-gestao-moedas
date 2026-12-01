<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Dashboard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\MontaResgates;
use Tests\TestCase;

/**
 * Dashboard do Gestor Moedas com números conferidos num cenário montado.
 */
class DashboardTest extends TestCase
{
    use MontaResgates, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo('2026-11-15 10:00');
        $this->admin = User::factory()->admin()->create(['data_nascimento' => '1980-03-03', 'data_admissao' => '2015-03-03']);
        $this->entrarComo($this->admin);
    }

    public function test_pagina_abre(): void
    {
        $this->get('/gestor')->assertOk()->assertSeeLivewire(Dashboard::class);
    }

    public function test_numeros_do_dashboard(): void
    {
        $this->orcamento('300.00');

        // 1 em entrega (consome R$ 100), 1 pendente que cabe (R$ 150 ≤ 200), 1 que não cabe (R$ 250).
        $this->pedidoAprovado($this->comSaldo(500, $this->ativo('1990-01-01', '2020-01-01')), $this->produto(10, '100.00'), $this->admin);
        $this->servico()->pedir($this->comSaldo(500, $this->ativo('1990-01-01', '2020-01-01')), $this->produto(10, '150.00'));
        $this->servico()->pedir($this->comSaldo(500, $this->ativo('1990-01-01', '2020-01-01')), $this->produto(10, '250.00'));

        // Aniversariantes de novembro (só ativos) e tempo de empresa (com os anos).
        $this->ativo('1992-11-20', '2019-05-05', 'Bia Aniversário');
        $this->ativo('1985-11-03', '2021-11-08', 'Caio Dois Em Um');
        $this->ativo('1990-06-06', '2026-11-01', 'Dani Admitida Este Ano');
        User::factory()->inativo()->create(['nome' => 'Edu Inativo', 'data_nascimento' => '1990-11-10']);

        Livewire::test(Dashboard::class)
            ->assertViewHas('pendentes', 1)
            ->assertViewHas('aguardando', 1)
            ->assertViewHas('emEntrega', 1)
            ->assertViewHas('orcamento', fn ($o) => $o['valor'] === 30000 && $o['usado'] === 10000 && $o['disponivel'] === 20000 && $o['percentual'] === 33)
            ->assertViewHas('aniversariantes', fn ($l) => $l->pluck('user.nome')->all() === ['Caio Dois Em Um', 'Bia Aniversário'])
            ->assertViewHas('tempoDeEmpresa', fn ($l) => $l->count() === 1 && $l[0]['user']->nome === 'Caio Dois Em Um' && $l[0]['anos'] === 5 && $l[0]['dia'] === 8)
            ->assertViewHas('ativos', 7)
            ->assertViewHas('inativos', 1)
            ->assertSee('R$ 300,00')
            ->assertDontSee('Edu Inativo');
    }

    public function test_aviso_quando_o_mes_nao_tem_orcamento(): void
    {
        Livewire::test(Dashboard::class)->assertSee('Sem orçamento cadastrado para este mês');
    }

    public function test_colaborador_nao_acessa(): void
    {
        $this->entrarComo(User::factory()->create());

        $this->get('/gestor')->assertForbidden();
    }

    private function ativo(string $nascimento, string $admissao, ?string $nome = null): User
    {
        return User::factory()->create(array_filter(['nome' => $nome, 'data_nascimento' => $nascimento, 'data_admissao' => $admissao]));
    }
}
