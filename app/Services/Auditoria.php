<?php

namespace App\Services;

use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Support\Cpf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Grava a auditoria (S-60, S-61). Toda ação administrativa e toda ação
 * automática passa por aqui (docs/ESCOPO.md, seção 7).
 *
 * - Autor: o usuário logado; sem usuário (comando agendado, falha de login) fica nulo = "Sistema".
 * - IP e navegador: da requisição; no console ficam nulos.
 * - CPF sempre mascarado; senhas e tokens nunca são gravados.
 */
class Auditoria
{
    /** Campos que nunca vão para a auditoria. */
    private const CAMPOS_PROIBIDOS = ['password', 'senha', 'senha_atual', 'password_confirmation', 'remember_token', 'token', 'token_hash'];

    /**
     * @param  string  $acao  ex.: "login", "login_falhou", "senha_trocada"
     * @param  Model|string|null  $entidade  model afetado (grava tabela e id) ou um nome livre
     * @param  array<string, mixed>|null  $antes
     * @param  array<string, mixed>|null  $depois
     * @param  User|null  $autor  informe quando o autor não é o usuário logado (ex.: no momento do login)
     */
    public static function registrar(
        string $acao,
        Model|string|null $entidade = null,
        ?array $antes = null,
        ?array $depois = null,
        ?User $autor = null,
    ): RegistroAuditoria {
        $noConsole = app()->runningInConsole() && ! app()->runningUnitTests();
        $requisicao = $noConsole ? null : request();

        return RegistroAuditoria::create([
            'user_id' => $autor?->getKey() ?? Auth::id(),
            'acao' => $acao,
            'entidade' => $entidade instanceof Model ? $entidade->getTable() : $entidade,
            'entidade_id' => $entidade instanceof Model ? $entidade->getKey() : null,
            'antes' => self::limpar($antes),
            'depois' => self::limpar($depois),
            'ip' => $requisicao?->ip(),
            'user_agent' => $requisicao ? mb_substr((string) $requisicao->userAgent(), 0, 500) : null,
        ]);
    }

    /**
     * Mascara CPFs e remove campos sensíveis.
     *
     * @param  array<string, mixed>|null  $dados
     * @return array<string, mixed>|null
     */
    private static function limpar(?array $dados): ?array
    {
        if ($dados === null) {
            return null;
        }

        $limpo = [];
        foreach ($dados as $campo => $valor) {
            if (in_array($campo, self::CAMPOS_PROIBIDOS, true)) {
                continue;
            }
            if ($campo === 'cpf' && $valor !== null) {
                $valor = Cpf::mascarar($valor);
            }
            $limpo[$campo] = is_array($valor) ? self::limpar($valor) : $valor;
        }

        return $limpo;
    }
}
