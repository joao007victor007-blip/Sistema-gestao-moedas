<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Layouts base dos dois painéis.
 */
class LayoutsTest extends TestCase
{
    use RefreshDatabase;

    public function test_painel_do_colaborador_tem_o_menu_completo(): void
    {
        $resposta = $this->entrarComo(User::factory()->create())->get('/');

        $resposta->assertOk();
        $resposta->assertSee('Suas moedas');
        $resposta->assertSee('Moedas Horizonte');
        $resposta->assertSee('Início');
        $resposta->assertSee('Loja');
        $resposta->assertSee('Meus pedidos');
        $resposta->assertSee('Avisos');
        $resposta->assertSee('Minha conta');
        $resposta->assertSee('lang="pt-BR"', false);
    }

    public function test_tela_de_entrar_nao_mostra_os_menus(): void
    {
        $resposta = $this->get('/entrar');

        $resposta->assertOk();
        $resposta->assertDontSee('Loja');
        $resposta->assertDontSee('Meus pedidos');
        $resposta->assertDontSee('Minha conta');
    }

    public function test_layout_do_gestor_lista_as_12_telas(): void
    {
        $admin = User::factory()->admin()->create(['nome' => 'Admin Fictício']);

        $resposta = $this->entrarComo($admin)->get('/gestor');

        $resposta->assertOk();
        $resposta->assertSee('Gestor Moedas');
        $resposta->assertSee('Admin Fictício');
        $resposta->assertSee('Meu painel');
        $resposta->assertSee('Sair');

        $telas = ['Dashboard', 'Colaboradores', 'Importação', 'Cargos e setores', 'Valores', 'Movimentações',
            'Saldos', 'Resgates', 'Loja', 'Fornecedores', 'Orçamento', 'Auditoria'];

        foreach ($telas as $tela) {
            $resposta->assertSee($tela);
        }
    }
}
