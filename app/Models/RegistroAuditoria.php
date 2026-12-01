<?php

namespace App\Models;

use App\Models\Builders\SomenteInsercaoBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Um registro da tabela "auditoria" (S-60, S-61). Só INSERT: alterar ou apagar
 * lança exceção. Para gravar, use App\Services\Auditoria::registrar().
 */
class RegistroAuditoria extends Model
{
    protected $table = 'auditoria';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'acao', 'entidade', 'entidade_id', 'antes', 'depois', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return [
            'antes' => 'array',
            'depois' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A auditoria não pode ser alterada.'));
        static::deleting(fn () => throw new LogicException('A auditoria não pode ser apagada.'));
    }

    public function newEloquentBuilder($query): SomenteInsercaoBuilder
    {
        return new SomenteInsercaoBuilder($query);
    }

    /** Autor da ação; nulo = Sistema (ou visitante não identificado). */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
