<?php

namespace Tests\Feature;

use App\Livewire\Gestor\CargosSetores;
use App\Models\Cargo;
use App\Models\Setor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tela Cargos e setores: item em uso não pode ser excluído.
 */
class CargosSetoresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entrarComo(User::factory()->admin()->create());
    }

    public function test_pagina_abre(): void
    {
        $this->get('/gestor/cargos-setores')->assertOk()->assertSeeLivewire(CargosSetores::class);
    }

    public function test_cria_renomeia_e_exclui(): void
    {
        $tela = Livewire::test(CargosSetores::class)
            ->set('novoCargo', '  Eletricista  ')
            ->call('criar', 'cargo')
            ->assertSet('erro', null)
            ->assertSee('Eletricista');

        $cargo = Cargo::where('nome', 'Eletricista')->sole();

        $tela->call('editar', 'cargo', $cargo->id)
            ->set('editandoNome', 'Eletricista predial')
            ->call('salvarEdicao')
            ->assertSet('erro', null);
        $this->assertSame('Eletricista predial', $cargo->fresh()->nome);

        $tela->call('excluir', 'cargo', $cargo->id)->assertSet('erro', null);
        $this->assertModelMissing($cargo);
    }

    public function test_nome_repetido_e_recusado(): void
    {
        Setor::create(['nome' => 'Obras']);

        Livewire::test(CargosSetores::class)
            ->set('novoSetor', 'Obras')
            ->call('criar', 'setor')
            ->assertSet('erro', 'Já existe um setor com esse nome.');
    }

    public function test_item_em_uso_nao_pode_ser_excluido(): void
    {
        $setor = Setor::create(['nome' => 'Obras']);
        User::factory()->create(['setor_id' => $setor->id]);

        Livewire::test(CargosSetores::class)
            ->call('excluir', 'setor', $setor->id)
            ->assertSet('erro', 'Este setor está em uso por colaboradores e não pode ser excluído.');

        $this->assertModelExists($setor);
    }
}
