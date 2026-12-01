<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Autenticacao;
use App\Services\Senhas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Primeiro acesso do admin pelo link do e-mail (S-20, S-21).
 */
class PrimeiraSenhaController extends Controller
{
    public function __construct(private readonly Senhas $senhas) {}

    public function mostrar(string $token): View|Response
    {
        $link = $this->senhas->linkValido($token);

        if ($link === null) {
            return response()->view('auth.link-invalido', status: 410);
        }

        return view('auth.criar-senha', ['token' => $token, 'user' => $link->user]);
    }

    public function salvar(Request $request, string $token): RedirectResponse|Response
    {
        $link = $this->senhas->linkValido($token);

        if ($link === null) {
            return response()->view('auth.link-invalido', status: 410);
        }

        $dados = $request->validate([
            'password' => Senhas::regrasSenhaAdmin($link->user),
        ], [], ['password' => 'senha']);

        $user = $this->senhas->definirPrimeiraSenha($link, $dados['password']);

        // T-113: com a senha criada, já entra no Gestor Moedas.
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(Autenticacao::SESSAO_ULTIMA_ATIVIDADE, now()->getTimestamp());

        return redirect()->route('gestor.dashboard')->with('aviso', 'Senha criada. Bem-vindo ao Gestor Moedas!');
    }
}
