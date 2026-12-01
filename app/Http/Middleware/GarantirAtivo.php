<?php

namespace App\Http\Middleware;

use App\Services\Autenticacao;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * S-25 / S-28: usuário inativo perde o acesso na hora, mesmo com sessão aberta.
 */
class GarantirAtivo
{
    public function __construct(private readonly Autenticacao $autenticacao) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->estaAtivo()) {
            $this->autenticacao->sair($request, 'sessao_encerrada_inativo');

            return redirect()->route('login')->withErrors(['cpf' => __('auth.failed')]);
        }

        return $next($request);
    }
}
