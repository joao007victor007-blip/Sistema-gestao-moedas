<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocio;
use App\Models\Aviso;
use App\Models\Fornecedor;
use App\Models\Movimentacao;
use App\Models\Orcamento as ModeloOrcamento;
use App\Models\Produto;
use App\Models\Resgate;
use App\Models\ResgateComentario;
use App\Models\ResgateEtapa;
use App\Models\User;
use App\Notifications\NovoPedido;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use LogicException;

/**
 * Ciclo completo do resgate (ESCOPO 2.6 e 2.7; S-32, S-39 a S-43).
 * Todas as operações em transação, com bloqueio de linha onde há disputa.
 * Mensagens para o colaborador em linguagem simples (glossário do ESCOPO).
 */
class Resgates
{
    public const MESES_ENTRE_RESGATES = 3;

    public const TAMANHO_TEXTO = 500;

    public function __construct(
        private readonly Saldo $saldo,
        private readonly Orcamento $orcamento,
        private readonly Avisos $avisos,
    ) {}

    // ---------------------------------------------------------------- pedido

    /**
     * Pode pedir este produto? null = pode; senão, o motivo em linguagem simples.
     */
    public function podePedir(User $user, Produto $produto): ?string
    {
        return $this->motivo($user, $produto, $this->situacaoDoColaborador($user));
    }

    /**
     * O motivo de cada produto da loja de uma vez (mesma regra de podePedir),
     * consultando a situação do colaborador uma única vez.
     *
     * @param  iterable<Produto>  $produtos
     * @return array<int, ?string> id do produto → motivo (null = pode pedir)
     */
    public function motivosDaLoja(User $user, iterable $produtos): array
    {
        $situacao = $this->situacaoDoColaborador($user);
        $motivos = [];

        foreach ($produtos as $produto) {
            $motivos[$produto->id] = $this->motivo($user, $produto, $situacao);
        }

        return $motivos;
    }

    /** @return array{pendente: bool, liberacao: ?CarbonImmutable, disponivel: int} */
    private function situacaoDoColaborador(User $user): array
    {
        return [
            'pendente' => Resgate::where('user_id', $user->id)->where('status', Resgate::PENDENTE)->exists(),
            'liberacao' => $this->liberacao($user),
            'disponivel' => $this->saldo->de($user)->disponivel(),
        ];
    }

    /** @param array{pendente: bool, liberacao: ?CarbonImmutable, disponivel: int} $situacao */
    private function motivo(User $user, Produto $produto, array $situacao): ?string
    {
        if (! $user->estaAtivo()) {
            return 'Sua conta está inativa.';
        }
        if (! $produto->ativo) {
            return 'Este produto não está mais disponível.';
        }
        if ($situacao['pendente']) {
            return 'Você já tem um pedido esperando o RH';
        }
        if ($situacao['liberacao'] !== null && CarbonImmutable::today()->lt($situacao['liberacao'])) {
            return 'Você pode pedir de novo a partir de '.$situacao['liberacao']->format('d/m/Y');
        }
        if ($produto->controla_estoque && $produto->estoque <= 0) {
            return 'Esgotado';
        }
        if ($situacao['disponivel'] < $produto->valor_moedas) {
            $faltam = $produto->valor_moedas - $situacao['disponivel'];

            return 'Faltam '.$faltam.' '.($faltam === 1 ? 'moeda' : 'moedas');
        }

        return null;
    }

    /**
     * Data a partir da qual a pessoa pode pedir de novo: aprovação do último
     * resgate aprovado (ou entregue) + 3 meses, sem pular de mês (30/11 → 28 ou 29/02).
     * Reprovados e cancelados não contam. null = sem restrição.
     */
    public function liberacao(User $user): ?CarbonImmutable
    {
        $ultima = Resgate::where('user_id', $user->id)
            ->whereIn('status', [Resgate::APROVADO, Resgate::ENTREGUE])
            ->max('aprovado_em');

        return $ultima
            ? CarbonImmutable::parse($ultima)->startOfDay()->addMonthsNoOverflow(self::MESES_ENTRE_RESGATES)
            : null;
    }

