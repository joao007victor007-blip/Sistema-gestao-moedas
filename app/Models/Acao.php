<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma ação da tabela de valores (ESCOPO 2.4). Ex.: Aniversário = +20, Advertência verbal = −15.
 */
class Acao extends Model
{
    public const BOAS_VINDAS = 'boas_vindas';

    public const ANIVERSARIO = 'aniversario';

    public const TEMPO_EMPRESA = 'tempo_empresa';

    public const CREDITO = 'credito';

    public const DEBITO = 'debito';

    protected $table = 'acoes';

    protected $fillable = ['nome', 'tipo', 'valor', 'chave_sistema', 'ativa'];

    protected function casts(): array
    {
        return [
            'valor' => 'integer',
            'ativa' => 'boolean',
        ];
    }

    /** Ação do sistema pela chave (boas_vindas, aniversario, tempo_empresa). */
    public static function sistema(string $chave): self
    {
        return static::where('chave_sistema', $chave)->firstOrFail();
    }

    public function scopeAtivas(Builder $query): void
    {
        $query->where('ativa', true);
    }

    public function eDoSistema(): bool
    {
        return $this->chave_sistema !== null;
    }

    public function eCredito(): bool
    {
        return $this->tipo === self::CREDITO;
    }

    /** Valor com o sinal do tipo: +20 ou −15. */
    public function valorComSinal(): int
    {
        return $this->eCredito() ? $this->valor : -$this->valor;
    }

    /** Texto para a tela: "+20" ou "−15" (com o sinal de menos tipográfico). */
    protected function valorFormatado(): Attribute
    {
        return Attribute::get(fn () => ($this->eCredito() ? '+' : '−').$this->valor);
    }

    public function movimentacoes(): HasMany
    {
        return $this->hasMany(Movimentacao::class);
    }
}
