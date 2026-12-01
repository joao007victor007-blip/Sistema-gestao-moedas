<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocio;
use App\Jobs\ProcessarImportacao;
use App\Models\Cargo;
use App\Models\Importacao;
use App\Models\ImportacaoResultado;
use App\Models\Movimentacao;
use App\Models\Setor;
use App\Models\User;
use App\Services\Importacao\LeitorPlanilha;
use App\Services\Importacao\ValidadorLinha;
use App\Support\Cpf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Importação inicial de colaboradores (ESCOPO seção 6; S-46, S-47).
 *
 * 1. criarPrevia(): guarda o arquivo em pasta privada, lê e separa prontos e recusados.
 * 2. confirmar(): coloca na fila; o processamento cria cada colaborador em sua
 *    própria transação (uma linha com problema não derruba as outras).
 * 3. Ao concluir ou cancelar, o arquivo é apagado (e a limpeza diária apaga
 *    prévias abandonadas há mais de 24 h).
 */
class ImportacaoColaboradores
{
    public const PASTA = 'importacoes';

    public const TAMANHO_LOTE = 100;

    public function __construct(
        private readonly LeitorPlanilha $leitor,
        private readonly ValidadorLinha $validador,
        private readonly Creditos $creditos,
    ) {}

    /**
     * @param  string  $tipo  Importacao::TIPO_NOVOS ou Importacao::TIPO_MIGRACAO
     */
    public function criarPrevia(UploadedFile $arquivo, User $autor, string $tipo = Importacao::TIPO_NOVOS): Importacao
    {
        if (! in_array($tipo, [Importacao::TIPO_NOVOS, Importacao::TIPO_MIGRACAO], true)) {
            throw new RegraDeNegocio('Escolha o tipo de importação.');
        }

        $caminho = $arquivo->storeAs(self::PASTA, Str::uuid().'.xlsx', 'local');

        try {
            $linhas = $this->leitor->ler(Storage::disk('local')->path($caminho));

            // Em "Novos colaboradores" o saldo não é usado: uma coluna Saldo
            // preenchida indica que o tipo escolhido está errado.
            if ($tipo === Importacao::TIPO_NOVOS) {
                foreach ($linhas as $linha) {
                    if (($linha['saldo'] ?? null) !== null && $linha['saldo'] !== '') {
                        throw new RegraDeNegocio('A planilha tem a coluna Saldo preenchida. Para trazer os saldos de quem já tem moedas, escolha "Migração da planilha antiga".');
                    }
                }
            }
        } catch (RegraDeNegocio $e) {
            Storage::disk('local')->delete($caminho);
            throw $e;
        }

        [$prontos, $recusados] = $this->separar($linhas);

        $cargosNovos = $this->nomesNovos(Cargo::class, array_column($prontos, 'cargo'));
        $setoresNovos = $this->nomesNovos(Setor::class, array_column($prontos, 'setor'));

        $importacao = Importacao::create([
            'user_id' => $autor->getKey(),
            'tipo' => $tipo,
            'nome_original' => mb_substr($arquivo->getClientOriginalName(), 0, 255),
            'arquivo' => $caminho,
            'status' => Importacao::PREVIA,
            'total_linhas' => count($linhas),
            'prontos' => $prontos,
            'recusados' => $recusados,
            'cargos_novos' => $cargosNovos,
            'setores_novos' => $setoresNovos,
        ]);

        Auditoria::registrar('importacao_previa', $importacao, depois: [
            'arquivo' => $importacao->nome_original,
            'tipo' => $tipo,
            'linhas' => count($linhas),
            'prontos' => count($prontos),
            'recusados' => count($recusados),
        ]);

        return $importacao;
    }

    /** Confirma a prévia e coloca o processamento na fila. */
    public function confirmar(Importacao $importacao): void
    {
        DB::transaction(function () use ($importacao) {
            $importacao = Importacao::whereKey($importacao->getKey())->lockForUpdate()->firstOrFail();

            if ($importacao->status !== Importacao::PREVIA) {
                throw new RegraDeNegocio('Esta importação já foi confirmada ou cancelada.');
            }
            if ($importacao->totalProntos() === 0) {
                throw new RegraDeNegocio('Não há nenhuma linha pronta para importar.');
            }

            $importacao->update(['status' => Importacao::PROCESSANDO, 'confirmada_em' => now()]);

            Auditoria::registrar('importacao_confirmada', $importacao, depois: [
                'arquivo' => $importacao->nome_original,
                'prontos' => $importacao->totalProntos(),
            ]);
        });

        ProcessarImportacao::dispatch($importacao->getKey())->afterCommit();
    }

