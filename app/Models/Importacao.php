<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma importação de planilha (ESCOPO seção 6).
 */
class Importacao extends Model
{
    public const PREVIA = 'previa';

    public const PROCESSANDO = 'processando';

    public const CONCLUIDA = 'concluida';

    public const CANCELADA = 'cancelada';

    /** Colaboradores novos: recebem os créditos de entrada. */
    public const TIPO_NOVOS = 'novos';

    /** Migração da planilha antiga: entram com o saldo informado, sem créditos de entrada. */
    public const TIPO_MIGRACAO = 'migracao';

    protected $table = 'importacoes';

    protected $fillable = [
        'user_id', 'tipo', 'nome_original', 'arquivo', 'status', 'total_linhas', 'prontos', 'recusados',
        'cargos_novos', 'setores_novos', 'processadas', 'criados', 'confirmada_em', 'concluida_em',
    ];

    protected function casts(): array
    {
        return [
            'prontos' => 'array',
            'recusados' => 'array',
            'cargos_novos' => 'array',
            'setores_novos' => 'array',
            'total_linhas' => 'integer',
            'processadas' => 'integer',
            'criados' => 'integer',
            'confirmada_em' => 'datetime',
            'concluida_em' => 'datetime',
        ];
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function resultados(): HasMany
    {
        return $this->hasMany(ImportacaoResultado::class);
    }

    public function eMigracao(): bool
    {
        return $this->tipo === self::TIPO_MIGRACAO;
    }

    /** Soma dos saldos das linhas prontas (migração). */
    public function somaSaldos(): int
    {
        return (int) array_sum(array_column($this->prontos ?? [], 'saldo'));
    }

    public function totalProntos(): int
    {
        return count($this->prontos ?? []);
    }

    public function totalRecusadosPrevia(): int
    {
        return count($this->recusados ?? []);
    }

    /** Recusas na prévia + recusas na confirmação (ex.: CPF cadastrado no meio do caminho). */
    public function totalRecusados(): int
    {
        return $this->totalRecusadosPrevia() + $this->resultados()->where('resultado', 'recusado')->count();
    }
}
