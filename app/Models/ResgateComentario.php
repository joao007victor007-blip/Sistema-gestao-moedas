<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comentário do RH num resgate: visível ao colaborador ou nota interna.
 */
class ResgateComentario extends Model
{
    protected $table = 'resgate_comentarios';

    protected $fillable = ['resgate_id', 'resgate_etapa_id', 'autor_id', 'texto', 'interno'];

    protected function casts(): array
    {
        return ['interno' => 'boolean'];
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function etapa(): BelongsTo
    {
        return $this->belongsTo(ResgateEtapa::class, 'resgate_etapa_id');
    }
}
