<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Importacao;
use App\Models\Cargo;
use App\Models\Importacao as ModeloImportacao;
use App\Models\Movimentacao;
use App\Models\Setor;
use App\Models\User;
use App\Services\ImportacaoColaboradores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Importação da planilha (ESCOPO seção 6; S-46, S-47).
 * Usa tests/fixtures/importacao-ficticia.xlsx: 31 linhas, 20 prontas e 11 recusadas.
 */
class ImportacaoTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = __DIR__.'/../fixtures/importacao-ficticia.xlsx';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-11-27 10:00');

        $this->admin = User::factory()->admin()->create();
        $this->entrarComo($this->admin);

        // Já existem no sistema: o colaborador da linha "CPF já cadastrado",
        // o cargo Pedreiro e o setor Obras.
        Cargo::create(['nome' => 'Pedreiro']);
        Setor::create(['nome' => 'Obras']);
        User::factory()->create(['cpf' => '21994816465']);
    }

    private function arquivoFicticio(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('importacao-ficticia.xlsx', file_get_contents(self::FIXTURE));
    }

    /** Planilha montada na hora para casos específicos. */
    private function planilha(array $cabecalhos, array $linhas, string $nome = 'teste.xlsx'): UploadedFile
    {
        $planilha = new Spreadsheet;
        $planilha->getActiveSheet()->fromArray([$cabecalhos, ...$linhas], null, 'A1', true);
        $caminho = tempnam(sys_get_temp_dir(), 'imp');
        (new Xlsx($planilha))->save($caminho);

        return UploadedFile::fake()->createWithContent($nome, file_get_contents($caminho));
    }

    private function enviar(UploadedFile $arquivo)
    {
        return Livewire::test(Importacao::class)->set('tipo', 'novos')->set('arquivo', $arquivo)->call('enviar');
    }

    public function test_pagina_abre(): void
    {
        $this->get('/gestor/importacao')->assertOk()->assertSeeLivewire(Importacao::class);
    }

    public function test_previa_separa_prontos_e_recusados_sem_gravar_nada(): void
    {
        $usuariosAntes = User::count();

        $tela = $this->enviar($this->arquivoFicticio())->assertSet('erro', null);

        $importacao = ModeloImportacao::sole();
        $this->assertSame('previa', $importacao->status);
        $this->assertSame(31, $importacao->total_linhas);
        $this->assertSame(20, $importacao->totalProntos());
        $this->assertSame(11, $importacao->totalRecusadosPrevia());
        $this->assertSame($usuariosAntes, User::count(), 'A prévia não pode gravar colaboradores.');
        Storage::disk('local')->assertExists($importacao->arquivo);

        $motivos = collect($importacao->recusados)->keyBy('linha')->map(fn ($r) => implode('; ', $r['motivos']));
        $this->assertSame('CPF inválido', $motivos[22]);
        $this->assertStringStartsWith('CPF repetido na planilha (também na linha 24)', $motivos[23]);
        $this->assertStringStartsWith('CPF repetido na planilha (também na linha 23)', $motivos[24]);
        $this->assertSame('CPF já cadastrado', $motivos[25]);
        $this->assertSame('Data de nascimento inválida (use dd/mm/aaaa)', $motivos[26]);
        $this->assertSame('Data de nascimento no futuro', $motivos[27]);
        $this->assertSame('Data de admissão antes do nascimento', $motivos[28]);
        $this->assertSame('Nome completo vazio', $motivos[29]);
        $this->assertSame('Cargo vazio', $motivos[30]);
        $this->assertSame('Setor vazio', $motivos[31]);
        $this->assertSame('Celular inválido (use DDD + número)', $motivos[32]);

        // Recusados aparecem com CPF mascarado.
        $this->assertSame('***.948.164-**', collect($importacao->recusados)->firstWhere('linha', 25)['cpf']);

        $this->assertEqualsCanonicalizing(['Armador', 'Encanador', 'Carpinteiro'], $importacao->cargos_novos);
        $this->assertSame(['Manutenção'], $importacao->setores_novos);

        $tela->assertSee('20 prontas')->assertSee('11 recusadas')->assertSee('Cargo: Armador')->assertSee('Setor: Manutenção');
    }

    public function test_confirmar_cria_colaboradores_cargos_setores_e_creditos(): void
    {
        $this->enviar($this->arquivoFicticio());
        $importacao = ModeloImportacao::sole();
        $arquivo = $importacao->arquivo;

        Livewire::test(Importacao::class)->call('confirmar')->assertSet('erro', null);

        $importacao->refresh();
        $this->assertSame('concluida', $importacao->status);
        $this->assertSame(20, $importacao->criados);
        $this->assertSame(11, $importacao->totalRecusados());
        $this->assertNull($importacao->arquivo);
        Storage::disk('local')->assertMissing($arquivo); // S-47

        $importados = User::whereIn('id', $importacao->resultados()->whereNotNull('user_id')->pluck('user_id'))->get();
        $this->assertCount(20, $importados);
        $this->assertTrue($importados->every(fn (User $u) => $u->senha_padrao && ! $u->is_admin && $u->ativo));
        $this->assertSame(20, Movimentacao::where('chave_automatica', 'boas_vindas')->whereIn('user_id', $importados->pluck('id'))->count());

        // Aniversário: pago a quem já fez aniversário em 2026 até 27/11.
        $esperados = $importados->filter(fn (User $u) => $u->data_nascimento->copy()->year(2026)->lte('2026-11-27'))->count();
        $this->assertSame($esperados, Movimentacao::where('chave_automatica', 'aniversario')->count());

        $this->assertTrue(Cargo::where('nome', 'Armador')->exists());
        $this->assertTrue(Setor::where('nome', 'Manutenção')->exists());
        $this->assertSame(1, Setor::where('nome', 'Obras')->count(), 'Setor existente não pode ser duplicado.');

        $this->assertDatabaseHas('auditoria', ['acao' => 'importacao_concluida', 'entidade_id' => $importacao->id]);
        $this->assertSame(20, \App\Models\RegistroAuditoria::where('acao', 'colaborador_importado')->where('user_id', $this->admin->id)->count());
    }

    public function test_formatos_cpf_numerico_sem_zero_e_datas_em_texto_e_numero_do_excel(): void
    {
        $this->enviar($this->arquivoFicticio());
        Livewire::test(Importacao::class)->call('confirmar');

        $zelia = User::where('cpf', '01234567890')->sole();
        $this->assertSame('Zélia Zero Fictícia', $zelia->nome);
        $this->assertSame('1993-06-05', $zelia->data_nascimento->toDateString());
        $this->assertSame('2021-02-10', $zelia->data_admissao->toDateString());

        // Linha 2: admissão em texto e nascimento como número do Excel.
        $linha2 = User::where('cpf', '39564740665')->sole();
        $this->assertSame('2003-10-22', $linha2->data_nascimento->toDateString());
        $this->assertSame('11981771101', $linha2->celular);

        // A senha é @CPF.
        $this->post('/sair');
        $this->post('/entrar', ['cpf' => '012.345.678-90', 'senha' => '@01234567890'])->assertRedirect(route('inicio'));
    }

    public function test_reenviar_a_mesma_planilha_nao_duplica(): void
    {
        $this->enviar($this->arquivoFicticio());
        Livewire::test(Importacao::class)->call('confirmar');
        $total = User::count();

        Livewire::test(Importacao::class)->call('novaImportacao')->set('tipo', 'novos')->set('arquivo', $this->arquivoFicticio())->call('enviar');

        $segunda = ModeloImportacao::latest('id')->first();
        $this->assertSame(0, $segunda->totalProntos());
        $this->assertSame(31, $segunda->totalRecusadosPrevia());
        // As 20 linhas importadas + a linha 25 (que já existia antes) agora são "CPF já cadastrado".
        $jaCadastrados = collect($segunda->recusados)->filter(fn ($r) => in_array('CPF já cadastrado', $r['motivos'], true));
        $this->assertCount(21, $jaCadastrados);

        Livewire::test(Importacao::class)->call('confirmar')->assertSet('erro', 'Não há nenhuma linha pronta para importar.');
        $this->assertSame($total, User::count());
    }

    public function test_cpf_cadastrado_entre_a_previa_e_a_confirmacao_e_recusado_sem_duplicar(): void
    {
        $this->enviar($this->arquivoFicticio());
        User::factory()->create(['cpf' => '39564740665']); // linha 2 da planilha

        Livewire::test(Importacao::class)->call('confirmar');

        $importacao = ModeloImportacao::sole();
        $this->assertSame(19, $importacao->criados);
        $this->assertDatabaseHas('importacao_resultados', ['linha' => 2, 'resultado' => 'recusado', 'motivo' => 'CPF já cadastrado']);
        $this->assertSame(1, User::where('cpf', '39564740665')->count());
    }

    public function test_cancelar_apaga_o_arquivo_e_nao_grava_nada(): void
    {
        $this->enviar($this->arquivoFicticio());
        $importacao = ModeloImportacao::sole();
        $arquivo = $importacao->arquivo;
        $usuarios = User::count();

        Livewire::test(Importacao::class)->call('cancelar')->assertSet('importacaoId', null);

        $this->assertSame('cancelada', $importacao->fresh()->status);
        Storage::disk('local')->assertMissing($arquivo);
        $this->assertSame($usuarios, User::count());
    }

    public function test_relatorio_final_pode_ser_baixado_e_fica_na_auditoria(): void
    {
        $this->enviar($this->arquivoFicticio());
        Livewire::test(Importacao::class)->call('confirmar');
        $importacao = ModeloImportacao::sole();

        Livewire::test(Importacao::class)->call('baixarRelatorio', $importacao->id)
            ->assertFileDownloaded('relatorio-importacao-'.$importacao->id.'.xlsx');

        $linhas = app(ImportacaoColaboradores::class)->linhasRelatorio($importacao);
        $this->assertCount(31, $linhas);
        $this->assertSame(20, collect($linhas)->where(3, 'Criado')->count());
        $this->assertStringNotContainsString('39564740665', json_encode($linhas), 'Relatório só com CPF mascarado.');
        $this->assertDatabaseHas('auditoria', ['acao' => 'exportacao']);
    }

    public function test_csv_e_pdf_sao_recusados(): void
    {
        $this->enviar(UploadedFile::fake()->createWithContent('lista.csv', "nome;cpf\nA;1"))->assertHasErrors(['arquivo']);
        $this->enviar(UploadedFile::fake()->create('lista.pdf', 10, 'application/pdf'))->assertHasErrors(['arquivo']);

        $this->assertSame(0, ModeloImportacao::count());
    }

    public function test_texto_renomeado_para_xlsx_e_recusado(): void
    {
        // Nos testes o arquivo falso informa o tipo pela extensão; quem barra é a
        // conferência do conteúdo pelo leitor Xlsx (num envio real, a regra de
        // tipo já recusa, porque o tipo vem do conteúdo).
        $this->enviar(UploadedFile::fake()->createWithContent('falso.xlsx', 'isto não é uma planilha'))
            ->assertSet('erro', 'O arquivo não é uma planilha .xlsx válida.');

        $this->assertSame(0, ModeloImportacao::count());
        $this->assertEmpty(Storage::disk('local')->files('importacoes'));
    }

    public function test_zip_qualquer_renomeado_para_xlsx_e_recusado_pelo_conteudo(): void
    {
        $zip = tempnam(sys_get_temp_dir(), 'zip');
        $arquivo = new \ZipArchive;
        $arquivo->open($zip, \ZipArchive::OVERWRITE);
        $arquivo->addFromString('leia-me.txt', 'não é planilha');
        $arquivo->close();

        $this->enviar(UploadedFile::fake()->createWithContent('falso.xlsx', file_get_contents($zip)))
            ->assertSet('erro', 'O arquivo não é uma planilha .xlsx válida.');

        $this->assertSame(0, ModeloImportacao::count());
        $this->assertEmpty(Storage::disk('local')->files('importacoes'));
    }

    public function test_arquivo_maior_que_5_mb_e_recusado(): void
    {
        $this->enviar(UploadedFile::fake()->create('grande.xlsx', 6000))->assertHasErrors(['arquivo' => 'max']);
    }

    public function test_coluna_obrigatoria_faltando(): void
    {
        $this->enviar($this->planilha(['Nome completo', 'Data de nascimento', 'Data de admissão', 'Cargo', 'Setor'], [
            ['Fulano', '01/01/1990', '01/01/2020', 'Pedreiro', 'Obras'],
        ]))->assertSet('erro', 'A planilha não tem a(s) coluna(s): CPF. Confira a primeira linha (cabeçalhos).');

        $this->assertSame(0, ModeloImportacao::count());
        $this->assertEmpty(Storage::disk('local')->files('importacoes'));
    }

    public function test_mais_de_2000_linhas_e_recusado(): void
    {
        $linhas = array_fill(0, 2001, ['Fulano', '529.982.247-25', '01/01/1990', '01/01/2020', 'Pedreiro', 'Obras']);

        $this->enviar($this->planilha(['Nome completo', 'CPF', 'Data de nascimento', 'Data de admissão', 'Cargo', 'Setor'], $linhas))
            ->assertSet('erro', 'A planilha tem mais de 2.000 linhas. Divida em arquivos menores.');
    }

    public function test_celula_com_formula_nao_e_calculada(): void
    {
        $this->enviar($this->planilha(['Nome completo', 'CPF', 'Data de nascimento', 'Data de admissão', 'Cargo', 'Setor'], [
            ['Fulano Fórmula', '529.982.247-25', '=DATE(1990,1,1)', '01/01/2020', 'Pedreiro', 'Obras'],
        ]));

        $recusa = ModeloImportacao::sole()->recusados[0];
        $this->assertContains('Data de nascimento inválida (use dd/mm/aaaa)', $recusa['motivos']);
    }

    public function test_previa_abandonada_ha_mais_de_24_horas_e_limpa(): void
    {
        $this->enviar($this->arquivoFicticio());
        $importacao = ModeloImportacao::sole();
        $arquivo = $importacao->arquivo;

        $this->travel(25)->hours();
        $this->artisan('moedas:limpar-importacoes')->assertSuccessful();

        $this->assertSame('cancelada', $importacao->fresh()->status);
        Storage::disk('local')->assertMissing($arquivo);
    }

    public function test_colaborador_nao_usa_a_importacao(): void
    {
        $this->entrarComo(User::factory()->create());

        Livewire::test(Importacao::class)->assertForbidden();
    }
}
