<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aviso no sino do painel do colaborador.
 */
class Aviso extends Model
{
    public const MOEDAS = 'moedas';

    public const PEDIDO = 'pedido';

    public const COMENTARIO = 'comentario';

    protected $table = 'avisos';

    protected $fillable = ['user_id', 'tipo', 'texto', 'link', 'lido_em'];

    protected function casts(): array
    {
        return ['lido_em' => 'datetime'];
    }

    public function scopeNaoLidos(Builder $query): void
    {
        $query->whereNull('lido_em');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
