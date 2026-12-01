<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Fornecedores\Formulario;
use App\Livewire\Gestor\Fornecedores\Lista;
use App\Models\Fornecedor;
use App\Models\Produto;
use App\Models\RegistroAuditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Fornecedores e modelo de fluxo de entrega (ESCOPO seção 4).
 */
class FornecedoresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entrarComo(User::factory()->admin()->create());
    }

    private function criar(string $nome = 'Loja do Bairro', array $etapas = []): Fornecedor
    {
        $tela = Livewire::test(Formulario::class)->set('nome', $nome);
        foreach ($etapas as $etapa) {
            $tela->set('novaEtapa', $etapa)->call('adicionarEtapa');
        }
        $tela->call('salvar')->assertHasNoErrors()->assertRedirect(route('gestor.fornecedores.index'));

        return Fornecedor::where('nome', $nome)->sole();
    }

    public function test_paginas_abrem(): void
    {
        $f = Fornecedor::create(['nome' => 'Teste']);

        $this->get('/gestor/fornecedores')->assertOk()->assertSeeLivewire(Lista::class);
        $this->get('/gestor/fornecedores/novo')->assertOk()->assertSeeLivewire(Formulario::class);
        $this->get("/gestor/fornecedores/{$f->id}/editar")->assertOk();
    }

    public function test_fluxo_sempre_termina_em_entregue_ao_colaborador(): void
    {
        $f = $this->criar('Papelaria', ['Solicitado ao fornecedor', 'Encaminhado ao financeiro']);

        $this->assertSame(
            ['Solicitado ao fornecedor', 'Encaminhado ao financeiro', 'Entregue ao colaborador'],
            $f->fluxoCompleto(),
        );
    }

    public function test_fluxo_minimo_e_so_a_etapa_de_entrega(): void
    {
        $f = $this->criar('Sem Etapas');

        $this->assertSame(['Entregue ao colaborador'], $f->fluxoCompleto());
        $this->assertTrue($f->etapas()->sole()->e_entrega);
    }

    public function test_etapa_de_entrega_e_obrigatoria_e_unica(): void
    {
        Livewire::test(Formulario::class)
            ->set('novaEtapa', 'entregue AO colaborador')
            ->call('adicionarEtapa')
            ->assertSet('erro', '"Entregue ao colaborador" já faz parte do fluxo. Use as setas para mudar a posição.')
            ->assertSet('etapas', ['Entregue ao colaborador'])
            ->call('removerEtapa', 0)
            ->assertSet('erro', 'A etapa "Entregue ao colaborador" é obrigatória e não pode ser removida.')
            ->assertSet('etapas', ['Entregue ao colaborador']);

        $servico = app(\App\Services\Fornecedores::class);

        try {
            $servico->validarEtapas(['Compra']);
            $this->fail('Sem a etapa de entrega deveria falhar.');
        } catch (\App\Exceptions\RegraDeNegocio $e) {
            $this->assertSame('O fluxo precisa ter a etapa "Entregue ao colaborador".', $e->getMessage());
        }

        $this->expectException(\App\Exceptions\RegraDeNegocio::class);
        $this->expectExceptionMessage('só pode aparecer uma vez');
        $servico->validarEtapas(['Entregue ao colaborador', 'Compra', 'entregue ao colaborador']);
    }

    public function test_nova_etapa_entra_antes_da_entrega(): void
    {
        Livewire::test(Formulario::class)
            ->set('novaEtapa', 'Solicitação do voucher')->call('adicionarEtapa')
            ->set('novaEtapa', 'Emissão da nota')->call('adicionarEtapa')
            ->assertSet('etapas', ['Solicitação do voucher', 'Emissão da nota', 'Entregue ao colaborador']);
    }

    public function test_entrega_pode_vir_antes_da_nota_fiscal(): void
    {
        // Voucher: entrega ao colaborador e só depois a emissão da nota.
        $f = $this->criar('Vouchers', ['Solicitação do voucher', 'Emissão da nota']);

        Livewire::test(Formulario::class, ['fornecedor' => $f])
            ->assertSet('etapas', ['Solicitação do voucher', 'Emissão da nota', 'Entregue ao colaborador'])
            ->call('subir', 2)
            ->assertSet('etapas', ['Solicitação do voucher', 'Entregue ao colaborador', 'Emissão da nota'])
            ->call('salvar')
            ->assertHasNoErrors();

        $f->refresh();
        $this->assertSame(['Solicitação do voucher', 'Entregue ao colaborador', 'Emissão da nota'], $f->fluxoCompleto());
        $this->assertSame([false, true, false], $f->etapas->pluck('e_entrega')->all());
    }

    public function test_reordenar_renomear_e_remover_etapas(): void
    {
        $f = $this->criar('Ordem', ['A', 'B', 'C']);

        Livewire::test(Formulario::class, ['fornecedor' => $f])
            ->assertSet('etapas', ['A', 'B', 'C', 'Entregue ao colaborador'])
            ->call('descer', 0)
            ->assertSet('etapas', ['B', 'A', 'C', 'Entregue ao colaborador'])
            ->call('subir', 2)
            ->assertSet('etapas', ['B', 'C', 'A', 'Entregue ao colaborador'])
            ->set('etapas.1', 'C renomeada')
            ->call('removerEtapa', 0)
            ->assertSet('etapas', ['C renomeada', 'A', 'Entregue ao colaborador'])
            ->call('salvar')
            ->assertHasNoErrors();

        $this->assertSame(['C renomeada', 'A', 'Entregue ao colaborador'], $f->fresh()->fluxoCompleto());

        $registro = RegistroAuditoria::where('acao', 'fornecedor_alterado')->sole();
        $this->assertSame(['A', 'B', 'C', 'Entregue ao colaborador'], $registro->antes['etapas']);
        $this->assertSame(['C renomeada', 'A', 'Entregue ao colaborador'], $registro->depois['etapas']);
    }

    public function test_etapa_repetida_ou_vazia_e_recusada(): void
    {
        Livewire::test(Formulario::class)
            ->set('novaEtapa', 'Compra')->call('adicionarEtapa')
            ->set('novaEtapa', 'compra')->call('adicionarEtapa')
            ->assertSet('erro', 'A etapa "compra" está repetida.')
            ->set('novaEtapa', '   ')->call('adicionarEtapa')
            ->assertSet('erro', 'Uma das etapas está sem nome.');
    }

    public function test_nome_repetido_e_telefone_invalido(): void
    {
        Fornecedor::create(['nome' => 'Existente']);

        Livewire::test(Formulario::class)->set('nome', 'Existente')->call('salvar')->assertHasErrors(['nome']);
        Livewire::test(Formulario::class)->set('nome', 'Novo')->set('telefone', '123')->call('salvar')->assertHasErrors(['telefone']);
    }

    public function test_inativar_e_excluir(): void
    {
        $comProduto = $this->criar('Com Produto');
        Produto::create(['nome' => 'Caneca', 'fornecedor_id' => $comProduto->id, 'valor_real' => '10.00', 'valor_moedas' => 50]);
        $semProduto = $this->criar('Sem Produto');

        Livewire::test(Lista::class)
            ->call('excluir', $comProduto->id)
            ->assertSet('erro', 'Este fornecedor tem produtos e não pode ser excluído. Você pode inativá-lo.')
            ->call('alternarAtivo', $comProduto->id)
            ->assertSet('erro', null)
            ->call('excluir', $semProduto->id)
            ->assertSet('erro', null);

        $this->assertFalse($comProduto->fresh()->ativo);
        $this->assertModelMissing($semProduto);
    }

    public function test_colaborador_nao_acessa(): void
    {
        $this->entrarComo(User::factory()->create());

        $this->get('/gestor/fornecedores')->assertForbidden();
        Livewire::test(Formulario::class)->assertForbidden();
    }
}
