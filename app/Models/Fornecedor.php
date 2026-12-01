<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fornecedor e o seu modelo de fluxo de entrega (ESCOPO seção 4).
 *
 * Todo fluxo tem exatamente uma etapa "Entregue ao colaborador" (obrigatória,
 * sem renomear nem remover), em qualquer posição (decisão de 28/11/2026).
 */
class Fornecedor extends Model
{
    /** Nome da etapa de entrega, obrigatória em todo fluxo. */
    public const ETAPA_ENTREGA = 'Entregue ao colaborador';

    protected $table = 'fornecedores';

    /** Mesmo padrão do banco, para o model já nascer com ele. */
    protected $attributes = ['ativo' => true];

    protected $fillable = ['nome', 'contato_nome', 'telefone', 'email', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function scopeAtivos(Builder $query): void
    {
        $query->where('ativo', true);
    }

    /** Etapas do fluxo, na ordem (inclui a de entrega). */
    public function etapas(): HasMany
    {
        return $this->hasMany(FornecedorEtapa::class)->orderBy('ordem');
    }

    public function produtos(): HasMany
    {
        return $this->hasMany(Produto::class);
    }

    /**
     * O fluxo que a aprovação do resgate copia (etapa 05). Se, por algum
     * motivo, faltar a etapa de entrega, ela é acrescentada no fim.
     *
     * @return array<int, array{nome: string, entrega: bool}>
     */
    public function etapasDoFluxo(): array
    {
        $etapas = $this->etapas->map(fn (FornecedorEtapa $e) => ['nome' => $e->nome, 'entrega' => $e->e_entrega])->all();

        if (! collect($etapas)->contains('entrega', true)) {
            $etapas[] = ['nome' => self::ETAPA_ENTREGA, 'entrega' => true];
        }

        return $etapas;
    }

    /** Só os nomes, na ordem (para exibir). @return array<int, string> */
    public function fluxoCompleto(): array
    {
        return array_column($this->etapasDoFluxo(), 'nome');
    }
}
