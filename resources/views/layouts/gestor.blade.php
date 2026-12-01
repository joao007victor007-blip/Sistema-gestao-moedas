{{--
    Layout do Gestor Moedas (painel administrativo).
    Uso: <x-layouts::gestor titulo="Dashboard" ativo="dashboard"> ... </x-layouts::gestor>
    Os links das telas ficam vazios (#) até cada etapa criar a sua rota.
--}}
@props(['titulo' => null, 'ativo' => null])

@php
$telas = [
    'dashboard' => 'Dashboard',
    'colaboradores' => 'Colaboradores',
    'importacao' => 'Importação',
    'cargos-setores' => 'Cargos e setores',
    'valores' => 'Valores',
    'movimentacoes' => 'Movimentações',
    'saldos' => 'Saldos',
    'resgates' => 'Resgates',
    'loja' => 'Loja',
    'fornecedores' => 'Fornecedores',
    'parceiros' => 'Parceiros',
    'orcamento' => 'Orçamento',
    'auditoria' => 'Auditoria',
];
$nomeUsuario = auth()->user()?->nome ?? '';
// Link de cada tela: a rota "gestor.<chave>" (ou "gestor.<chave>.index"), quando já existe.
$linkDa = function (string $chave): string {
    foreach (["gestor.{$chave}", "gestor.{$chave}.index"] as $rota) {
        if (\Illuminate\Support\Facades\Route::has($rota)) {
            return route($rota);
        }
    }
    return '#';
};
@endphp

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">

    <title>{{ $titulo ? $titulo.' · ' : '' }}Gestor Moedas</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="font-sans text-zinc-900 antialiased bg-zinc-100">
    <div class="min-h-screen lg:flex">

        {{-- Menu lateral (computador) --}}
        <aside class="hidden lg:flex lg:w-64 lg:shrink-0 lg:flex-col bg-marca text-white">
            <div class="px-6 py-6 border-b border-white/10">
                <img src="{{ asset('images/logo-branco.svg') }}" alt="Construtora Horizonte" class="h-10 w-auto">
                <p class="mt-2 text-sm font-semibold tracking-wide text-zinc-300">Gestor Moedas</p>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 py-4" aria-label="Telas do Gestor Moedas">
                <ul class="space-y-1">
                    @foreach ($telas as $chave => $rotulo)
                        <li>
                            <a href="{{ $linkDa($chave) }}"
                               @class([
                                   'flex items-center min-h-10 rounded-md px-3 py-2 text-sm font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400',
                                   'bg-white/15 text-white' => $ativo === $chave,
                                   'text-zinc-300 hover:bg-white/10 hover:text-white' => $ativo !== $chave,
                               ])
                               @if ($ativo === $chave) aria-current="page" @endif>
                                {{ $rotulo }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <div class="border-t border-white/10 px-4 py-4 space-y-3">
                <p class="truncate text-sm text-zinc-300" title="{{ $nomeUsuario }}">{{ $nomeUsuario }}</p>
                <a href="{{ route('inicio') }}"
                   class="flex items-center justify-center min-h-10 w-full rounded-md bg-white px-3 py-2 text-sm font-semibold text-marca hover:bg-zinc-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400">
                    Meu painel
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"
                            class="flex items-center justify-center min-h-10 w-full rounded-md border border-white/30 px-3 py-2 text-sm font-semibold text-white hover:bg-white/10 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400">
                        Sair
                    </button>
                </form>
            </div>
        </aside>

        {{-- Barra do topo e menu (celular e tablet). <details> funciona sem JavaScript. --}}
        <header class="lg:hidden bg-marca text-white">
            <details class="group">
                <summary class="flex items-center justify-between px-4 h-16 cursor-pointer">
                    <span class="flex items-center gap-3">
                        <img src="{{ asset('images/logo-branco.svg') }}" alt="Construtora Horizonte" class="h-8 w-auto">
                        <span class="text-sm font-semibold text-zinc-300">Gestor Moedas</span>
                    </span>
                    <span class="flex items-center gap-2 min-h-12 px-3 rounded-md text-sm font-semibold hover:bg-white/10">
                        <x-icone nome="menu" />
                        <span class="group-open:hidden">Menu</span>
                        <span class="hidden group-open:inline">Fechar</span>
                    </span>
                </summary>

                <nav class="border-t border-white/10 px-3 pb-4" aria-label="Telas do Gestor Moedas">
                    <ul class="grid grid-cols-1 sm:grid-cols-2 gap-1 pt-3">
                        @foreach ($telas as $chave => $rotulo)
                            <li>
                                <a href="{{ $linkDa($chave) }}"
                                   @class([
                                       'flex items-center min-h-12 rounded-md px-3 text-base font-medium',
                                       'bg-white/15 text-white' => $ativo === $chave,
                                       'text-zinc-200 hover:bg-white/10' => $ativo !== $chave,
                                   ])
                                   @if ($ativo === $chave) aria-current="page" @endif>
                                    {{ $rotulo }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-4 border-t border-white/10 pt-4 space-y-3">
                        <p class="px-3 text-sm text-zinc-300">{{ $nomeUsuario }}</p>
                        <div class="grid grid-cols-2 gap-3">
                            <a href="{{ route('inicio') }}"
                               class="flex items-center justify-center min-h-12 rounded-md bg-white text-base font-semibold text-marca hover:bg-zinc-200">
                                Meu painel
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit"
                                        class="flex items-center justify-center min-h-12 w-full rounded-md border border-white/30 text-base font-semibold text-white hover:bg-white/10 cursor-pointer">
                                    Sair
                                </button>
                            </form>
                        </div>
                    </div>
                </nav>
            </details>
        </header>

        {{-- Conteúdo da tela --}}
        <main class="flex-1 min-w-0">
            @if ($titulo)
                <div class="bg-white border-b border-zinc-200">
                    <h1 class="px-4 sm:px-6 lg:px-8 py-5 text-xl font-semibold text-zinc-900">{{ $titulo }}</h1>
                </div>
            @endif

            <div class="px-4 sm:px-6 lg:px-8 py-6">
                @if (session('aviso'))
                    <div class="mb-5 rounded-md border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-900" role="status">
                        {{ session('aviso') }}
                    </div>
                @endif

                {{ $slot }}
            </div>
        </main>
    </div>

    {{-- Livewire e Alpine.js, com o nonce do CSP. --}}
    @livewireScripts
</body>
</html>
