<?php

namespace App\Models;

use App\Models\Builders\SomenteInsercaoBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Uma linha do extrato (ESCOPO 2.1). Só INSERT (S-35): alterar ou apagar lança
 * exceção. Erros se corrigem com estorno (movimentação oposta, estorno_de_id).
 */
class Movimentacao extends Model
{
    public const ORIGEM_ACAO = 'acao';

    public const ORIGEM_OUTRO_MOTIVO = 'outro_motivo';

    public const ORIGEM_RESGATE = 'resgate';

    public const ORIGEM_ESTORNO = 'estorno';

    public const ORIGEM_SISTEMA = 'sistema';

    /** Boas-vindas é paga uma vez na vida: ano de referência fixo 0 no índice único. */
    public const ANO_BOAS_VINDAS = 0;

    /**
     * Saldo trazido na migração (importação tipo "migracao"). Uma vez por pessoa:
     * chave_automatica "saldo_inicial" com ano 0 no índice único.
     */
    public const CHAVE_SALDO_INICIAL = 'saldo_inicial';

    /** O que o colaborador lê no extrato (ele não sabe que existia uma planilha). */
    public const DESCRICAO_SALDO_INICIAL = 'Saldo importado';

    protected $table = 'movimentacoes';

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'valor', 'origem', 'acao_id', 'descricao', 'observacao', 'autor_id',
        'lote_id', 'resgate_id', 'estorno_de_id', 'chave_automatica', 'ano_referencia', 'expira_em',
    ];

    protected function casts(): array
    {
        return [
            'valor' => 'integer',
            'ano_referencia' => 'integer',
            'expira_em' => 'date',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Movimentações não podem ser alteradas. Use um estorno.'));
        static::deleting(fn () => throw new LogicException('Movimentações não podem ser apagadas. Use um estorno.'));
    }

    public function newEloquentBuilder($query): SomenteInsercaoBuilder
    {
        return new SomenteInsercaoBuilder($query);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function acao(): BelongsTo
    {
        return $this->belongsTo(Acao::class);
    }

    /** Quem lançou; nulo = Sistema. */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'estorno_de_id');
    }

    public function estorno(): HasOne
    {
        return $this->hasOne(self::class, 'estorno_de_id');
    }
}
