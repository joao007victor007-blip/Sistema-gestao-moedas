<?php

namespace App\Models;

use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Produto da loja (ESCOPO seção 4).
 */
class Produto extends Model
{
    protected $table = 'produtos';

    /** Mesmos padrões do banco, para o model já nascer com eles. */
    protected $attributes = [
        'ativo' => true,
        'controla_estoque' => false,
        'estoque' => 0,
    ];

    protected $fillable = [
        'nome', 'descricao', 'fornecedor_id', 'valor_real', 'valor_moedas',
        'foto', 'controla_estoque', 'estoque', 'ativo',
    ];

    protected function casts(): array
    {
        return [
            'valor_real' => 'decimal:2',
            'valor_moedas' => 'integer',
            'controla_estoque' => 'boolean',
            'estoque' => 'integer',
            'ativo' => 'boolean',
        ];
    }

    public function scopeAtivos(Builder $query): void
    {
        $query->where('ativo', true);
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    /** "R$ 1.234,56" */
    protected function valorRealFormatado(): Attribute
    {
        return Attribute::get(fn () => Dinheiro::formatar(Dinheiro::centavosDoDecimal((string) $this->valor_real)));
    }

    /** Endereço da foto (rota autenticada, S-50) ou null. */
    protected function urlFoto(): Attribute
    {
        return Attribute::get(fn () => $this->foto ? route('fotos.produto', ['arquivo' => $this->foto]) : null);
    }

    public function resgates(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Resgate::class);
    }

    /** Produto com pedidos não pode ser excluído, só inativado. */
    public function possuiPedidos(): bool
    {
        return $this->resgates()->exists();
    }
}
