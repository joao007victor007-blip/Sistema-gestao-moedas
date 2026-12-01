<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocio;
use App\Models\Acao;
use App\Models\Movimentacao;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Movimentações manuais e estornos (ESCOPO 2.5; S-31, S-38, S-44, S-53).
 *
 * Os dados de um lançamento são:
 *   ['acao_id' => int]  — uma ação ativa da tabela de valores; ou
 *   ['tipo' => 'credito'|'debito', 'valor' => int, 'motivo' => string] — "Outro motivo";
 *   e, em qualquer caso, 'observacao' (opcional).
 */
class Movimentacoes
{
    public const VALOR_MAXIMO = 100000;

    public const TAMANHO_TEXTO = 500;

    public function __construct(private readonly Avisos $avisos) {}

    /**
     * Valida e monta o lançamento (valor com sinal, origem, descrição).
     *
     * @param  array<string, mixed>  $dados
     * @return array{valor: int, origem: string, acao_id: ?int, descricao: string, observacao: ?string}
     */
    public function preparar(array $dados): array
    {
        $observacao = $this->texto($dados['observacao'] ?? null, 'A observação');

        if (! empty($dados['acao_id'])) {
            $acao = Acao::find((int) $dados['acao_id']);

            if ($acao === null || ! $acao->ativa) {
                throw new RegraDeNegocio('Escolha uma ação ativa da tabela de valores.');
            }
            if ($acao->chave_sistema === Acao::TEMPO_EMPRESA) {
                throw new RegraDeNegocio('Tempo de empresa é pago só pelo crédito automático.');
            }
            if ($acao->valor < 1) {
                throw new RegraDeNegocio('Esta ação está sem valor. Ajuste na tela Valores.');
            }

            return [
                'valor' => $acao->valorComSinal(),
                'origem' => Movimentacao::ORIGEM_ACAO,
                'acao_id' => $acao->id,
                'descricao' => $acao->nome,
                'observacao' => $observacao,
            ];
        }

        // "Outro motivo": tipo, valor e motivo obrigatórios.
        $tipo = $dados['tipo'] ?? null;
        if (! in_array($tipo, [Acao::CREDITO, Acao::DEBITO], true)) {
            throw new RegraDeNegocio('Escolha uma ação ou, em "Outro motivo", informe se é crédito ou débito.');
        }

        $valor = $this->valor($dados['valor'] ?? null);
        $motivo = $this->texto($dados['motivo'] ?? null, 'O motivo');
        if ($motivo === null) {
            throw new RegraDeNegocio('Em "Outro motivo", o motivo é obrigatório.');
        }

        return [
            'valor' => $tipo === Acao::CREDITO ? $valor : -$valor,
            'origem' => Movimentacao::ORIGEM_OUTRO_MOTIVO,
            'acao_id' => null,
            'descricao' => mb_substr($motivo, 0, 255),
            'observacao' => $observacao,
        ];
    }

    /**
     * Lança para um colaborador. O saldo pode ficar negativo.
     *
     * @param  array<string, mixed>  $dados
     */
    public function lancar(User $colaborador, array $dados, User $autor): Movimentacao
    {
        $lancamento = $this->preparar($dados);

        return DB::transaction(function () use ($colaborador, $lancamento, $autor) {
            $colaborador = User::whereKey($colaborador->getKey())->lockForUpdate()->firstOrFail();
            $this->conferirDestinatario($colaborador, $autor);

            return $this->gravar($colaborador, $lancamento, $autor);
        });
    }

    /**
     * Quem recebe um lote: só ativos e nunca o próprio autor.
     *
     * @param  'selecionados'|'setor'|'todos'  $criterio
     * @param  array<int, int>  $ids  para "selecionados"
     * @return array{destinatarios: Collection<int, User>, autor_retirado: bool, inativos_ignorados: int}
     */
    public function destinatariosLote(string $criterio, array $ids, ?int $setorId, User $autor): array
    {
        $base = match ($criterio) {
            'selecionados' => User::whereIn('id', array_map('intval', $ids)),
            'setor' => User::where('setor_id', (int) $setorId),
            'todos' => User::query(),
            default => throw new RegraDeNegocio('Escolha quem recebe o lote.'),
        };

        if ($criterio === 'setor' && ! $setorId) {
            throw new RegraDeNegocio('Escolha o setor.');
        }

        $todos = (clone $base)->with('cargo', 'setor')->orderBy('nome')->get();
        $ativos = $todos->where('ativo', true);

        return [
            'destinatarios' => $ativos->reject(fn (User $u) => $u->is($autor))->values(),
            'autor_retirado' => $ativos->contains(fn (User $u) => $u->is($autor)),
            'inativos_ignorados' => $criterio === 'todos' ? 0 : $todos->where('ativo', false)->count(),
        ];
    }

    /**
     * Lança o mesmo valor para vários colaboradores, todos com o mesmo lote_id.
     *
     * @param  array<string, mixed>  $dados
     * @return array{lote_id: string, quantidade: int}
     */
    public function lancarLote(string $criterio, array $ids, ?int $setorId, array $dados, User $autor): array
    {
        $lancamento = $this->preparar($dados);

        return DB::transaction(function () use ($criterio, $ids, $setorId, $lancamento, $autor) {
            $destinatarios = $this->destinatariosLote($criterio, $ids, $setorId, $autor)['destinatarios'];

            if ($destinatarios->isEmpty()) {
                throw new RegraDeNegocio('Nenhum colaborador ativo para receber este lote.');
            }

            $loteId = (string) Str::uuid();
            $bloqueados = User::whereIn('id', $destinatarios->modelKeys())->lockForUpdate()->get();

            foreach ($bloqueados as $colaborador) {
                $this->conferirDestinatario($colaborador, $autor);
                $this->gravar($colaborador, $lancamento + ['lote_id' => $loteId], $autor);
            }

            Auditoria::registrar('lote_lancado', 'movimentacoes', depois: [
                'lote_id' => $loteId,
                'quantidade' => $bloqueados->count(),
                'valor' => $lancamento['valor'],
                'descricao' => $lancamento['descricao'],
                'criterio' => $criterio,
            ]);

            return ['lote_id' => $loteId, 'quantidade' => $bloqueados->count()];
        });
    }

