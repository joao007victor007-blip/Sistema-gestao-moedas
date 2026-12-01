@php use App\Support\Dinheiro; @endphp
<div class="space-y-6" wire:poll.60s>
    @if (session('aviso'))
        <div class="rounded-md border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-900" role="status">{{ session('aviso') }}</div>
    @endif

    @if ($alertaStatus)
        <a href="{{ route('gestor.auditoria.status') }}" class="block rounded-md border-2 border-red-400 bg-red-50 px-4 py-3 text-sm font-semibold text-red-900">
            ✗ Alguma rotina automática está atrasada (Cron, créditos ou backup). Ver o status do sistema.
        </a>
    @endif

    {{-- Resgates em processo --}}
    <section>
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-600">Resgates em processo</h2>
        <div class="grid gap-4 sm:grid-cols-3">
            @foreach ([['Pendentes', $pendentes, 'Cabem no orçamento'], ['Aguardando orçamento', $aguardando, 'Não cabem no disponível do mês'], ['Em entrega', $emEntrega, 'Aprovados']] as [$rotulo, $numero, $dica])
                <a href="{{ route('gestor.resgates') }}" class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm hover:border-zinc-400">
                    <p class="text-sm text-zinc-600">{{ $rotulo }}</p>
                    <p class="mt-1 text-3xl font-bold text-zinc-900">{{ $numero }}</p>
                    <p class="text-xs text-zinc-500">{{ $dica }}</p>
                </a>
            @endforeach
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Orçamento do mês --}}
        <section class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm lg:col-span-2">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-600">Orçamento de {{ $mesAtual }}</h2>
            <dl class="mt-3 grid grid-cols-3 gap-3">
                <div><dt class="text-xs text-zinc-500">Total</dt><dd class="text-xl font-bold text-zinc-900">{{ Dinheiro::formatar($orcamento['valor']) }}</dd></div>
                <div><dt class="text-xs text-zinc-500">Usado</dt><dd class="text-xl font-bold text-zinc-900">{{ Dinheiro::formatar($orcamento['usado']) }}</dd></div>
                <div><dt class="text-xs text-zinc-500">Disponível</dt><dd class="text-xl font-bold text-green-800">{{ Dinheiro::formatar($orcamento['disponivel']) }}</dd></div>
            </dl>
            <div class="mt-4 h-3 w-full overflow-hidden rounded bg-zinc-200" role="progressbar" aria-valuenow="{{ $orcamento['percentual'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Orçamento usado">
                <div class="h-3 bg-marca" style="width: {{ $orcamento['percentual'] }}%"></div>
            </div>
            <p class="mt-1 text-xs text-zinc-500">{{ $orcamento['percentual'] }}% usado</p>
            @if ($orcamento['valor'] === 0)
                <p class="mt-2 text-sm text-amber-800">Sem orçamento cadastrado para este mês: nenhum pedido pode ser aprovado. <a href="{{ route('gestor.orcamento') }}" class="font-semibold underline">Cadastrar</a></p>
            @endif
        </section>

        {{-- Colaboradores --}}
        <a href="{{ route('gestor.colaboradores.index') }}" class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm hover:border-zinc-400">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-600">Colaboradores ativos</h2>
            <p class="mt-2 text-4xl font-bold text-zinc-900">{{ $ativos }}</p>
            <p class="mt-1 text-xs text-zinc-500">{{ $inativos }} {{ $inativos === 1 ? 'inativo' : 'inativos' }}</p>
        </a>
    </div>

    {{-- Aniversariantes --}}
    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-600">Aniversariantes de {{ $mesAtual }}</h2>
            <ul class="mt-3 divide-y divide-zinc-100 text-sm">
                @forelse ($aniversariantes as $a)
                    <li wire:key="aniv-{{ $a['user']->id }}" class="flex justify-between py-2">
                        <span class="text-zinc-900">{{ $a['user']->nome }} <span class="text-xs text-zinc-500">· {{ $a['user']->setor?->nome }}</span></span>
                        <span class="font-semibold text-zinc-700">dia {{ $a['dia'] }}</span>
                    </li>
                @empty
                    <li class="py-2 text-zinc-500">Ninguém faz aniversário neste mês.</li>
                @endforelse
            </ul>
        </section>
        <section class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-600">Tempo de empresa em {{ $mesAtual }}</h2>
            <ul class="mt-3 divide-y divide-zinc-100 text-sm">
                @forelse ($tempoDeEmpresa as $t)
                    <li wire:key="tempo-{{ $t['user']->id }}" class="flex justify-between py-2">
                        <span class="text-zinc-900">{{ $t['user']->nome }} <span class="text-xs text-zinc-500">· {{ $t['anos'] }} {{ $t['anos'] === 1 ? 'ano' : 'anos' }}</span></span>
                        <span class="font-semibold text-zinc-700">dia {{ $t['dia'] }}</span>
                    </li>
                @empty
                    <li class="py-2 text-zinc-500">Ninguém completa ano de empresa neste mês.</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
