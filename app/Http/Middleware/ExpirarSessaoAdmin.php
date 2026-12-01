<?php

namespace App\Http\Middleware;

use App\Services\Autenticacao;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * S-24: a sessão do admin termina depois de 30 minutos sem uso,
 * no Gestor Moedas e também no "Meu painel".
 */
class ExpirarSessaoAdmin
{
    public const MINUTOS_SEM_USO = 30;

    public function __construct(private readonly Autenticacao $autenticacao) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->isAdmin()) {
            $ultima = (int) $request->session()->get(Autenticacao::SESSAO_ULTIMA_ATIVIDADE, 0);

            if (now()->getTimestamp() - $ultima > self::MINUTOS_SEM_USO * 60) {
                $this->autenticacao->sair($request, 'sessao_expirada');

                return redirect()->route('login')
                    ->with('aviso', 'Sua sessão terminou porque ficou mais de 30 minutos sem uso. Entre de novo.');
            }
        }

        if ($user !== null) {
            $request->session()->put(Autenticacao::SESSAO_ULTIMA_ATIVIDADE, now()->getTimestamp());
        }

        return $next($request);
    }
}