    /**
     * Cria o pedido: confere tudo com bloqueio no usuário (S-39), congela o
     * preço (S-42), reserva o estoque (S-43) e avisa os admins.
     */
    public function pedir(User $user, Produto $produto): Resgate
    {
        $resgate = DB::transaction(function () use ($user, $produto) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $produto = Produto::whereKey($produto->id)->lockForUpdate()->firstOrFail();

            $motivo = $this->podePedir($user, $produto);
            if ($motivo !== null) {
                throw new RegraDeNegocio(rtrim($motivo, '.').'.');
            }

            if ($produto->controla_estoque) {
                $produto->decrement('estoque');
            }

            $resgate = Resgate::create([
                'user_id' => $user->id,
                'produto_id' => $produto->id,
                'preco_moedas' => $produto->valor_moedas,
                'valor_real' => $produto->valor_real,
                'status' => Resgate::PENDENTE,
                'solicitado_em' => now(),
            ]);

            Auditoria::registrar('resgate_pedido', $resgate, depois: [
                'colaborador_id' => $user->id,
                'cpf' => $user->cpf,
                'produto' => $produto->nome,
                'preco_moedas' => $resgate->preco_moedas,
                'valor_real' => (string) $resgate->valor_real,
            ], autor: $user);

            return $resgate;
        });

        $admins = User::adminsAtivos()->whereNotNull('email')->whereKeyNot($user->id)->get();
        Notification::send($admins, new NovoPedido($resgate->id));

