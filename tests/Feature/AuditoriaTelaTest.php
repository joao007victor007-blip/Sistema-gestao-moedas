<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Auditoria\Registros;
use App\Livewire\Gestor\Auditoria\StatusSistema;
use App\Logging\MascararDadosPessoais;
use App\Models\Configuracao;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\Auditoria;
use App\Services\Backups;
use App\Services\CreditosAutomaticos;
use App\Services\Status;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tela de auditoria (S-62), status do sistema (S-67) e logs sem CPF (S-58).
 */
class AuditoriaTelaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-20 10:00');
        $this->admin = User::factory()->admin()->create(['nome' => 'Admin Auditor']);
        $this->entrarComo($this->admin);
    }

    public function test_paginas_abrem(): void
    {
        $this->get('/gestor/auditoria')->assertOk()->assertSeeLivewire(Registros::class);
        $this->get('/gestor/auditoria/status')->assertOk()->assertSeeLivewire(StatusSistema::class);
        $this->get('/gestor/auditoria/backups')->assertOk();
    }

    public function test_lista_filtra_e_mostra_detalhe_sem_cpf_completo(): void
    {
        $colaborador = User::factory()->create();
        $registro = Auditoria::registrar('colaborador_editado', $colaborador, ['cpf' => $colaborador->cpf, 'nome' => 'Antes'], ['cpf' => $colaborador->cpf, 'nome' => 'Depois']);
        Auth()->forgetUser();
        Auditoria::registrar('acao_automatica_teste');
        $this->entrarComo($this->admin);

        // Confere as células da tabela (os nomes também aparecem no filtro "Ação").
        $tela = Livewire::test(Registros::class)
            ->assertSeeHtml('>colaborador_editado</td>')->assertSeeHtml('>acao_automatica_teste</td>')
            ->set('autor', 'sistema')
            ->assertSeeHtml('>acao_automatica_teste</td>')->assertDontSeeHtml('>colaborador_editado</td>')
            ->set('autor', '')->set('acao', 'colaborador_editado')
            ->assertDontSeeHtml('>acao_automatica_teste</td>')
            ->call('abrir', $registro->id)
            ->assertSee('Antes')->assertSee('Depois')
            ->assertSee($colaborador->cpf_mascarado);

        $this->assertStringNotContainsString($colaborador->cpf, $tela->html());
    }

    public function test_exportacao_da_auditoria_tambem_e_registrada(): void
    {
        Livewire::test(Registros::class)->call('exportar')->assertFileDownloaded();

        $this->assertDatabaseHas('auditoria', ['acao' => 'exportacao', 'entidade' => 'Auditoria']);
    }

    public function test_tela_nao_tem_como_alterar_nem_apagar(): void
    {
        $metodos = get_class_methods(Registros::class);

        foreach (['excluir', 'apagar', 'editar', 'salvar', 'update', 'delete'] as $proibido) {
            $this->assertNotContains($proibido, $metodos);
        }
    }

    public function test_status_acusa_atraso_depois_de_26_horas(): void
    {
        foreach ([Status::CHAVE_CRON, CreditosAutomaticos::CHAVE_ULTIMA_EXECUCAO, Backups::CHAVE_ULTIMA_EXECUCAO] as $chave) {
            Configuracao::updateOrCreate(['chave' => $chave], ['valor' => now()->toIso8601String()]);
        }
        $status = app(Status::class);
        $this->assertFalse($status->temAlerta());

        $this->travel(25)->hours();
        $itens = $status->verificacoes();
        $this->assertSame('ok', $itens['backup']['situacao']);
        $this->assertSame('atencao', $itens['cron']['situacao']);

        $this->travel(2)->hours();
        $itens = $status->verificacoes();
        $this->assertSame('alerta', $itens['backup']['situacao']);
        $this->assertSame('alerta', $itens['creditos']['situacao']);
        $this->assertTrue($status->temAlerta());

        Livewire::test(StatusSistema::class)->assertSee('Atrasado');
    }

    public function test_status_sem_nenhuma_execucao_e_alerta(): void
    {
        $this->assertSame('alerta', app(Status::class)->verificacoes()['backup']['situacao']);
        $this->get('/gestor')->assertSee('Alguma rotina automática está atrasada');
    }

    public function test_cron_registra_a_execucao(): void
    {
        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertNotNull(Configuracao::where('chave', Status::CHAVE_CRON)->value('valor'));
    }

    public function test_logs_mascaram_cpf_e_senha(): void
    {
        $this->assertSame(
            'Duplicate entry \'***.948.164-**\' for key; também ***.948.164-**',
            MascararDadosPessoais::mascarar("Duplicate entry '21994816465' for key; também 219.948.164-65"),
        );
        // Números maiores (ex.: valores, ids longos) não são confundidos com CPF.
        $this->assertSame('pedido 123456789012', MascararDadosPessoais::mascarar('pedido 123456789012'));
    }

    public function test_colaborador_nao_acessa(): void
    {
        $this->entrarComo(User::factory()->create());

        $this->get('/gestor/auditoria')->assertForbidden();
        $this->get('/gestor/auditoria/backups')->assertForbidden();
    }
}
