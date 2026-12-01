<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Configuração chave/valor (ex.: interruptores dos créditos automáticos).
 */
class Configuracao extends Model
{
    public const CREDITO_ANIVERSARIO = 'credito_aniversario';

    public const CREDITO_TEMPO_EMPRESA = 'credito_tempo_empresa';

    protected $table = 'configuracoes';

    protected $fillable = ['chave', 'valor'];

    public static function ligada(string $chave): bool
    {
        return static::where('chave', $chave)->value('valor') === '1';
    }
}
