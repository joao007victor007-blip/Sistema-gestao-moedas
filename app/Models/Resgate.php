<?php

namespace App\Models;

use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Um resgate (troca de moedas por um produto). ESCOPO 2.6.
 * Use o serviço App\Services\Resgates para qualquer mudança.
 */
class Resgate extends Model
{
    public const PENDENTE = 'pendente';

    public const APROVADO = 'aprovado';

    public const ENTREGUE = 'entregue';

    public const REPROVADO = 'reprovado';

    public const CANCELADO = 'cancelado';

    /**
     * S-41: transições permitidas. "entregue" = todas as etapas concluídas
     * (pedido encerrado); só volta para "aprovado" pelo "Desfazer" da última etapa.
     */
    public const TRANSICOES = [
        self::PENDENTE => [self::APROVADO, self::REPROVADO, self::CANCELADO],
        self::APROVADO => [self::ENTREGUE, self::CANCELADO],
        self::ENTREGUE => [self::APROVADO],
        self::REPROVADO => [],
        self::CANCELADO => [],
    ];

    protected $table = 'resgates';

    protected $fillable = [
        'user_id', 'produto_id', 'preco_moedas', 'valor_real', 'status', 'solicitado_em',
        'aprovado_em', 'aprovado_por', 'orcamento_ano', 'orcamento_mes',
        'reprovado_em', 'reprovado_por', 'motivo_reprovacao',
        'cancelado_em', 'cancelado_por', 'motivo_cancelamento', 'compra_realizada', 'entregue_em',
    ];

    protected function casts(): array
    {
        return [
            'preco_moedas' => 'integer',
            'valor_real' => 'decimal:2',
            'solicitado_em' => 'datetime',
            'aprovado_em' => 'datetime',
            'reprovado_em' => 'datetime',
            'cancelado_em' => 'datetime',
            'entregue_em' => 'datetime',
            'compra_realizada' => 'boolean',
            'orcamento_ano' => 'integer',
            'orcamento_mes' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }

    public function aprovador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprovado_por');
    }

    public function reprovador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reprovado_por');
    }

    public function etapas(): HasMany
    {
        return $this->hasMany(ResgateEtapa::class)->orderBy('ordem');
    }

    public function comentarios(): HasMany
    {
        return $this->hasMany(ResgateComentario::class)->orderBy('created_at');
    }

    /** O débito definitivo criado na aprovação. */
    public function debito(): HasOne
    {
        return $this->hasOne(Movimentacao::class)->where('origem', Movimentacao::ORIGEM_RESGATE);
    }

    public function valorRealCentavos(): int
    {
        return Dinheiro::centavosDoDecimal((string) $this->valor_real);
    }

    protected function valorRealFormatado(): Attribute
    {
        return Attribute::get(fn () => Dinheiro::formatar($this->valorRealCentavos()));
    }

    /**
     * O colaborador já recebeu? (a etapa "Entregue ao colaborador" foi
     * concluída). Pode faltar etapa interna depois, como a nota fiscal.
     */
    public function foiEntregueAoColaborador(): bool
    {
        return $this->entregue_em !== null;
    }

    public function etapaEntrega(): ?ResgateEtapa
    {
        return $this->etapas->firstWhere('e_entrega', true);
    }

    /** Próxima etapa a concluir (a primeira não concluída e não pulada). */
    public function proximaEtapa(): ?ResgateEtapa
    {
        return $this->etapas->first(fn (ResgateEtapa $e) => $e->concluida_em === null && ! $e->pulada);
    }

    /** Percentual de etapas resolvidas (concluídas ou puladas), para a barra de progresso. */
    public function progresso(): int
    {
        $total = $this->etapas->count();
        if ($total === 0) {
            return $this->status === self::ENTREGUE ? 100 : 0;
        }

        $feitas = $this->etapas->filter(fn (ResgateEtapa $e) => $e->concluida_em !== null || $e->pulada)->count();

        return intdiv($feitas * 100, $total);
    }

    public function podeIrPara(string $status): bool
    {
        return in_array($status, self::TRANSICOES[$this->status] ?? [], true);
    }

    public function estaAberto(): bool
    {
        return in_array($this->status, [self::PENDENTE, self::APROVADO], true);
    }
}