    /**
     * Estorno: movimentação de valor oposto, ligada à original (estorno_de_id).
     * Uma movimentação só pode ser estornada uma vez (índice único, S-38).
     */
    public function estornar(Movimentacao $original, string $motivo, User $autor): Movimentacao
    {
        $motivo = $this->texto($motivo, 'O motivo');
        if ($motivo === null) {
            throw new RegraDeNegocio('Informe o motivo do estorno.');
        }

        return DB::transaction(function () use ($original, $motivo, $autor) {
            $original = Movimentacao::whereKey($original->getKey())->lockForUpdate()->firstOrFail();
            $colaborador = User::whereKey($original->user_id)->lockForUpdate()->firstOrFail();

            if ($original->origem === Movimentacao::ORIGEM_ESTORNO) {
                throw new RegraDeNegocio('Um estorno não pode ser estornado.');
            }
            if ($original->origem === Movimentacao::ORIGEM_RESGATE) {
                throw new RegraDeNegocio('O débito de um pedido se corrige pelo próprio pedido, na tela Resgates.');
            }
            if (Movimentacao::where('estorno_de_id', $original->id)->exists()) {
                throw new RegraDeNegocio('Esta movimentação já foi estornada.');
            }
            $this->conferirDestinatario($colaborador, $autor, 'estornar');

            $estorno = Movimentacao::create([
                'user_id' => $colaborador->id,
                'valor' => -$original->valor,
                'origem' => Movimentacao::ORIGEM_ESTORNO,
                'acao_id' => $original->acao_id,
                'descricao' => mb_substr('Estorno: '.$original->descricao, 0, 255),
                'observacao' => $motivo,
                'autor_id' => $autor->id,
                'estorno_de_id' => $original->id,
            ]);

            Auditoria::registrar('movimentacao_estornada', $estorno, ['movimentacao_id' => $original->id, 'valor' => $original->valor], [
                'colaborador_id' => $colaborador->id,
                'cpf' => $colaborador->cpf,
                'valor' => $estorno->valor,
                'motivo' => $motivo,
            ]);

            // O colaborador lê "Correção: ..." (nunca "estorno").
            $this->avisos->deMovimentacao($colaborador->id, $estorno->valor, \App\Support\TextoColaborador::descricao($estorno));

            return $estorno;
        });
    }

    /**
     * @param  array<string, mixed>  $lancamento
     */
    private function gravar(User $colaborador, array $lancamento, User $autor): Movimentacao
    {
        $movimentacao = Movimentacao::create([
            'user_id' => $colaborador->id,
            'valor' => $lancamento['valor'],
            'origem' => $lancamento['origem'],
            'acao_id' => $lancamento['acao_id'],
            'descricao' => $lancamento['descricao'],
            'observacao' => $lancamento['observacao'],
            'autor_id' => $autor->id,
            'lote_id' => $lancamento['lote_id'] ?? null,
        ]);

        Auditoria::registrar('movimentacao_lancada', $movimentacao, depois: [
            'colaborador_id' => $colaborador->id,
            'cpf' => $colaborador->cpf,
            'valor' => $movimentacao->valor,
            'descricao' => $movimentacao->descricao,
            'observacao' => $movimentacao->observacao,
            'lote_id' => $movimentacao->lote_id,
        ]);

        $this->avisos->deMovimentacao($colaborador->id, $movimentacao->valor, $movimentacao->descricao);

        return $movimentacao;
    }

    /** S-31 e ESCOPO 2.5: só para ativos e nunca para o próprio saldo. */
    private function conferirDestinatario(User $colaborador, User $autor, string $verbo = 'lançar moedas'): void
    {
        if ($colaborador->is($autor)) {
            throw new RegraDeNegocio("Você não pode {$verbo} para o seu próprio saldo.");
        }
        if (! $colaborador->estaAtivo()) {
            throw new RegraDeNegocio('Este colaborador está inativo: não é possível movimentar o saldo.');
        }
    }

    private function valor(mixed $valor): int
    {
        $texto = trim((string) $valor);

        if (! preg_match('/^\d{1,6}$/', $texto) || (int) $texto < 1 || (int) $texto > self::VALOR_MAXIMO) {
            throw new RegraDeNegocio('O valor precisa ser um número inteiro entre 1 e '.number_format(self::VALOR_MAXIMO, 0, ',', '.').'.');
        }

        return (int) $texto;
    }

    /** S-53: texto livre sem HTML, até 500 caracteres. Vazio vira null. */
    private function texto(mixed $valor, string $rotulo): ?string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $valor)));

        if ($texto === '') {
            return null;
        }
        if (mb_strlen($texto) > self::TAMANHO_TEXTO) {
            throw new RegraDeNegocio("{$rotulo} pode ter no máximo ".self::TAMANHO_TEXTO.' caracteres.');
        }

        return $texto;
    }
}
