<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Faixa de Tempo de empresa: "a partir de N anos = X moedas" (ESCOPO 2.4).
 */
class FaixaTempoEmpresa extends Model
{
    protected $table = 'faixas_tempo_empresa';

    protected $fillable = ['anos_minimos', 'valor'];

    protected function casts(): array
    {
        return [
            'anos_minimos' => 'integer',
            'valor' => 'integer',
        ];
    }

    /** Maior faixa com N ≤ anos completos; null se nenhuma se aplica. */
    public static function paraAnos(int $anosCompletos): ?self
    {
        return static::where('anos_minimos', '<=', $anosCompletos)
            ->orderByDesc('anos_minimos')
            ->first();
    }
}
