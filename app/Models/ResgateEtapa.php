<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Etapa de entrega de um resgate (cópia do modelo do fornecedor na aprovação).
 * e_entrega marca "Entregue ao colaborador".
 */
class ResgateEtapa extends Model
{
    protected $table = 'resgate_etapas';

    protected $fillable = ['resgate_id', 'ordem', 'nome', 'e_entrega', 'concluida_em', 'concluida_por', 'pulada'];

    protected function casts(): array
    {
        return [
            'ordem' => 'integer',
            'e_entrega' => 'boolean',
            'concluida_em' => 'datetime',
            'pulada' => 'boolean',
        ];
    }

    public function resgate(): BelongsTo
    {
        return $this->belongsTo(Resgate::class);
    }

    public function concluidaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'concluida_por');
    }

    /** Concluída ou pulada. */
    public function resolvida(): bool
    {
        return $this->concluida_em !== null || $this->pulada;
    }
}
