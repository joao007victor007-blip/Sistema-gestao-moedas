@php use App\Support\TextoColaborador as T; @endphp
<div class="space-y-6">
    {{-- Saldo --}}
    <section class="rounded-2xl bg-marca p-6 text-white shadow-sm">
        <p class="text-lg">Olá, {{ $user->primeiro_nome }}!</p>
        @if ($resumo->atual >= 0)
            <p class="mt-2 text-base text-zinc-300">Você tem</p>
            <p class="text-5xl font-bold leading-tight">{{ $resumo->atual }} <span class="text-2xl font-semibold">{{ $resumo->atual === 1 ? 'moeda' : 'moedas' }}</span></p>
        @else
            <p class="mt-2 text-3xl font-bold">Seu saldo está negativo em {{ T::moedas(abs($resumo->atual)) }}</p>
            <p class="mt-1 text-base text-zinc-300">Quando você ganhar moedas, elas primeiro cobrem esse valor.</p>
        @endif

        @if ($resumo->reservado > 0)
            <dl class="mt-4 grid gap-2 rounded-xl bg-white/10 p-4 text-base">
                <div class="flex justify-between gap-4"><dt>Separado para seu pedido</dt><dd class="font-bold">{{ $resumo->reservado }}</dd></div>
                <div class="flex justify-between gap-4"><dt>Disponível para trocar</dt><dd class="font-bold">{{ $resumo->disponivel() }}</dd></div>
            </dl>
        @endif

        <a href="{{ route('loja') }}" class="mt-5 flex min-h-12 items-center justify-center gap-2 rounded-xl bg-white px-6 text-lg font-bold text-marca hover:bg-zinc-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300">
            <x-icone nome="loja" /> <span>Ver a loja</span>
        </a>
    </section>

    {{-- Avisos novos --}}
    @if ($avisosNovos->isNotEmpty())
        <section class="rounded-2xl border-2 border-amber-300 bg-amber-50 p-5">
            <h2 class="flex items-center gap-2 text-xl font-bold text-amber-900"><x-icone nome="sino" /> Avisos novos</h2>
            <ul class="mt-3 space-y-2">
                @foreach ($avisosNovos as $aviso)
                    <li wire:key="aviso-{{ $aviso->id }}" class="text-zinc-900">• {{ $aviso->texto }}</li>
                @endforeach
            </ul>
            <a href="{{ route('avisos') }}" class="mt-3 inline-flex min-h-12 items-center font-semibold text-amber-900 underline">Ver todos os avisos</a>
        </section>
    @endif

    {{-- Nossos parceiros (só informativo): os 3 mais recentes --}}
    @if ($parceiros->isNotEmpty())
        <section class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm">
            <h2 class="text-xl font-bold text-marca">Nossos parceiros</h2>
            <ul class="mt-3 divide-y divide-zinc-200">
                @foreach ($parceiros as $p)
                    <li wire:key="parc-{{ $p->id }}">
                        <a href="{{ route('parceiros') }}#parceiro-{{ $p->id }}" class="flex min-h-16 items-center gap-4 py-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xl font-bold text-marca" aria-hidden="true">
                                {{ mb_strtoupper(mb_substr($p->nome, 0, 1)) }}
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold text-zinc-900">{{ $p->nome }}</span>
                                <span class="block text-base text-zinc-600">{{ $p->beneficio }}</span>
                            </span>
                            <span aria-hidden="true" class="text-2xl text-zinc-400">›</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('parceiros') }}" class="mt-3 flex min-h-12 w-full items-center justify-center rounded-xl border-2 border-zinc-300 font-semibold text-zinc-800 hover:bg-zinc-50">
                Ver todos os parceiros{{ $totalParceiros > $parceiros->count() ? ' ('.$totalParceiros.')' : '' }}
            </a>
        </section>
    @endif

    {{-- Extrato --}}
    <section class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm">
        <h2 class="text-xl font-bold text-marca">Suas moedas</h2>

        {{-- Filtros: duas caixas de seleção lado a lado (abrem a lista do próprio celular) --}}
        <div class="mt-4 grid grid-cols-2 gap-3">
            <div>
                <label for="periodo" class="block text-base font-medium text-zinc-700">Período</label>
                <select id="periodo" wire:model.live="periodo" class="mt-1 block min-h-12 w-full rounded-xl border-2 border-zinc-300 bg-white text-base font-semibold text-zinc-900 focus:border-marca focus:ring-marca">
                    @foreach ($periodos as $valor => $rotulo)
                        <option value="{{ $valor }}">{{ $rotulo }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="tipo" class="block text-base font-medium text-zinc-700">Mostrar</label>
                <select id="tipo" wire:model.live="tipo" class="mt-1 block min-h-12 w-full rounded-xl border-2 border-zinc-300 bg-white text-base font-semibold text-zinc-900 focus:border-marca focus:ring-marca">
                    @foreach ($tipos as $valor => $rotulo)
                        <option value="{{ $valor }}">{{ $rotulo }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <p class="mt-3 rounded-xl bg-zinc-50 px-4 py-2 text-base text-zinc-700">
            Neste período:
            <strong class="text-entrada">{{ T::valor($entradasPeriodo) }}</strong>
            <span aria-hidden="true">·</span>
            <strong class="text-saida">−{{ $saidasPeriodo }}</strong>
        </p>

        <ul class="mt-4 divide-y divide-zinc-200">
            @forelse ($extrato as $m)
                <li wire:key="mov-{{ $m->id }}" class="flex items-center gap-4 py-4">
                    <span @class(['flex h-12 w-12 shrink-0 items-center justify-center rounded-full text-2xl font-bold', 'bg-green-100 text-entrada' => $m->valor > 0, 'bg-red-100 text-saida' => $m->valor < 0])
                          aria-hidden="true">{{ $m->valor > 0 ? '+' : '−' }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-zinc-900">{{ T::descricao($m) }}</p>
                        <p class="text-base text-zinc-600">{{ $m->created_at->format('d/m/Y') }}</p>
                    </div>
                    <span @class(['shrink-0 text-xl font-bold', 'text-entrada' => $m->valor > 0, 'text-saida' => $m->valor < 0])>
                        <span class="sr-only">{{ $m->valor > 0 ? 'Você ganhou' : 'Foi descontado' }}</span>
                        {{ T::valor($m->valor) }}
                    </span>
                </li>
            @empty
                <li class="py-6 text-center text-zinc-600">Nada por aqui neste período.</li>
            @endforelse
        </ul>

        @if ($temMais)
            <button type="button" wire:click="verMais" class="mt-2 flex min-h-12 w-full items-center justify-center rounded-xl border-2 border-zinc-300 font-semibold text-zinc-800 hover:bg-zinc-50 cursor-pointer">Ver mais</button>
        @endif
    </section>
</div>
