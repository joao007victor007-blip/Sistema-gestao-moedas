<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Colaboradores\Lista;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\ExportacaoXlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Exportações .xlsx: escape de fórmula (S-48), CPF mascarado (S-54) e auditoria.
 */
class ExportacaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_textos_perigosos_sao_escapados(): void
    {
        foreach (['=SOMA(A1)', '+1', '-2+3', '@cmd', "\t=1"] as $perigoso) {
            $this->assertSame("'".$perigoso, ExportacaoXlsx::escapar($perigoso));
        }
        $this->assertSame('Texto normal', ExportacaoXlsx::escapar('Texto normal'));
        $this->assertSame(42, ExportacaoXlsx::escapar(42));
    }

    public function test_planilha_grava_formula_como_texto(): void
    {
        $planilha = app(ExportacaoXlsx::class)->montar('Teste', ['Nome'], [['=HYPERLINK("http://x")']]);
        $celula = $planilha->getActiveSheet()->getCell('A2');

        $this->assertSame('s', $celula->getDataType());
        $this->assertSame('\'=HYPERLINK("http://x")', $celula->getValue());
    }

    public function test_exportar_colaboradores_mascara_cpf_escapa_nome_e_registra_auditoria(): void
    {
        $admin = User::factory()->admin()->create(['nome' => 'Admin Exportador']);
        $user = User::factory()->create(['nome' => '=CMD|calc']);
        $this->entrarComo($admin);

        $resposta = Livewire::test(Lista::class)->call('exportar');
        $resposta->assertFileDownloaded();

        // Lê o arquivo gerado de novo para conferir o conteúdo.
        $conteudo = base64_decode($resposta->effects['download']['content']);
        $arquivo = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($arquivo, $conteudo);
        $linhas = IOFactory::load($arquivo)->getActiveSheet()->toArray();
        unlink($arquivo);

        $todas = json_encode($linhas);
        $this->assertSame(['Nome', 'CPF', 'Cargo', 'Setor', 'Admissão', 'Situação', 'Perfil'], $linhas[0]);
        $this->assertStringContainsString("'=CMD|calc", $todas);
        $this->assertStringContainsString($user->cpf_mascarado, $todas);
        $this->assertStringNotContainsString($user->cpf, $todas);

        $registro = RegistroAuditoria::where('acao', 'exportacao')->sole();
        $this->assertSame(2, $registro->depois['linhas']);
        $this->assertSame('ativos', $registro->depois['filtros']['situacao']);
    }
}
