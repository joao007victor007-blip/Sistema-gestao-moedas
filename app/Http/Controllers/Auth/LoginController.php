<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Autenticacao;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tela de login única (colaborador e admin). As regras ficam no serviço Autenticacao.
 */
class LoginController extends Controller
{
    public function __construct(private readonly Autenticacao $autenticacao) {}

    public function mostrar(): View
    {
        return view('auth.login');
    }

    public function entrar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'cpf' => ['required', 'string', 'max:20'],
            'senha' => ['required', 'string', 'max:200'],
        ], [
            'cpf.required' => 'Digite o seu CPF.',
            'senha.required' => 'Digite a sua senha.',
        ]);

        $user = $this->autenticacao->entrar(
            $dados['cpf'],
            $dados['senha'],
            $request->boolean('manter_conectado'),
            $request,
        );

        return redirect()->to($this->autenticacao->destinoApos($user));
    }

    public function sair(Request $request): RedirectResponse
    {
        $this->autenticacao->sair($request);

        return redirect()->route('login')->with('aviso', 'Você saiu. Até logo!');
    }
}
