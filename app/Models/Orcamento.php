<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Orçamento de um mês, em R$. Use o serviço App\Services\Orcamento.
 */
class Orcamento extends Model
{
    protected $table = 'orcamentos';

    protected $fillable = ['ano', 'mes', 'valor'];

    protected function casts(): array
    {
        return [
            'ano' => 'integer',
            'mes' => 'integer',
            'valor' => 'decimal:2',
        ];
    }
}
