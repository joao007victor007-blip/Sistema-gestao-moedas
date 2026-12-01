<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Resultado de uma linha confirmada da importação.
 */
class ImportacaoResultado extends Model
{
    protected $table = 'importacao_resultados';

    public const UPDATED_AT = null;

    protected $fillable = ['importacao_id', 'linha', 'nome', 'cpf_mascarado', 'resultado', 'motivo', 'user_id'];

    protected function casts(): array
    {
        return ['linha' => 'integer'];
    }
}
