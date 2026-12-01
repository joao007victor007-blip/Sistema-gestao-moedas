<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Etapa do modelo de fluxo de um fornecedor. e_entrega marca "Entregue ao colaborador".
 */
class FornecedorEtapa extends Model
{
    protected $table = 'fornecedor_etapas';

    protected $fillable = ['fornecedor_id', 'ordem', 'nome', 'e_entrega'];

    protected function casts(): array
    {
        return [
            'ordem' => 'integer',
            'e_entrega' => 'boolean',
        ];
    }
}