    public function cancelar(Importacao $importacao): void
    {
        if ($importacao->status !== Importacao::PREVIA) {
            throw new RegraDeNegocio('Só é possível cancelar uma importação que ainda está na prévia.');
        }

        $this->apagarArquivo($importacao);
        $importacao->update(['status' => Importacao::CANCELADA, 'prontos' => null]);

        Auditoria::registrar('importacao_cancelada', $importacao, depois: ['arquivo' => $importacao->nome_original]);
    }

    /**
     * Processa o próximo lote de linhas prontas. Devolve true se ainda
     * restam linhas. Pode ser chamado de novo após uma interrupção: continua
     * de onde parou.
     */
    public function processarLote(Importacao $importacao, int $tamanho = self::TAMANHO_LOTE): bool
    {
        $importacao->refresh();

        if ($importacao->status !== Importacao::PROCESSANDO) {
            return false;
        }

        $prontos = $importacao->prontos ?? [];
        $jaFeitas = $importacao->resultados()->pluck('linha')->all();
        $pendentes = array_values(array_filter($prontos, fn ($l) => ! in_array($l['linha'], $jaFeitas, true)));

        foreach (array_slice($pendentes, 0, $tamanho) as $linha) {
            $this->importarLinha($importacao, $linha);
        }

        $processadas = $importacao->resultados()->count();
        $importacao->update([
            'processadas' => $processadas,
            'criados' => $importacao->resultados()->where('resultado', 'criado')->count(),
        ]);

        if ($processadas < count($prontos)) {
            return true;
        }

        $this->concluir($importacao);

        return false;
    }

    /**
     * Linhas do relatório final: recusas da prévia e resultado de cada linha confirmada.
     *
     * @return array<int, array{0: int, 1: string, 2: string, 3: string, 4: string}>
     */
    public function linhasRelatorio(Importacao $importacao): array
    {
        $linhas = [];

        foreach ($importacao->recusados ?? [] as $r) {
            $linhas[] = [$r['linha'], $r['nome'], $r['cpf'], 'Recusado', implode('; ', $r['motivos'])];
        }

        foreach ($importacao->resultados()->get() as $r) {
            $linhas[] = [$r->linha, $r->nome, $r->cpf_mascarado, $r->resultado === 'criado' ? 'Criado' : 'Recusado', (string) $r->motivo];
        }

        usort($linhas, fn ($a, $b) => $a[0] <=> $b[0]);

        return $linhas;
    }

    /**
     * S-47: prévias abandonadas há mais de 24 h são canceladas e o arquivo apagado.
     * Também apaga arquivos de importações já encerradas que tenham sobrado.
     */
    public function limparAbandonadas(): int
    {
        $total = 0;

        Importacao::where('status', Importacao::PREVIA)
            ->where('created_at', '<', now()->subDay())
            ->each(function (Importacao $importacao) use (&$total) {
                $this->apagarArquivo($importacao);
                $importacao->update(['status' => Importacao::CANCELADA, 'prontos' => null]);
                Auditoria::registrar('importacao_expirada', $importacao, depois: ['arquivo' => $importacao->nome_original]);
                $total++;
            });

        Importacao::whereIn('status', [Importacao::CONCLUIDA, Importacao::CANCELADA])
            ->whereNotNull('arquivo')
            ->each(fn (Importacao $i) => $this->apagarArquivo($i));

        return $total;
    }

