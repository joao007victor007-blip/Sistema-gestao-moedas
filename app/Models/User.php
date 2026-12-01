<?php

namespace App\Models;

use App\Support\Cpf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Colaborador (e admin: mesma conta, mesmo CPF).
 *
 * O saldo NÃO é uma coluna: é sempre a soma de "movimentacoes" (etapa 02).
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'nome',
        'cpf',
        'data_nascimento',
        'data_admissao',
        'cargo_id',
        'setor_id',
        'celular',
        'email',
        'is_admin',
        'ativo',
        'inativado_em',
        'motivo_inativacao',
        'password',
        'senha_padrao',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'data_nascimento' => 'date',
            'data_admissao' => 'date',
            'is_admin' => 'boolean',
            'ativo' => 'boolean',
            'inativado_em' => 'datetime',
            'senha_padrao' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /** A senha padrão do colaborador: "@" + os 11 números do CPF. */
    public static function senhaPadraoDoCpf(string $cpf): string
    {
        return '@'.Cpf::normalizar($cpf);
    }

    public function isAdmin(): bool
    {
        return $this->is_admin;
    }

    public function estaAtivo(): bool
    {
        return $this->ativo;
    }

    public function usaSenhaPadrao(): bool
    {
        return $this->senha_padrao;
    }

    /** CPF mascarado (***.456.789-**), para telas e auditoria. */
    protected function cpfMascarado(): Attribute
    {
        return Attribute::get(fn () => Cpf::mascarar($this->cpf));
    }

    /** Primeiro nome, para saudações. */
    protected function primeiroNome(): Attribute
    {
        return Attribute::get(fn () => strtok((string) $this->nome, ' ') ?: (string) $this->nome);
    }

    public function cargo(): BelongsTo
    {
        return $this->belongsTo(Cargo::class);
    }

    public function setor(): BelongsTo
    {
        return $this->belongsTo(Setor::class);
    }

    public function movimentacoes(): HasMany
    {
        return $this->hasMany(Movimentacao::class);
    }

    public function scopeAtivos(Builder $query): void
    {
        $query->where('ativo', true);
    }

    public function scopeAdminsAtivos(Builder $query): void
    {
        $query->where('ativo', true)->where('is_admin', true);
    }
}
