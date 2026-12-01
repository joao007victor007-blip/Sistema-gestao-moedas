<?php

namespace Tests\Feature;

use App\Exceptions\RegraDeNegocio;
use App\Models\Aviso;
use App\Models\Resgate;
use App\Models\User;
use App\Services\Fornecedores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\MontaResgates;
use Tests\TestCase;

/**
 * Etapas de entrega e comentários (ESCOPO 2.6 itens 9 e 10).
 */
class ResgateEtapasTest extends TestCase
{
    use MontaResgates, RefreshDatabase;

    private User $admin;

    private User $colaborador;

    private Resgate $resgate;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
        $this->colaborador = $this->comSaldo(1000);
        $fornecedor = $this->fornecedor(['Solicitado ao fornecedor', 'Encaminhado ao financeiro']);
        $this->resgate = $this->pedidoAprovado($this->colaborador, $this->produto(100, fornecedor: $fornecedor), $this->admin);
    }

    private function etapa(string $nome)
    {
        return $this->resgate->etapas()->where('nome', $nome)->sole();
    }

    private function nomes(): array
    {
        return $this->resgate->etapas()->pluck('nome')->all();
    }

    public function test_etapas_sao_copiadas_na_aprovacao_e_nao_mudam_com_o_modelo(): void
    {
        $this->assertSame(['Solicitado ao fornecedor', 'Encaminhado ao financeiro', 'Entregue ao colaborador'], $this->nomes());

        $fornecedor = $this->resgate->produto->fornecedor;
        app(Fornecedores::class)->salvar($fornecedor, ['nome' => $fornecedor->nome], ['Entregue ao colaborador', 'Outra etapa']);

        $this->assertSame(['Solicitado ao fornecedor', 'Encaminhado ao financeiro', 'Entregue ao colaborador'], $this->nomes());
    }

    public function test_etapas_sao_concluidas_em_ordem_e_a_ultima_encerra_como_entregue(): void
    {
        try {
            $this->servico()->concluirEtapa($this->resgate, $this->etapa('Encaminhado ao financeiro'), $this->admin);
            $this->fail('Fora de ordem deveria falhar.');
        } catch (RegraDeNegocio $e) {
            $this->assertSame('Conclua as etapas em ordem: a próxima é "Solicitado ao fornecedor".', $e->getMessage());
        }

        $this->servico()->concluirEtapa($this->resgate, $this->etapa('Solicitado ao fornecedor'), $this->admin);
        $this->servico()->concluirEtapa($this->resgate, $this->etapa('Encaminhado ao financeiro'), $this->admin);
        $this->assertSame(Resgate::APROVADO, $this->resgate->fresh()->status);

        $this->servico()->concluirEtapa($this->resgate, $this->etapa('Entregue ao colaborador'), $this->admin);

        $resgate = $this->resgate->fresh();
        $this->assertSame(Resgate::ENTREGUE, $resgate->status);
        $this->assertNotNull($resgate->entregue_em);
        $concluida = $this->etapa('Solicitado ao fornecedor');
        $this->assertSame($this->admin->id, $concluida->concluida_por);
        $this->assertNotNull($concluida->concluida_em);
        $this->assertStringStartsWith('Seu pedido foi entregue', Aviso::where('user_id', $this->colaborador->id)->latest('id')->first()->texto);
    }

    public function test_pular_e_incluir_etapa_so_neste_resgate(): void
    {
        $this->servico()->pularEtapa($this->resgate, $this->etapa('Solicitado ao fornecedor'), $this->admin);
        $this->servico()->incluirEtapa($this->resgate, 'Conferência no almoxarifado', $this->admin);

        $this->assertSame(['Solicitado ao fornecedor', 'Encaminhado ao financeiro', 'Conferência no almoxarifado', 'Entregue ao colaborador'], $this->nomes());
        $this->assertTrue($this->etapa('Solicitado ao fornecedor')->pulada);
        $this->assertSame('Encaminhado ao financeiro', $this->resgate->fresh()->proximaEtapa()->nome);

        // O modelo do fornecedor continua igual.
        $this->assertSame(['Solicitado ao fornecedor', 'Encaminhado ao financeiro', 'Entregue ao colaborador'], $this->resgate->produto->fornecedor->fresh()->fluxoCompleto());
    }

    public function test_renomear_etapa_mas_nunca_a_final(): void
    {
        $this->servico()->renomearEtapa($this->resgate, $this->etapa('Encaminhado ao financeiro'), 'Enviado ao financeiro', $this->admin);
        $this->assertContains('Enviado ao financeiro', $this->nomes());

        $this->expectException(RegraDeNegocio::class);
        $this->servico()->renomearEtapa($this->resgate, $this->etapa('Entregue ao colaborador'), 'Retirado', $this->admin);
    }

    public function test_etapa_final_nao_pode_ser_pulada(): void
    {
        $this->expectException(RegraDeNegocio::class);
        $this->expectExceptionMessage('A etapa "Entregue ao colaborador" não pode ser pulada.');
        $this->servico()->pularEtapa($this->resgate, $this->etapa('Entregue ao colaborador'), $this->admin);
    }

    public function test_etapas_so_em_pedido_aprovado(): void
    {
        $pendente = $this->servico()->pedir($this->comSaldo(500), $this->produto(100));

        $this->expectException(RegraDeNegocio::class);
        $this->servico()->incluirEtapa($pendente, 'Qualquer', $this->admin);
    }

    public function test_comentario_visivel_avisa_e_nota_interna_nao(): void
    {
        $avisosAntes = Aviso::where('user_id', $this->colaborador->id)->count();

        $this->servico()->comentar($this->resgate, $this->admin, 'Chega na sexta-feira.', false, $this->etapa('Solicitado ao fornecedor')->id);
        $this->servico()->comentar($this->resgate, $this->admin, 'Fornecedor atrasou o boleto.', true);

        $this->assertSame($avisosAntes + 1, Aviso::where('user_id', $this->colaborador->id)->count());
        $comentarios = $this->resgate->comentarios()->get();
        $this->assertSame([false, true], $comentarios->pluck('interno')->all());
        $this->assertSame('Solicitado ao fornecedor', $comentarios->first()->etapa->nome);
    }

    public function test_etapas_do_fornecedor_nao_avisam_o_colaborador_so_a_entrega(): void
    {
        // Decisão do RH (01/12/2026): o colaborador não vê as etapas do fornecedor.
        $antes = Aviso::where('user_id', $this->colaborador->id)->count();

        $this->servico()->concluirEtapa($this->resgate, $this->etapa('Solicitado ao fornecedor'), $this->admin);
        $this->servico()->concluirEtapa($this->resgate, $this->etapa('Encaminhado ao financeiro'), $this->admin);
        $this->assertSame($antes, Aviso::where('user_id', $this->colaborador->id)->count());

        $this->servico()->concluirEtapa($this->resgate, $this->etapa('Entregue ao colaborador'), $this->admin);
        $this->assertSame($antes + 1, Aviso::where('user_id', $this->colaborador->id)->count());
        $this->assertStringStartsWith('Seu pedido foi entregue', Aviso::where('user_id', $this->colaborador->id)->latest('id')->first()->texto);
    }

    public function test_admin_nao_avanca_etapa_do_proprio_pedido(): void
    {
        $admin = $this->comSaldo(500, User::factory()->admin()->create());
        $proprio = $this->pedidoAprovado($admin, $this->produto(100), $this->admin);

        $this->expectException(RegraDeNegocio::class);
        $this->servico()->concluirEtapa($proprio, $proprio->etapas()->first(), $admin);
    }
}