    /**
     * Separa prontos e recusados. Um CPF repetido na planilha recusa todas
     * as linhas com aquele CPF (não dá para saber qual delas está certa).
     *
     * @param  array<int, array<string, mixed>>  $linhas
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function separar(array $linhas): array
    {
        $validadas = [];
        $ocorrencias = [];

        foreach ($linhas as $numero => $bruto) {
            $resultado = $this->validador->validar($bruto);
            $validadas[$numero] = $resultado;

            $cpf = $resultado['dados']['cpf'];
            if ($cpf !== '' && Cpf::valido($cpf)) {
                $ocorrencias[$cpf][] = $numero;
            }
        }

        $cpfsValidos = array_keys($ocorrencias);
        $jaCadastrados = $cpfsValidos === []
            ? []
            : collect($cpfsValidos)->chunk(500)
                ->flatMap(fn ($lote) => User::whereIn('cpf', $lote->all())->pluck('cpf'))
                ->flip()->all();

        $prontos = [];
        $recusados = [];

        foreach ($validadas as $numero => ['dados' => $dados, 'motivos' => $motivos]) {
            $cpf = $dados['cpf'];

            if (isset($ocorrencias[$cpf]) && count($ocorrencias[$cpf]) > 1) {
                $outras = array_diff($ocorrencias[$cpf], [$numero]);
                $motivos[] = 'CPF repetido na planilha (também na linha '.implode(', ', $outras).')';
            }
            if (isset($jaCadastrados[$cpf])) {
                $motivos[] = 'CPF já cadastrado';
            }

            if ($motivos === []) {
                $prontos[] = ['linha' => $numero] + $dados;
            } else {
                $recusados[] = [
                    'linha' => $numero,
                    'nome' => $dados['nome'] !== '' ? $dados['nome'] : '(sem nome)',
                    'cpf' => $cpf !== '' ? Cpf::mascarar($cpf) : '',
                    'motivos' => $motivos,
                ];
            }
        }

        return [$prontos, $recusados];
    }

    /**
     * Nomes da planilha que ainda não existem (comparação sem diferenciar
     * maiúsculas e acentos, como o banco).
     *
     * @param  class-string<Cargo|Setor>  $classe
     * @param  array<int, string>  $nomes
     * @return array<int, string>
     */
    private function nomesNovos(string $classe, array $nomes): array
    {
        $existentes = $classe::pluck('nome')->map(fn ($n) => $this->chave($n))->flip();
        $novos = [];

        foreach ($nomes as $nome) {
            $chave = $this->chave($nome);
            if (! isset($existentes[$chave]) && ! isset($novos[$chave])) {
                $novos[$chave] = $nome;
            }
        }

        return array_values($novos);
    }

    private function chave(string $nome): string
    {
        return Str::ascii(mb_strtolower(trim($nome)));
    }

    /**
     * Cria um colaborador da planilha, com login (CPF + @CPF) e créditos de
     * entrada, numa transação só. O resultado é gravado na mesma transação.
     *
     * @param  array<string, mixed>  $linha
     */
    private function importarLinha(Importacao $importacao, array $linha): void
    {
        $autor = $importacao->autor;

        try {
            DB::transaction(function () use ($importacao, $linha, $autor) {
                if (User::where('cpf', $linha['cpf'])->exists()) {
                    ImportacaoResultado::create([
                        'importacao_id' => $importacao->getKey(),
                        'linha' => $linha['linha'],
                        'nome' => $linha['nome'],
                        'cpf_mascarado' => Cpf::mascarar($linha['cpf']),
                        'resultado' => 'recusado',
                        'motivo' => 'CPF já cadastrado',
                    ]);

                    return;
                }

                $cargo = $this->buscarOuCriar(Cargo::class, $linha['cargo'], $autor);
                $setor = $this->buscarOuCriar(Setor::class, $linha['setor'], $autor);

                $user = User::create([
                    'nome' => $linha['nome'],
                    'cpf' => $linha['cpf'],
                    'data_nascimento' => $linha['data_nascimento'],
                    'data_admissao' => $linha['data_admissao'],
                    'cargo_id' => $cargo->getKey(),
                    'setor_id' => $setor->getKey(),
                    'celular' => $linha['celular'],
                    'is_admin' => false,
                    'ativo' => true,
                    'password' => User::senhaPadraoDoCpf($linha['cpf']),
                    'senha_padrao' => true,
                ]);

                Auditoria::registrar('colaborador_importado', $user, depois: [
                    'nome' => $user->nome,
                    'cpf' => $user->cpf,
                    'importacao_id' => $importacao->getKey(),
                    'tipo' => $importacao->tipo,
                    'linha' => $linha['linha'],
                ], autor: $autor);

                if ($importacao->eMigracao()) {
                    // Quem já tinha moedas entra com o saldo da planilha antiga e
                    // NÃO recebe créditos de entrada (já estão no saldo).
                    $this->gravarSaldoInicial($user, (int) ($linha['saldo'] ?? 0), $importacao, $autor);
                } else {
                    $this->creditos->boasVindas($user);
                    $this->creditos->aniversarioNoCadastro($user, now());
                }

                ImportacaoResultado::create([
                    'importacao_id' => $importacao->getKey(),
                    'linha' => $linha['linha'],
                    'nome' => $user->nome,
                    'cpf_mascarado' => $user->cpf_mascarado,
                    'resultado' => 'criado',
                    'user_id' => $user->getKey(),
                ]);
            });
        } catch (\Throwable $e) {
            report($e);

            // A linha com problema não derruba as outras: registra a recusa e segue.
            ImportacaoResultado::firstOrCreate(
                ['importacao_id' => $importacao->getKey(), 'linha' => $linha['linha']],
                [
                    'nome' => mb_substr((string) $linha['nome'], 0, 150),
                    'cpf_mascarado' => Cpf::mascarar($linha['cpf']),
                    'resultado' => 'recusado',
                    'motivo' => 'Erro ao gravar esta linha. Tente enviar de novo.',
                ],
            );
        }
    }

