<?php

namespace App\Http\Controllers;

use App\Services\Senhas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Minha conta": ver os próprios dados (sem editar, S-55) e trocar a senha (S-26).
 */
class MinhaContaController extends Controller
{
    public function __construct(private readonly Senhas $senhas) {}

    public function mostrar(Request $request): View
    {
        return view('minha-conta', ['user' => $request->user()->load('cargo', 'setor')]);
    }

    public function trocarSenha(Request $request): RedirectResponse
    {
        $user = $request->user();

        $dados = $request->validateWithBag('senha', [
            'senha_atual' => ['required', 'string', 'current_password'],
            'password' => Senhas::regrasNovaSenha($user),
        ], [
            'senha_atual.current_password' => 'A senha atual está incorreta.',
        ], [
            'senha_atual' => 'senha atual',
            'password' => 'nova senha',
        ]);

        $this->senhas->trocar($user, $dados['password'], $request);

        return redirect()->route('minha-conta')->with('aviso', 'Pronto! Sua senha foi trocada.');
    }
}
