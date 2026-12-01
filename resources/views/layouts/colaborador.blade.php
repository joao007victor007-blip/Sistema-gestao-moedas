{{--
    Layout do Moedas Horizonte (painel do colaborador). Pensado primeiro para celular.
    Uso: <x-layouts::colaborador titulo="Início" ativo="inicio"> ... </x-layouts::colaborador>
    Regras: letra base de 18 px no celular, botões com no mínimo 48 px de altura,
    ícone sempre junto do texto, contraste alto, linguagem simples.
--}}
@props(['titulo' => null, 'ativo' => null])

@php
// Sem login (tela de entrar, criar senha): só a logo, sem menus.
$usuario = auth()->user();
$menu = [
    'inicio' => ['rotulo' => 'Início', 'icone' => 'inicio', 'link' => route('inicio')],
    'loja' => ['rotulo' => 'Loja', 'icone' => 'loja', 'link' => route('loja')],
    'pedidos' => ['rotulo' => 'Meus pedidos', 'icone' => 'pedidos', 'link' => route('pedidos')],
];
// Contador do sino (calculado depois do conteúdo da página: abrir Avisos já zera).
$avisosNaoLidos = $usuario ? app(\App\Services\Avisos::class)->naoLidos($usuario) : 0;
@endphp

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#18181b">

    <title>{{ $titulo ? $titulo.' · ' : '' }}Moedas Horizonte</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="font-sans text-lg md:text-base text-zinc-900 antialiased bg-zinc-100">
    <div class="min-h-screen flex flex-col">

        {{-- Cabeçalho: logo, menu (computador), sino e Minha conta --}}
        <header class="sticky top-0 z-20 bg-white border-b border-zinc-200">
            <div class="mx-auto max-w-5xl flex items-center justify-between gap-4 px-4 h-16 md:h-20">
                <a href="{{ $usuario ? route('inicio') : route('login') }}" class="flex items-center gap-3 min-h-12">
                    <img src="{{ asset('images/logo.svg') }}" alt="Construtora Horizonte" class="h-8 md:h-10 w-auto">
                    <span @class(['font-bold text-marca', 'hidden sm:inline' => $usuario])>Moedas Horizonte</span>
                </a>

                @if ($usuario)
                {{-- Menu no topo (computador) --}}
                <nav class="hidden md:flex items-center gap-2" aria-label="Menu principal">
                    @foreach ($menu as $chave => $item)
                        <a href="{{ $item['link'] }}"
                           @class([
                               'flex items-center gap-2 min-h-12 px-4 rounded-lg font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
                               'bg-marca text-white' => $ativo === $chave,
                               'text-zinc-700 hover:bg-zinc-100' => $ativo !== $chave,
                           ])
                           @if ($ativo === $chave) aria-current="page" @endif>
                            <x-icone :nome="$item['icone']" />
                            <span>{{ $item['rotulo'] }}</span>
                        </a>
                    @endforeach
                </nav>

                <div class="flex items-center gap-1">
                    @if ($usuario->isAdmin())
                        <a href="{{ route('gestor.dashboard') }}" class="flex items-center gap-2 min-h-12 px-3 rounded-lg bg-marca text-white text-base font-semibold hover:bg-marca-claro focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                            Gestor Moedas
                        </a>
                    @endif
                    <a href="{{ route('avisos') }}"
                       @if ($ativo === 'avisos') aria-current="page" @endif
                       @class([
                           'relative flex items-center gap-2 min-h-12 min-w-12 justify-center px-2 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
                           'bg-zinc-100 text-marca' => $ativo === 'avisos',
                           'text-zinc-700 hover:bg-zinc-100' => $ativo !== 'avisos',
                       ])>
                        <x-icone nome="sino" class="h-7 w-7" />
                        <span class="sr-only md:not-sr-only md:font-semibold">Avisos</span>
                        @if ($avisosNaoLidos > 0)
                            <span class="absolute top-1 left-7 min-w-6 h-6 px-1 rounded-full bg-saida text-white text-sm font-bold flex items-center justify-center">
                                {{ $avisosNaoLidos > 9 ? '9+' : $avisosNaoLidos }}
                            </span>
                            <span class="sr-only">{{ $avisosNaoLidos }} avisos novos</span>
                        @endif
                    </a>
                    <a href="{{ route('minha-conta') }}"
                       @if ($ativo === 'conta') aria-current="page" @endif
                       @class([
                           'flex items-center gap-2 min-h-12 min-w-12 justify-center px-2 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
                           'bg-zinc-100 text-marca' => $ativo === 'conta',
                           'text-zinc-700 hover:bg-zinc-100' => $ativo !== 'conta',
                       ])>
                        <x-icone nome="conta" class="h-7 w-7" />
                        <span class="sr-only md:not-sr-only md:font-semibold">Minha conta</span>
                    </a>
                </div>
                @endif
            </div>
        </header>

        {{-- Conteúdo. No celular, espaço embaixo para o menu fixo não cobrir nada. --}}
        <main @class(['flex-1 w-full mx-auto max-w-5xl px-4 py-6 md:pb-10', 'pb-32' => $usuario])>
            @if ($titulo)
                <h1 class="mb-5 text-2xl font-bold text-marca">{{ $titulo }}</h1>
            @endif

            @if (session('aviso'))
                <div class="mb-5 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-green-900" role="status">
                    {{ session('aviso') }}
                </div>
            @endif

            {{ $slot }}
        </main>

        <footer class="hidden md:block border-t border-zinc-200 bg-white">
            <p class="mx-auto max-w-5xl px-4 py-5 text-center text-sm text-zinc-500">© {{ date('Y') }} Construtora Horizonte · Moedas Horizonte · Dúvidas: fale com o RH</p>
        </footer>

        {{-- Menu fixo no rodapé (celular) --}}
        @if ($usuario)
        <nav class="md:hidden fixed inset-x-0 bottom-0 z-20 bg-white border-t border-zinc-300 pb-[env(safe-area-inset-bottom)]" aria-label="Menu principal">
            <ul class="grid grid-cols-3">
                @foreach ($menu as $chave => $item)
                    <li>
                        <a href="{{ $item['link'] }}"
                           @class([
                               'flex flex-col items-center justify-center gap-1 min-h-16 px-1 text-base font-semibold leading-tight text-center focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-indigo-500',
                               'text-marca bg-zinc-100 border-t-4 border-marca' => $ativo === $chave,
                               'text-zinc-600 border-t-4 border-transparent' => $ativo !== $chave,
                           ])
                           @if ($ativo === $chave) aria-current="page" @endif>
                            <x-icone :nome="$item['icone']" class="h-7 w-7" />
                            <span>{{ $item['rotulo'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
        @endif
    </div>

    {{-- Livewire e Alpine.js, com o nonce do CSP. --}}
    @livewireScripts
</body>
</html>
