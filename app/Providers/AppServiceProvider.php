<?php

namespace App\Providers;

use App\Http\Middleware\ExpirarSessaoAdmin;
use App\Http\Middleware\GarantirAdmin;
use App\Http\Middleware\GarantirAtivo;
use App\Models\User;
use App\Support\TravaBancoTeste;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // S-04: os testes só rodam em banco terminado em "_testing".
        if ($this->app->runningUnitTests()) {
            $conexao = config('database.default');
            TravaBancoTeste::garantir(config("database.connections.{$conexao}.database"));
        }

        // Layouts usados como componentes: <x-layouts::gestor> e <x-layouts::colaborador>.
        Blade::anonymousComponentPath(resource_path('views/layouts'), 'layouts');

        // S-29: permissão conferida no servidor em toda ação do Gestor Moedas.
        Gate::define('admin', fn (User $user) => $user->isAdmin() && $user->estaAtivo());

        // S-24 / S-25 / S-28: as atualizações do Livewire (/livewire/update)
        // passam pelos mesmos middlewares da página onde o componente está.
        Livewire::addPersistentMiddleware([
            GarantirAtivo::class,
            GarantirAdmin::class,
            ExpirarSessaoAdmin::class,
        ]);
    }
}
