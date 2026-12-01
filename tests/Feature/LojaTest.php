<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Loja\Formulario;
use App\Livewire\Gestor\Loja\Lista;
use App\Models\Fornecedor;
use App\Models\Produto;
use App\Models\RegistroAuditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Loja: produtos e fotos (ESCOPO seção 4; S-49, S-50).
 */
class LojaTest extends TestCase
{
    use RefreshDatabase;

    private Fornecedor $fornecedor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->entrarComo(User::factory()->admin()->create());
        $this->fornecedor = Fornecedor::create(['nome' => 'Fornecedor Ativo']);
    }

    private function formulario(array $campos = [])
    {
        $tela = Livewire::test(Formulario::class);
        foreach (array_merge([
            'nome' => 'Caixa de som',
            'descricao' => 'Bluetooth, à prova d’água',
            'fornecedor_id' => (string) $this->fornecedor->id,
            'valor_real' => '1.234,56',
            'valor_moedas' => '300',
        ], $campos) as $campo => $valor) {
            $tela->set($campo, $valor);
        }

        return $tela;
    }

    private function arquivoDaFoto(Produto $produto): string
    {
        return Storage::disk('local')->path('produtos/'.$produto->foto);
    }

    public function test_paginas_abrem(): void
    {
        $p = Produto::create(['nome' => 'X', 'fornecedor_id' => $this->fornecedor->id, 'valor_real' => '1.00', 'valor_moedas' => 1]);

        $this->get('/gestor/loja')->assertOk()->assertSeeLivewire(Lista::class);
        $this->get('/gestor/loja/novo')->assertOk()->assertSeeLivewire(Formulario::class);
        $this->get("/gestor/loja/{$p->id}/editar")->assertOk();
    }

    public function test_valor_real_aceita_formato_brasileiro_e_grava_decimal(): void
    {
        $this->formulario()->call('salvar')->assertHasNoErrors()->assertRedirect(route('gestor.loja.index'));

        $produto = Produto::sole();
        $this->assertSame('1234.56', (string) $produto->valor_real);
        $this->assertSame('R$ 1.234,56', $produto->valor_real_formatado);
        $this->assertSame(300, $produto->valor_moedas);
    }

    public function test_campos_obrigatorios_e_limites(): void
    {
        $this->formulario(['valor_real' => 'abc'])->call('salvar')->assertHasErrors(['valor_real']);
        $this->formulario(['valor_moedas' => '0'])->call('salvar')->assertHasErrors(['valor_moedas']);
        $this->formulario(['descricao' => str_repeat('a', 301)])->call('salvar')->assertHasErrors(['descricao']);
        $this->formulario(['nome' => ''])->call('salvar')->assertHasErrors(['nome']);

        $this->assertSame(0, Produto::count());
    }

    public function test_produto_com_fornecedor_inativo_nao_pode_ser_criado(): void
    {
        $this->fornecedor->update(['ativo' => false]);

        $this->formulario()->call('salvar')
            ->assertSet('erro', 'Este fornecedor está inativo. Escolha um fornecedor ativo.');

        $this->assertSame(0, Produto::count());
    }

    public function test_foto_valida_e_convertida_para_jpeg_de_ate_1200px(): void
    {
        $this->formulario(['foto' => UploadedFile::fake()->image('celular.png', 3000, 2000)])->call('salvar')->assertHasNoErrors();

        $produto = Produto::sole();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{40}\.jpg$/', $produto->foto);
        $info = getimagesize($this->arquivoDaFoto($produto));
        $this->assertSame('image/jpeg', $info['mime']);
        $this->assertSame(1200, $info[0]);
        $this->assertSame(800, $info[1]);
        $this->assertLessThanOrEqual(500 * 1024, filesize($this->arquivoDaFoto($produto)));
    }

    public function test_foto_webp_tambem_e_aceita(): void
    {
        $this->formulario(['foto' => UploadedFile::fake()->image('foto.webp', 400, 300)])->call('salvar')->assertHasNoErrors();

        $this->assertSame('image/jpeg', getimagesize($this->arquivoDaFoto(Produto::sole()))['mime']);
    }

    public function test_texto_renomeado_para_jpg_e_recusado(): void
    {
        $falsa = UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo "não sou imagem";');

        $this->formulario(['foto' => $falsa])->call('salvar')
            ->assertSet('erro', 'A foto precisa ser uma imagem JPEG, PNG ou WebP.');

        $this->assertSame(0, Produto::count());
        $this->assertEmpty(Storage::disk('local')->files('produtos'));
    }

    public function test_gif_e_recusado(): void
    {
        $gif = UploadedFile::fake()->image('anim.gif', 50, 50);

        $this->formulario(['foto' => $gif])->call('salvar')
            ->assertSet('erro', 'A foto precisa ser uma imagem JPEG, PNG ou WebP.');
    }

    public function test_foto_maior_que_5_mb_e_recusada(): void
    {
        $this->formulario(['foto' => UploadedFile::fake()->create('enorme.jpg', 6000, 'image/jpeg')])->call('salvar')
            ->assertHasErrors(['foto' => 'max']);
    }

    public function test_rota_da_foto_exige_login(): void
    {
        $this->formulario(['foto' => UploadedFile::fake()->image('a.jpg', 100, 100)])->call('salvar');
        $url = Produto::sole()->url_foto;

        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // Colaborador logado também vê (a loja é dele).
        $this->entrarComo(User::factory()->create());
        $this->get($url)->assertOk();

        // Sem login: vai para a tela de entrar.
        $this->post('/sair');
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_nome_de_arquivo_inventado_na_rota_da_foto(): void
    {
        $this->get('/fotos/produtos/'.str_repeat('a', 40).'.jpg')->assertNotFound();
        $this->get('/fotos/produtos/..%2F..%2F.env')->assertNotFound();
    }

    public function test_trocar_a_foto_apaga_a_antiga(): void
    {
        $this->formulario(['foto' => UploadedFile::fake()->image('a.jpg', 100, 100)])->call('salvar');
        $produto = Produto::sole();
        $antiga = $produto->foto;

        Livewire::test(Formulario::class, ['produto' => $produto])
            ->set('foto', UploadedFile::fake()->image('b.jpg', 100, 100))
            ->call('salvar')->assertHasNoErrors();

        $this->assertNotSame($antiga, $produto->fresh()->foto);
        Storage::disk('local')->assertMissing('produtos/'.$antiga);
        Storage::disk('local')->assertExists('produtos/'.$produto->fresh()->foto);
    }

    public function test_mudanca_de_preco_fica_na_auditoria(): void
    {
        $this->formulario()->call('salvar');
        $produto = Produto::sole();

        Livewire::test(Formulario::class, ['produto' => $produto])
            ->set('valor_moedas', '350')
            ->set('valor_real', '1.300,00')
            ->call('salvar')->assertHasNoErrors();

        $registro = RegistroAuditoria::where('acao', 'produto_alterado')->sole();
        $this->assertSame(['valor_real' => '1234.56', 'valor_moedas' => 300], $registro->antes);
        $this->assertSame(['valor_real' => '1300.00', 'valor_moedas' => 350], $registro->depois);
    }

    public function test_editar_produto_de_fornecedor_que_ficou_inativo_mantendo_o_fornecedor(): void
    {
        $this->formulario()->call('salvar');
        $produto = Produto::sole();
        $this->fornecedor->update(['ativo' => false]);

        Livewire::test(Formulario::class, ['produto' => $produto])
            ->set('valor_moedas', '310')
            ->call('salvar')
            ->assertSet('erro', null);

        $this->assertSame(310, $produto->fresh()->valor_moedas);
    }

    public function test_estoque_controlado(): void
    {
        $this->formulario(['controla_estoque' => true, 'estoque' => '5'])->call('salvar')->assertHasNoErrors();
        $this->assertSame(5, Produto::sole()->estoque);

        $this->formulario(['nome' => 'Outro', 'controla_estoque' => true, 'estoque' => '-1'])->call('salvar')->assertHasErrors(['estoque']);
    }

    public function test_lista_filtra_inativa_e_exporta(): void
    {
        $outro = Fornecedor::create(['nome' => 'Outro Fornecedor']);
        $barato = Produto::create(['nome' => 'Garrafa', 'fornecedor_id' => $this->fornecedor->id, 'valor_real' => '20.00', 'valor_moedas' => 40]);
        Produto::create(['nome' => 'Fone', 'fornecedor_id' => $outro->id, 'valor_real' => '150.00', 'valor_moedas' => 400]);

        Livewire::test(Lista::class)
            ->assertSee('Garrafa')->assertSee('Fone')
            ->set('fornecedor', (string) $outro->id)->assertSee('Fone')->assertDontSee('Garrafa')
            ->set('fornecedor', '')->set('maximo', '100')->assertSee('Garrafa')->assertDontSee('Fone')
            ->set('maximo', '')
            ->call('alternarAtivo', $barato->id)
            ->set('situacao', 'inativos')->assertSee('Garrafa')->assertDontSee('Fone')
            ->call('exportar')->assertFileDownloaded();

        $this->assertFalse($barato->fresh()->ativo);
        $this->assertDatabaseHas('auditoria', ['acao' => 'exportacao', 'entidade' => 'Produtos']);
    }

    public function test_excluir_produto_apaga_a_foto(): void
    {
        $this->formulario(['foto' => UploadedFile::fake()->image('a.jpg', 100, 100)])->call('salvar');
        $produto = Produto::sole();

        Livewire::test(Lista::class)->call('excluir', $produto->id)->assertSet('erro', null);

        $this->assertModelMissing($produto);
        Storage::disk('local')->assertMissing('produtos/'.$produto->foto);
    }
}
