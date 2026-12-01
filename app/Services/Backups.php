<?php

namespace App\Services;

use App\Models\Configuracao;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Backup diário (S-63): o banco é exportado
 * em PHP puro (a hospedagem não tem SSH nem mysqldump) e vai num .zip junto
 * com as fotos dos produtos. Fica em storage/app/private/backups (fora da
 * web), com retenção de 30 dias. Download só por admin.
 */
class Backups
{
    public const PASTA = 'backups';

    public const DIAS_RETENCAO = 30;

    public const PADRAO_NOME = '/^moedas-\d{4}-\d{2}-\d{2}-\d{4}\.zip$/';

    public const CHAVE_ULTIMA_EXECUCAO = 'ultima_execucao_backup';

    /** Tabelas temporárias: só a estrutura, sem o conteúdo. */
    private const SEM_DADOS = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

    private const LINHAS_POR_INSERT = 200;

    /** Gera o backup e devolve o nome do arquivo. */
    public function gerar(): string
    {
        $disco = Storage::disk('local');
        $disco->makeDirectory(self::PASTA);

        $nome = 'moedas-'.now()->format('Y-m-d-Hi').'.zip';
        $caminhoZip = $disco->path(self::PASTA.'/'.$nome);
        $caminhoSql = $disco->path(self::PASTA.'/.banco-'.uniqid().'.sql');

        try {
            $arquivo = fopen($caminhoSql, 'wb');
            $this->exportarBanco(fn (string $texto) => fwrite($arquivo, $texto));
            fclose($arquivo);

            $zip = new ZipArchive;
            if ($zip->open($caminhoZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Não foi possível criar o arquivo do backup.');
            }
            $zip->addFile($caminhoSql, 'banco.sql');
            foreach ($disco->files(Fotos::PASTA) as $foto) {
                $zip->addFile($disco->path($foto), 'fotos/'.basename($foto));
            }
            $zip->close();
        } catch (Throwable $e) {
            @unlink($caminhoZip);
            throw $e;
        } finally {
            @unlink($caminhoSql);
        }

        Configuracao::updateOrCreate(['chave' => self::CHAVE_ULTIMA_EXECUCAO], ['valor' => now()->toIso8601String()]);

        return $nome;
    }

    /** Apaga os backups com mais de 30 dias; devolve quantos apagou. */
    public function limpar(): int
    {
        $limite = now()->subDays(self::DIAS_RETENCAO);
        $antigos = $this->listar()->filter(fn (array $b) => $b['criado_em']->lt($limite));

        foreach ($antigos as $backup) {
            Storage::disk('local')->delete(self::PASTA.'/'.$backup['nome']);
        }

        return $antigos->count();
    }

    /**
     * Backups existentes, do mais recente ao mais antigo (a data vem do nome).
     *
     * @return Collection<int, array{nome: string, tamanho: int, criado_em: Carbon}>
     */
    public function listar(): Collection
    {
        $disco = Storage::disk('local');

        return collect($disco->files(self::PASTA))
            ->map(fn (string $arquivo) => basename($arquivo))
            ->filter(fn (string $nome) => preg_match(self::PADRAO_NOME, $nome) === 1)
            ->sortDesc()
            ->values()
            ->map(fn (string $nome) => [
                'nome' => $nome,
                'tamanho' => $disco->size(self::PASTA.'/'.$nome),
                'criado_em' => Carbon::createFromFormat('Y-m-d-Hi', substr($nome, 7, 15)),
            ]);
    }

    /** Caminho completo de um backup, ou null se o nome for inválido ou não existir (evita path traversal). */
    public function caminho(string $nome): ?string
    {
        if (preg_match(self::PADRAO_NOME, $nome) !== 1 || ! Storage::disk('local')->exists(self::PASTA.'/'.$nome)) {
            return null;
        }

        return Storage::disk('local')->path(self::PASTA.'/'.$nome);
    }

    private function exportarBanco(callable $escrever): void
    {
        $escrever("-- Backup do Moedas Horizonte / Gestor Moedas\n");
        $escrever('-- Gerado em: '.now()->format('d/m/Y H:i:s')."\n\n");
        $escrever("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

        // Nomes de tabela vêm do próprio banco (SHOW TABLES), nunca do usuário.
        $tabelas = collect(DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))
            ->map(fn ($linha) => array_values((array) $linha)[0]);

        foreach ($tabelas as $tabela) {
            $criacao = (array) DB::selectOne("SHOW CREATE TABLE `{$tabela}`");

            $escrever("DROP TABLE IF EXISTS `{$tabela}`;\n");
            $escrever($criacao['Create Table'].";\n\n");

            if (! in_array($tabela, self::SEM_DADOS, true)) {
                $this->exportarDados($tabela, $escrever);
            }
        }

        $escrever("SET FOREIGN_KEY_CHECKS=1;\n");
    }

    private function exportarDados(string $tabela, callable $escrever): void
    {
        $pdo = DB::connection()->getPdo();
        $colunas = null;
        $lote = [];

        $gravarLote = function () use (&$lote, &$colunas, $tabela, $escrever) {
            if ($lote === []) {
                return;
            }
            $escrever("INSERT INTO `{$tabela}` ({$colunas}) VALUES\n".implode(",\n", $lote).";\n");
            $lote = [];
        };

        foreach (DB::table($tabela)->orderByRaw('1')->cursor() as $linha) {
            $linha = (array) $linha;
            $colunas ??= implode(', ', array_map(fn ($c) => "`{$c}`", array_keys($linha)));

            $valores = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($linha));
            $lote[] = '('.implode(', ', $valores).')';

            if (count($lote) >= self::LINHAS_POR_INSERT) {
                $gravarLote();
            }
        }

        $gravarLote();
        $escrever("\n");
    }
}
