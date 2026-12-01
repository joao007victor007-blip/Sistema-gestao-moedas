<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Parceiro (convênio/benefício), só informativo: não tem ligação com moedas.
 */
class Parceiro extends Model
{
    protected $table = 'parceiros';

    /** Mesmo padrão do banco, para o model já nascer com ele. */
    protected $attributes = ['ativo' => true];

    protected $fillable = ['nome', 'beneficio', 'informacoes', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function scopeAtivos(Builder $query): void
    {
        $query->where('ativo', true);
    }
}
