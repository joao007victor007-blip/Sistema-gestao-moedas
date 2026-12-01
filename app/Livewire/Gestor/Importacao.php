<?php

namespace App\Livewire\Gestor;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Importacao as ModeloImportacao;
use App\Services\ExportacaoXlsx;
use App\Services\ImportacaoColaboradores;
use App\Services\Importacao\LeitorPlanilha;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tela "Importação": envio da planilha → prévia → confirmação → relatório.
 */
class Importacao extends Component
{
    use ExigeAdmin, WithFileUploads;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $arquivo = null;

    /** novos | migracao (escolha obrigatória antes do envio) */
    public string $tipo = '';

    #[Locked]
    public ?int $importacaoId = null;

    public function mount(): void
    {
        // Retoma a importação em andamento (prévia ou processando) de quem abriu a tela.
        $this->importacaoId = ModeloImportacao::where('user_id', Auth::id())
            ->whereIn('status', [ModeloImportacao::PREVIA, ModeloImportacao::PROCESSANDO])
            ->latest('id')
            ->value('id');
    }

    public function enviar(ImportacaoColaboradores $servico): void
    {
        // S-46: só .xlsx, até 5 MB. O conteúdo é conferido de novo pelo leitor Xlsx.
        $this->validate([
            'tipo' => ['required', 'in:novos,migracao'],
            'arquivo' => ['required', 'file', 'max:5120', 'extensions:xlsx',
                'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream'],
        ], [
            'tipo.required' => 'Escolha o tipo de importação.',
            'tipo.in' => 'Escolha o tipo de importação.',
            'arquivo.required' => 'Escolha a planilha.',
            'arquivo.max' => 'O arquivo pode ter no máximo 5 MB.',
            'arquivo.extensions' => 'Envie uma planilha .xlsx.',
            'arquivo.mimetypes' => 'Envie uma planilha .xlsx.',
        ]);

        $this->executar(function () use ($servico) {
            $importacao = $servico->criarPrevia($this->arquivo, Auth::user(), $this->tipo);
            $this->importacaoId = $importacao->id;
        }, 'Planilha lida. Confira a prévia antes de confirmar.');

        $this->arquivo?->delete();
        $this->arquivo = null;
    }

    public function confirmar(ImportacaoColaboradores $servico): void
    {
        $importacao = $this->importacao();
        $this->executar(fn () => $servico->confirmar($importacao), 'Importação confirmada. Os colaboradores estão sendo criados.');
    }

    public function cancelar(ImportacaoColaboradores $servico): void
    {
        $importacao = $this->importacao();

        if ($this->executar(fn () => $servico->cancelar($importacao), 'Importação cancelada. Nada foi gravado.')) {
            $this->importacaoId = null;
        }
    }

    public function novaImportacao(): void
    {
        $this->reset('importacaoId', 'arquivo', 'tipo', 'aviso', 'erro');
    }

    public function abrir(int $id): void
    {
        $this->importacaoId = ModeloImportacao::findOrFail($id)->id;
        $this->aviso = null;
        $this->erro = null;
    }

    public function baixarRelatorio(int $id, ImportacaoColaboradores $servico, ExportacaoXlsx $exportacao): StreamedResponse
    {
        $importacao = ModeloImportacao::findOrFail($id);

        return $exportacao->baixar(
            'relatorio-importacao-'.$importacao->id.'.xlsx',
            'Relatório da importação',
            ['Linha', 'Nome', 'CPF', 'Resultado', 'Motivo'],
            $servico->linhasRelatorio($importacao),
            ['importacao_id' => $importacao->id],
        );
    }

    /** Planilha modelo, só com os cabeçalhos (não contém dados). */
    public function baixarModelo(ExportacaoXlsx $exportacao): StreamedResponse
    {
        // O modelo traz a coluna Saldo, usada só na migração da planilha antiga.
        $planilha = $exportacao->montar('Colaboradores', [
            'Nome completo', 'Data de nascimento', 'Data de admissão', 'Cargo', 'Celular', 'CPF', 'Setor', 'Saldo',
        ], []);

        return response()->streamDownload(function () use ($planilha) {
            (new Xlsx($planilha))->save('php://output');
        }, 'modelo-importacao-colaboradores.xlsx');
    }

    public function render(): View
    {
        $importacao = $this->importacaoId ? ModeloImportacao::find($this->importacaoId) : null;

        return view('livewire.gestor.importacao', [
            'importacao' => $importacao,
            'resultadosRecusados' => $importacao?->status === ModeloImportacao::CONCLUIDA
                ? $importacao->resultados()->where('resultado', 'recusado')->orderBy('linha')->get()
                : collect(),
            'historico' => ModeloImportacao::with('autor')
                ->whereIn('status', [ModeloImportacao::CONCLUIDA, ModeloImportacao::PROCESSANDO])
                ->latest('id')->limit(10)->get(),
            'maxLinhas' => LeitorPlanilha::MAX_LINHAS,
        ]);
    }

    private function importacao(): ModeloImportacao
    {
        abort_if($this->importacaoId === null, 404);

        return ModeloImportacao::findOrFail($this->importacaoId);
    }
}
