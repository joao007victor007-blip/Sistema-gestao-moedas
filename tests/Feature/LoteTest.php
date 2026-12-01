<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Movimentacoes as TelaMovimentacoes;
use App\Models\Acao;
use App\Models\Movimentacao;
use App\Models\Setor;
use App\Models\User;
use App\Services\Movimentacoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lançamento em lote (ESCOPO 2.5).
 */
class LoteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Setor $obras;

    private Acao $mutirao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->obras = Setor::create(['nome' => 'Obras']);
        $this->admin = User::factory()->admin()->create(['setor_id' => $this->obras->id]);
        $this->entrarComo($this->admin);
        $this->mutirao = Acao::create(['nome' => 'Mutirão', 'tipo' => 'credito', 'valor' => 10]);
    }

    public function test_lote_por_setor_retira_o_admin_ignora_inativos_e_usa_o_mesmo_lote_id(): void
    {
        $ativos = User::factory()->count(3)->create(['setor_id' => $this->obras->id]);
        $inativo = User::factory()->inativo()->create(['setor_id' => $this->obras->id]);
        $outroSetor = User::factory()->create();

        $previa = app(Movimentacoes::class)->destinatariosLote('setor', [], $this->obras->id, $this->admin);
        $this->assertTrue($previa['autor_retirado']);
        $this->assertSame(1, $previa['inativos_ignorados']);
        $this->assertEqualsCanonicalizing($ativos->modelKeys(), $previa['destinatarios']->modelKeys());

        $resultado = app(Movimentacoes::class)->lancarLote('setor', [], $this->obras->id, ['acao_id' => $this->mutirao->id], $this->admin);

        $this->assertSame(3, $resultado['quantidade']);
        $movs = Movimentacao::all();
        $this->assertCount(3, $movs);
        $this->assertSame([$resultado['lote_id']], $movs->pluck('lote_id')->unique()->values()->all());
        $this->assertEqualsCanonicalizing($ativos->modelKeys(), $movs->pluck('user_id')->all());
        $this->assertFalse($movs->contains('user_id', $this->admin->id));
        $this->assertFalse($movs->contains('user_id', $inativo->id));
        $this->assertFalse($movs->contains('user_id', $outroSetor->id));
    }

    public function test_lote_para_todos_os_ativos(): void
    {
        User::factory()->count(4)->create();
        User::factory()->inativo()->create();

        $resultado = app(Movimentacoes::class)->lancarLote('todos', [], null, ['tipo' => 'credito', 'valor' => '5', 'motivo' => 'Meta do mês'], $this->admin);

        $this->assertSame(4, $resultado['quantidade']);
        $this->assertSame(4, Movimentacao::where('lote_id', $resultado['lote_id'])->count());
    }

    public function test_lote_de_selecionados_ignora_o_proprio_admin_mesmo_se_enviado(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        $resultado = app(Movimentacoes::class)->lancarLote('selecionados', [$a->id, $b->id, $this->admin->id], null, ['acao_id' => $this->mutirao->id], $this->admin);

        $this->assertSame(2, $resultado['quantidade']);
        $this->assertSame(0, Movimentacao::where('user_id', $this->admin->id)->count());
    }

    public function test_lote_sem_ninguem_e_recusado(): void
    {
        $this->expectException(\App\Exceptions\RegraDeNegocio::class);
        $this->expectExceptionMessage('Nenhum colaborador ativo para receber este lote.');

        app(Movimentacoes::class)->lancarLote('selecionados', [$this->admin->id], null, ['acao_id' => $this->mutirao->id], $this->admin);
    }

    public function test_tela_lote_mostra_previa_com_aviso_de_admin_retirado(): void
    {
        User::factory()->create(['setor_id' => $this->obras->id, 'nome' => 'Pessoa Da Obra']);

        Livewire::test(TelaMovimentacoes::class)
            ->set('modo', 'lote')
            ->set('criterio', 'setor')
            ->set('setorId', (string) $this->obras->id)
            ->set('acaoId', (string) $this->mutirao->id)
            ->call('verPrevia')
            ->assertSet('emPrevia', true)
            ->assertSee('Pessoa Da Obra')
            ->assertSee('Você foi retirado do lote')
            ->call('confirmar')
            ->assertSet('aviso', 'Lote lançado para 1 colaborador(es).');
    }
}
