<?php

use App\Http\Middleware\CabecalhosSeguranca;
use App\Http\Middleware\ExpirarSessaoAdmin;
use App\Http\Middleware\GarantirAdmin;
use App\Http\Middleware\GarantirAtivo;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // S-10 / S-11: cabeçalhos de segurança em todas as respostas,
        // inclusive nas páginas de erro.
        $middleware->append(CabecalhosSeguranca::class);

        // S-24 / S-25 / S-28
        $middleware->alias([
            'ativo' => GarantirAtivo::class,
            'admin' => GarantirAdmin::class,
            'sessao.admin' => ExpirarSessaoAdmin::class,
        ]);

        // Quem não está logado vai para o login; quem já está logado e abre o
        // login vai para o seu painel.
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(
            fn (Request $request) => $request->user()?->isAdmin() ? route('gestor.dashboard') : route('inicio')
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