    /**
     * Saldo trazido na migração: uma única linha "Saldo importado" no extrato
     * (positiva ou negativa). Saldo zero não gera linha. O índice único
     * (user_id, chave_automatica, ano_referencia) impede duas linhas.
     */
    private function gravarSaldoInicial(User $user, int $saldo, Importacao $importacao, User $autor): void
    {
        if ($saldo === 0) {
            return;
        }

        $movimentacao = Movimentacao::create([
            'user_id' => $user->getKey(),
            'valor' => $saldo,
            'origem' => Movimentacao::ORIGEM_SISTEMA,
            'descricao' => Movimentacao::DESCRICAO_SALDO_INICIAL,
            'autor_id' => $autor->getKey(),
            'chave_automatica' => Movimentacao::CHAVE_SALDO_INICIAL,
            'ano_referencia' => 0,
        ]);

        Auditoria::registrar('saldo_importado', $movimentacao, depois: [
            'colaborador_id' => $user->getKey(),
            'cpf' => $user->cpf,
            'valor' => $saldo,
            'importacao_id' => $importacao->getKey(),
        ], autor: $autor);
    }

    /**
     * @param  class-string<Cargo|Setor>  $classe
     */
    private function buscarOuCriar(string $classe, string $nome, User $autor): Cargo|Setor
    {
        $existente = $classe::where('nome', $nome)->first();
        if ($existente) {
            return $existente;
        }

        $item = $classe::create(['nome' => $nome]);
        $tipo = $classe === Cargo::class ? 'cargo' : 'setor';
        Auditoria::registrar("{$tipo}_criado", $item, depois: ['nome' => $nome, 'origem' => 'importacao'], autor: $autor);

        return $item;
    }

    private function concluir(Importacao $importacao): void
    {
        $this->apagarArquivo($importacao);
        $somaSaldos = $importacao->eMigracao()
            ? (int) Movimentacao::whereIn('user_id', $importacao->resultados()->whereNotNull('user_id')->pluck('user_id'))
                ->where('chave_automatica', Movimentacao::CHAVE_SALDO_INICIAL)->sum('valor')
            : null;

        $importacao->update([
            'status' => Importacao::CONCLUIDA,
            'concluida_em' => now(),
            // Os dados completos das linhas (com CPF) não são mais necessários.
            'prontos' => array_map(fn ($l) => ['linha' => $l['linha']], $importacao->prontos ?? []),
        ]);

        Auditoria::registrar('importacao_concluida', $importacao, depois: [
            'arquivo' => $importacao->nome_original,
            'tipo' => $importacao->tipo,
            'criados' => $importacao->criados,
            'recusados' => $importacao->totalRecusados(),
            'saldo_total_importado' => $somaSaldos,
        ], autor: $importacao->autor);
    }

    private function apagarArquivo(Importacao $importacao): void
    {
        if ($importacao->arquivo) {
            Storage::disk('local')->delete($importacao->arquivo);
            $importacao->update(['arquivo' => null]);
        }
    }
}