        return $resgate;
    }

    /** Cancelamento pelo colaborador: só o dono e só enquanto pendente. */
    public function cancelarPeloColaborador(Resgate $resgate, User $user): void
    {
        DB::transaction(function () use ($resgate, $user) {
            $resgate = $this->travar($resgate);

            if ($resgate->user_id !== $user->id) {
                throw new RegraDeNegocio('Pedido não encontrado.');
            }
            if ($resgate->status !== Resgate::PENDENTE) {
                throw new RegraDeNegocio('Só dá para cancelar um pedido que ainda está esperando o RH.');
            }

            $this->mudarStatus($resgate, Resgate::CANCELADO, [
                'cancelado_em' => now(),
                'cancelado_por' => $user->id,
                'motivo_cancelamento' => 'Cancelado pelo colaborador',
            ]);
            $this->devolverEstoque($resgate);

            Auditoria::registrar('resgate_cancelado_colaborador', $resgate, ['status' => Resgate::PENDENTE], ['status' => Resgate::CANCELADO], autor: $user);
        });
    }

    // ---------------------------------------------------------------- fila e orçamento

    /**
     * Fila de pendentes (ordem do pedido), com "cabe no orçamento" calculado
     * agora contra o disponível do mês atual e a posição na fila.
     * "Sugerido" = o mais antigo que cabe.
     *
     * @return Collection<int, array{resgate: Resgate, posicao: int, cabe: bool, sugerido: bool}>
     */
    public function fila(): Collection
    {
        $hoje = CarbonImmutable::now();
        $disponivel = $this->orcamento->disponivel((int) $hoje->format('Y'), (int) $hoje->format('n'));
        $sugeridoJa = false;

        return Resgate::with('user.setor', 'produto.fornecedor')
            ->where('status', Resgate::PENDENTE)
            ->orderBy('solicitado_em')->orderBy('id')
            ->get()
            ->values()
            ->map(function (Resgate $r, int $i) use ($disponivel, &$sugeridoJa) {
                $cabe = $r->valorRealCentavos() <= $disponivel;
                $sugerido = $cabe && ! $sugeridoJa;
                $sugeridoJa = $sugeridoJa || $cabe;

                return ['resgate' => $r, 'posicao' => $i + 1, 'cabe' => $cabe, 'sugerido' => $sugerido];
            });
    }

    /**
     * Aprova: confere o orçamento do mês com bloqueio (S-40), cria o débito
     * definitivo, consome o valor real no mês da aprovação e copia as etapas
     * do fornecedor.
     */
    public function aprovar(Resgate $resgate, User $admin): void
    {
        DB::transaction(function () use ($resgate, $admin) {
            $resgate = $this->travar($resgate);
            $this->conferirAdmin($resgate, $admin);

            if ($resgate->status !== Resgate::PENDENTE) {
                throw new RegraDeNegocio('Este pedido não está mais pendente.');
            }

            $agora = CarbonImmutable::now();
            $ano = (int) $agora->format('Y');
            $mes = (int) $agora->format('n');

            // S-40: bloqueia o orçamento do mês; aprovações simultâneas esperam a vez.
            ModeloOrcamento::where('ano', $ano)->where('mes', $mes)->lockForUpdate()->first();
            Resgate::where('orcamento_ano', $ano)->where('orcamento_mes', $mes)->lockForUpdate()->get(['id']);

            $disponivel = $this->orcamento->disponivel($ano, $mes);
            if ($resgate->valorRealCentavos() > $disponivel) {
                throw new RegraDeNegocio(sprintf(
                    'Não cabe no orçamento de %02d/%d: o pedido custa %s e o disponível é %s.',
                    $mes, $ano, $resgate->valor_real_formatado, Dinheiro::formatar($disponivel),
                ));
            }

            $this->mudarStatus($resgate, Resgate::APROVADO, [
                'aprovado_em' => $agora,
                'aprovado_por' => $admin->id,
                'orcamento_ano' => $ano,
                'orcamento_mes' => $mes,
            ]);

            $resgate->load('produto.fornecedor.etapas');

            Movimentacao::create([
                'user_id' => $resgate->user_id,
                'valor' => -$resgate->preco_moedas,
                'origem' => Movimentacao::ORIGEM_RESGATE,
                // O colaborador lê "Troca: <produto>" no extrato.
                'descricao' => 'Troca: '.$resgate->produto->nome,
                'autor_id' => $admin->id,
                'resgate_id' => $resgate->id,
            ]);

            foreach ($resgate->produto->fornecedor->etapasDoFluxo() as $indice => $etapa) {
                $resgate->etapas()->create(['ordem' => $indice + 1, 'nome' => $etapa['nome'], 'e_entrega' => $etapa['entrega']]);
            }

            Auditoria::registrar('resgate_aprovado', $resgate, ['status' => Resgate::PENDENTE], [
                'status' => Resgate::APROVADO,
                'preco_moedas' => $resgate->preco_moedas,
                'valor_real' => (string) $resgate->valor_real,
                'orcamento' => sprintf('%02d/%d', $mes, $ano),
            ]);

            $this->avisar($resgate, 'Seu pedido foi aprovado: '.$resgate->produto->nome.'. O RH está providenciando.');
        });
    }

    /** Reprovação: motivo obrigatório (visível ao colaborador); devolve reserva e estoque. */
    public function reprovar(Resgate $resgate, User $admin, string $motivo): void
    {
        $motivo = $this->texto($motivo);
        if ($motivo === null) {
            throw new RegraDeNegocio('Informe o motivo da reprovação.');
        }

        DB::transaction(function () use ($resgate, $admin, $motivo) {
            $resgate = $this->travar($resgate);
            $this->conferirAdmin($resgate, $admin);

            if ($resgate->status !== Resgate::PENDENTE) {
                throw new RegraDeNegocio('Este pedido não está mais pendente.');
            }

            $this->mudarStatus($resgate, Resgate::REPROVADO, [
                'reprovado_em' => now(),
                'reprovado_por' => $admin->id,
                'motivo_reprovacao' => $motivo,
            ]);
            $this->devolverEstoque($resgate);

            Auditoria::registrar('resgate_reprovado', $resgate, ['status' => Resgate::PENDENTE], ['status' => Resgate::REPROVADO, 'motivo' => $motivo]);

            $this->avisar($resgate, 'Seu pedido não foi aprovado: '.$resgate->produto->nome.'. Motivo: '.$motivo);
        });
    }

    // ---------------------------------------------------------------- etapas e comentários

    /**
     * Conclui a próxima etapa (em ordem).
     * - "Entregue ao colaborador": grava a data de entrega e avisa o colaborador
     *   (para ele, o pedido está entregue).
     * - A última etapa (seja qual for) encerra o pedido (status entregue).
     * Etapas depois da entrega são internas: não geram aviso.
     */
    public function concluirEtapa(Resgate $resgate, ResgateEtapa $etapa, User $admin): void
    {
        DB::transaction(function () use ($resgate, $etapa, $admin) {
            $resgate = $this->travarAprovado($resgate, $admin);
            $proxima = $resgate->proximaEtapa();

            if ($proxima === null || $proxima->id !== $etapa->id) {
                throw new RegraDeNegocio($proxima ? 'Conclua as etapas em ordem: a próxima é "'.$proxima->nome.'".' : 'Não há etapa para concluir.');
            }

            $proxima->update(['concluida_em' => now(), 'concluida_por' => $admin->id]);
            $ultima = $resgate->etapas->last()->id === $proxima->id;

            Auditoria::registrar('resgate_etapa_concluida', $resgate, depois: ['etapa' => $proxima->nome]);

            // O colaborador não vê as etapas do fornecedor (decisão do RH em 01/12/2026):
            // só é avisado quando o pedido é entregue.
            if ($proxima->e_entrega) {
                $resgate->update(['entregue_em' => now()]);
                Auditoria::registrar('resgate_entregue_colaborador', $resgate, depois: ['entregue_em' => $resgate->entregue_em->toDateTimeString()]);
                $this->avisar($resgate, 'Seu pedido foi entregue: '.$resgate->produto->nome.'.');
            }

            if ($ultima) {
                $this->mudarStatus($resgate, Resgate::ENTREGUE);
                Auditoria::registrar('resgate_encerrado', $resgate, ['status' => Resgate::APROVADO], ['status' => Resgate::ENTREGUE]);
            }
        });
    }

    /**
     * Desfaz a última etapa resolvida (concluída ou pulada), para corrigir
     * engano. Se for a de entrega, o pedido volta a "o RH está providenciando";
     * se o pedido estava encerrado, volta para em entrega.
     */
    public function desfazerEtapa(Resgate $resgate, ResgateEtapa $etapa, User $admin): void
    {
        DB::transaction(function () use ($resgate, $etapa, $admin) {
            $resgate = $this->travar($resgate);
            $this->conferirAdmin($resgate, $admin);

            if (! in_array($resgate->status, [Resgate::APROVADO, Resgate::ENTREGUE], true)) {
                throw new RegraDeNegocio('Só dá para desfazer etapas de pedidos aprovados.');
            }

            $ultimaResolvida = $resgate->etapas->filter(fn (ResgateEtapa $e) => $e->resolvida())->last();
            if ($ultimaResolvida === null || $ultimaResolvida->id !== $etapa->id) {
                throw new RegraDeNegocio('Só a última etapa concluída pode ser desfeita.');
            }

            $antes = ['etapa' => $etapa->nome, 'concluida_em' => $ultimaResolvida->concluida_em?->toDateTimeString(), 'pulada' => $ultimaResolvida->pulada];
            $ultimaResolvida->update(['concluida_em' => null, 'concluida_por' => null, 'pulada' => false]);

            if ($resgate->status === Resgate::ENTREGUE) {
                $this->mudarStatus($resgate, Resgate::APROVADO);
            }

            if ($ultimaResolvida->e_entrega) {
                $resgate->update(['entregue_em' => null]);
                $this->avisar($resgate, 'Seu pedido voltou para: o RH está providenciando ('.$resgate->produto->nome.').');
            }

            Auditoria::registrar('resgate_etapa_desfeita', $resgate, $antes, ['etapa' => $etapa->nome, 'concluida_em' => null]);
        });
    }

    /**
     * Inclui uma etapa só neste resgate: antes de "Entregue ao colaborador" se
     * a entrega ainda não aconteceu; senão, no fim (etapa interna).
     */
    public function incluirEtapa(Resgate $resgate, string $nome, User $admin): ResgateEtapa
    {
        $nome = $this->nomeEtapa($nome);

        return DB::transaction(function () use ($resgate, $nome, $admin) {
            $resgate = $this->travarAprovado($resgate, $admin);
            $entrega = $resgate->etapaEntrega();

            if ($entrega && $entrega->concluida_em === null) {
                $ordem = $entrega->ordem;
                foreach ($resgate->etapas->where('ordem', '>=', $ordem)->sortByDesc('ordem') as $e) {
                    $e->update(['ordem' => $e->ordem + 1]);
                }
            } else {
                $ordem = (int) $resgate->etapas->max('ordem') + 1;
            }

            $etapa = $resgate->etapas()->create(['ordem' => $ordem, 'nome' => $nome]);

            Auditoria::registrar('resgate_etapa_incluida', $resgate, depois: ['etapa' => $nome]);

            return $etapa;
        });
    }

    /** Renomeia uma etapa ainda não concluída ("Entregue ao colaborador" não muda de nome). */
    public function renomearEtapa(Resgate $resgate, ResgateEtapa $etapa, string $nome, User $admin): void
    {
        $nome = $this->nomeEtapa($nome);

        DB::transaction(function () use ($resgate, $etapa, $nome, $admin) {
            $resgate = $this->travarAprovado($resgate, $admin);
            $etapa = $this->etapaDoResgate($resgate, $etapa);

            if ($etapa->e_entrega) {
                throw new RegraDeNegocio('A etapa "'.Fornecedor::ETAPA_ENTREGA.'" não pode ser renomeada.');
            }
            if ($etapa->concluida_em !== null) {
                throw new RegraDeNegocio('Esta etapa já foi concluída.');
            }

            $antes = $etapa->nome;
            $etapa->update(['nome' => $nome]);
            Auditoria::registrar('resgate_etapa_renomeada', $resgate, ['etapa' => $antes], ['etapa' => $nome]);
        });
    }

    /** Pula uma etapa não concluída (nunca "Entregue ao colaborador"). */
    public function pularEtapa(Resgate $resgate, ResgateEtapa $etapa, User $admin): void
    {
        DB::transaction(function () use ($resgate, $etapa, $admin) {
            $resgate = $this->travarAprovado($resgate, $admin);
            $etapa = $this->etapaDoResgate($resgate, $etapa);

            if ($etapa->e_entrega) {
                throw new RegraDeNegocio('A etapa "'.Fornecedor::ETAPA_ENTREGA.'" não pode ser pulada.');
            }
            if ($resgate->etapas->last()->id === $etapa->id) {
                throw new RegraDeNegocio('A última etapa não pode ser pulada: conclua-a para encerrar o pedido.');
            }
            if ($etapa->concluida_em !== null || $etapa->pulada) {
                throw new RegraDeNegocio('Esta etapa já foi concluída ou pulada.');
            }

            $etapa->update(['pulada' => true]);
            Auditoria::registrar('resgate_etapa_pulada', $resgate, depois: ['etapa' => $etapa->nome]);
        });
    }

    /** Comentário visível ao colaborador (padrão, gera aviso) ou nota interna. */
    public function comentar(Resgate $resgate, User $admin, string $texto, bool $interno = false, ?int $etapaId = null): ResgateComentario
    {
        $texto = $this->texto($texto);
        if ($texto === null) {
            throw new RegraDeNegocio('Escreva o comentário.');
        }

        return DB::transaction(function () use ($resgate, $admin, $texto, $interno, $etapaId) {
            $resgate = $this->travar($resgate);
            $this->conferirAdmin($resgate, $admin);

            if ($etapaId !== null && ! $resgate->etapas->contains('id', $etapaId)) {
                throw new RegraDeNegocio('Etapa não encontrada neste pedido.');
            }

            $comentario = $resgate->comentarios()->create([
                'resgate_etapa_id' => $etapaId,
                'autor_id' => $admin->id,
                'texto' => $texto,
                'interno' => $interno,
            ]);

            Auditoria::registrar('resgate_comentario', $resgate, depois: ['interno' => $interno, 'texto' => $texto]);

            if (! $interno) {
                $this->avisar($resgate, 'O RH comentou no seu pedido: '.$resgate->produto->nome.'.', Aviso::COMENTARIO);
            }

            return $comentario;
        });
    }

    // ---------------------------------------------------------------- desligamento

    // ---------------------------------------------------------------- cancelamento de aprovado

    /**
     * Cancela um pedido aprovado que ainda NÃO foi entregue ao colaborador
     * (ex.: o colaborador desistiu). Motivo obrigatório (o colaborador vê).
     * As moedas voltam (estorno do débito). Compra não feita → o valor deixa de
     * contar no orçamento e o estoque volta; compra feita → continua contando.
     * Cancelado não conta no limite de 3 meses: ele pode pedir de novo na hora.
     */
    public function cancelarAprovado(Resgate $resgate, User $admin, string $motivo, ?bool $compraRealizada): void
    {
        $motivo = $this->texto($motivo);
        if ($motivo === null) {
            throw new RegraDeNegocio('Informe o motivo do cancelamento.');
        }
        if ($compraRealizada === null) {
            throw new RegraDeNegocio('Informe se a compra já foi feita.');
        }

        DB::transaction(function () use ($resgate, $admin, $motivo, $compraRealizada) {
            $resgate = $this->travar($resgate);
            $this->conferirAdmin($resgate, $admin);

            if ($resgate->status !== Resgate::APROVADO) {
                throw new RegraDeNegocio('Só pedidos aprovados podem ser cancelados por aqui.');
            }
            if ($resgate->foiEntregueAoColaborador()) {
                throw new RegraDeNegocio('Este pedido já foi entregue ao colaborador e não pode ser cancelado. Para devolver moedas, faça um lançamento de "Outro motivo".');
            }

            $this->cancelarAprovadoInterno($resgate, $admin, $motivo, $compraRealizada);

            Auditoria::registrar('resgate_cancelado_aprovado', $resgate, ['status' => Resgate::APROVADO], [
                'status' => Resgate::CANCELADO, 'motivo' => $motivo, 'compra_realizada' => $compraRealizada,
            ]);

            $this->avisar($resgate, 'Seu pedido foi cancelado: '.$resgate->produto->nome.'. Motivo: '.$motivo.'. As moedas voltaram para você.');
        });
    }

    // ---------------------------------------------------------------- desligamento

    /** Pedidos em aberto: pendentes e aprovados ainda não entregues ao colaborador. */
    public function pedidosEmAberto(User $user): Collection
    {
        return Resgate::with('produto')->where('user_id', $user->id)
            ->where(fn ($q) => $q->where('status', Resgate::PENDENTE)
                ->orWhere(fn ($a) => $a->where('status', Resgate::APROVADO)->whereNull('entregue_em')))
            ->orderBy('solicitado_em')->get();
    }

    /**
     * Cancela um pedido em aberto por desligamento (ESCOPO 2.7).
     * - Pendente: libera a reserva (e o estoque).
     * - Aprovado e ainda não entregue: estorna o débito (as moedas voltam ao
     *   saldo congelado) e registra se a compra já foi feita.
     * - Já entregue ao colaborador (mesmo faltando etapa interna, como a nota):
     *   não muda.
     * Deve ser chamado DENTRO da transação da inativação.
     */
    public function cancelarPorInativacao(Resgate $resgate, User $admin, ?bool $compraRealizada): void
    {
        $resgate = $this->travar($resgate);

        if ($resgate->status === Resgate::PENDENTE) {
            $this->mudarStatus($resgate, Resgate::CANCELADO, [
                'cancelado_em' => now(), 'cancelado_por' => $admin->id, 'motivo_cancelamento' => 'Desligamento',
            ]);
            $this->devolverEstoque($resgate);
        } elseif ($resgate->status === Resgate::APROVADO && ! $resgate->foiEntregueAoColaborador()) {
            if ($compraRealizada === null) {
                throw new RegraDeNegocio('Informe se a compra do pedido "'.$resgate->produto->nome.'" já foi feita.');
            }

            $this->cancelarAprovadoInterno($resgate, $admin, 'Desligamento', $compraRealizada);
        } else {
            return; // Entregue, reprovado ou cancelado: não muda.
        }

        Auditoria::registrar('resgate_cancelado_desligamento', $resgate, null, [
            'status' => Resgate::CANCELADO,
            'compra_realizada' => $resgate->compra_realizada,
        ]);

        $this->avisar($resgate, 'Seu pedido foi cancelado: '.$resgate->produto->nome.'.');
    }

    /** Estorno do débito + status cancelado + estoque (se a compra não foi feita). */
    private function cancelarAprovadoInterno(Resgate $resgate, User $admin, string $motivo, bool $compraRealizada): void
    {
        $debito = Movimentacao::where('resgate_id', $resgate->id)->where('origem', Movimentacao::ORIGEM_RESGATE)->firstOrFail();
        Movimentacao::create([
            'user_id' => $resgate->user_id,
            'valor' => -$debito->valor,
            'origem' => Movimentacao::ORIGEM_ESTORNO,
            'descricao' => 'Estorno: '.$debito->descricao,
            'observacao' => 'Pedido cancelado: '.$motivo,
            'autor_id' => $admin->id,
            'resgate_id' => $resgate->id,
            'estorno_de_id' => $debito->id,
        ]);

        $this->mudarStatus($resgate, Resgate::CANCELADO, [
            'cancelado_em' => now(), 'cancelado_por' => $admin->id,
            'motivo_cancelamento' => $motivo, 'compra_realizada' => $compraRealizada,
        ]);

        if (! $compraRealizada) {
            $this->devolverEstoque($resgate);
        }
    }

    // ---------------------------------------------------------------- apoio

    /** S-41: só as transições permitidas; qualquer outra é erro de programação. */
    private function mudarStatus(Resgate $resgate, string $novo, array $campos = []): void
    {
        if (! $resgate->podeIrPara($novo)) {
            throw new LogicException("Transição de status inválida: {$resgate->status} → {$novo}.");
        }

        $resgate->update(['status' => $novo] + $campos);
    }

    private function travar(Resgate $resgate): Resgate
    {
        return Resgate::with('produto', 'etapas')->whereKey($resgate->id)->lockForUpdate()->firstOrFail();
    }

    private function travarAprovado(Resgate $resgate, User $admin): Resgate
    {
        $resgate = $this->travar($resgate);
        $this->conferirAdmin($resgate, $admin);

        if ($resgate->status !== Resgate::APROVADO) {
            throw new RegraDeNegocio('As etapas só podem ser mexidas em pedidos aprovados (em entrega).');
        }

        return $resgate;
    }

    /** S-32: o admin não age no próprio resgate. */
    private function conferirAdmin(Resgate $resgate, User $admin): void
    {
        if (! $admin->isAdmin() || ! $admin->estaAtivo()) {
            throw new RegraDeNegocio('Só admins podem fazer isso.');
        }
        if ($resgate->user_id === $admin->id) {
            throw new RegraDeNegocio('Você não pode aprovar, reprovar, avançar nem comentar o seu próprio pedido.');
        }
    }

    private function etapaDoResgate(Resgate $resgate, ResgateEtapa $etapa): ResgateEtapa
    {
        return $resgate->etapas->firstWhere('id', $etapa->id) ?? throw new RegraDeNegocio('Etapa não encontrada neste pedido.');
    }

    /** S-43: estoque volta (nunca fica negativo, e só se o produto controla estoque). */
    private function devolverEstoque(Resgate $resgate): void
    {
        $produto = Produto::whereKey($resgate->produto_id)->lockForUpdate()->first();

        if ($produto && $produto->controla_estoque) {
            $produto->increment('estoque');
        }
    }

    private function avisar(Resgate $resgate, string $texto, string $tipo = Aviso::PEDIDO): void
    {
        // Leva ao detalhe do pedido em "Meus pedidos".
        $this->avisos->criar($resgate->user_id, $texto, $tipo, route('pedidos.detalhe', ['resgate' => $resgate->id], absolute: false));
    }

    private function nomeEtapa(string $nome): string
    {
        $nome = trim(preg_replace('/\s+/u', ' ', strip_tags($nome)));

        if ($nome === '' || mb_strlen($nome) > 100) {
            throw new RegraDeNegocio('Informe o nome da etapa (até 100 caracteres).');
        }
        if (mb_strtolower($nome) === mb_strtolower(Fornecedor::ETAPA_ENTREGA)) {
            throw new RegraDeNegocio('"'.Fornecedor::ETAPA_ENTREGA.'" já faz parte deste pedido.');
        }

        return $nome;
    }

    /** S-53: texto livre sem HTML, até 500 caracteres. Vazio vira null. */
    private function texto(string $valor): ?string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', strip_tags($valor)));

        if ($texto === '') {
            return null;
        }
        if (mb_strlen($texto) > self::TAMANHO_TEXTO) {
            throw new RegraDeNegocio('O texto pode ter no máximo '.self::TAMANHO_TEXTO.' caracteres.');
        }

        return $texto;
    }
}
