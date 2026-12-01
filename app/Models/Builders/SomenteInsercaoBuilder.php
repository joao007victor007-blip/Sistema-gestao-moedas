<?php

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Builder para tabelas que só recebem INSERT (auditoria, e na etapa 02 as
 * movimentações). Bloqueia UPDATE e DELETE em massa feitos pelo Eloquent.
 */
class SomenteInsercaoBuilder extends Builder
{
    public function update(array $values)
    {
        throw new LogicException('Esta tabela só aceita inclusão: registros não podem ser alterados.');
    }

    public function delete()
    {
        throw new LogicException('Esta tabela só aceita inclusão: registros não podem ser apagados.');
    }

    public function forceDelete()
    {
        return $this->delete();
    }
}
