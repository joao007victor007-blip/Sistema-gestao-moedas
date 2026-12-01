<?php

namespace App\Livewire\Concerns;

use App\Exceptions\RegraDeNegocio;
use Illuminate\Support\Facades\Gate;

/**
 * Componentes do Gestor Moedas: confere a permissão de admin em TODA
 * requisição (montagem e cada ação), nunca só escondendo botões (S-29).
 * Também padroniza as mensagens de sucesso e de erro na tela.
 */
trait ExigeAdmin
{
    /** Mensagem de sucesso mostrada no topo do componente. */
    public ?string $aviso = null;

    /** Mensagem de erro (regra de negócio) mostrada no topo do componente. */
    public ?string $erro = null;

    public function bootExigeAdmin(): void
    {
        Gate::authorize('admin');
    }

    /**
     * Executa uma operação de serviço e mostra o resultado.
     * Regras do escopo viram mensagem de erro; validação vai para os campos.
     */
    protected function executar(callable $operacao, string $sucesso): bool
    {
        $this->aviso = null;
        $this->erro = null;

        try {
            $operacao();
        } catch (RegraDeNegocio $e) {
            $this->erro = $e->getMessage();

            return false;
        }

        $this->aviso = $sucesso;

        return true;
    }
}
