@php use App\Support\TextoColaborador as T; @endphp
<div class="space-y-5">
    <p class="rounded-xl bg-white px-4 py-3 text-lg shadow-sm border border-zinc-200">
        Disponível para trocar: <strong class="text-moeda">{{ T::moedas($resumo->disponivel()) }}</strong>
    </p>

    @if ($erro)
        <div class="rounded-xl border-2 border-red-300 bg-red-50 px-4 py-3 text-red-900" role="alert">{{ $erro }}</div>
    @endif

    @if ($passo === 'lista' || ! $produto)
        @if ($produtos->isEmpty())
            <p class="rounded-2xl border border-zinc-200 bg-white p-8 text-center text-zinc-600">A loja ainda não tem produtos. Volte em breve!</p>
        @endif
        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($produtos as $p)
                @php $motivo = $motivos[$p->id] ?? null; @endphp
                <li wire:key="prod-{{ $p->id }}">
                    <button type="button" wire:click="ver({{ $p->id }})"
                            @class(['flex h-full w-full flex-col overflow-hidden rounded-2xl border bg-white text-left shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 cursor-pointer', 'border-zinc-200' => ! $motivo, 'border-zinc-200 opacity-60' => $motivo])>
                        @if ($p->url_foto)
                            <img src="{{ $p->url_foto }}" alt="" class="aspect-[4/3] w-full object-cover" loading="lazy">
                        @else
                            <div class="flex aspect-[4/3] w-full items-center justify-center bg-zinc-100 text-zinc-400"><x-icone nome="loja" class="h-12 w-12" /></div>
                        @endif
                        <div class="flex flex-1 flex-col gap-1 p-4">
                            <span class="text-lg font-bold text-zinc-900">{{ $p->nome }}</span>
                            <span class="flex items-center gap-1 text-xl font-bold text-moeda"><x-icone nome="moeda" /> {{ T::moedas($p->valor_moedas) }}</span>
                            @if ($motivo)
                                <span class="mt-1 rounded-lg bg-zinc-100 px-3 py-2 text-base font-semibold text-zinc-800">{{ rtrim($motivo, '.') }}</span>
                            @endif
                        </div>
                    </button>
                </li>
            @endforeach
        </ul>
    @else
        <section class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm">
            @if ($produto->url_foto)
                <img src="{{ $produto->url_foto }}" alt="Foto de {{ $produto->nome }}" class="max-h-96 w-full object-cover">
            @endif
            <div class="space-y-4 p-5">
                <h2 class="text-2xl font-bold text-marca">{{ $produto->nome }}</h2>
                @if ($produto->descricao)
                    <p class="text-zinc-700">{{ $produto->descricao }}</p>
                @endif
                <p class="flex items-center gap-2 text-2xl font-bold text-moeda"><x-icone nome="moeda" class="h-8 w-8" /> {{ T::moedas($produto->valor_moedas) }}</p>

                @if ($passo === 'detalhe')
                    @php $motivo = $motivos[$produto->id] ?? null; @endphp
                    @if ($motivo)
                        <p class="rounded-xl bg-zinc-100 px-4 py-3 text-lg font-semibold text-zinc-800">{{ rtrim($motivo, '.') }}</p>
                    @else
                        <button type="button" wire:click="querTrocar" class="flex min-h-14 w-full items-center justify-center rounded-xl bg-marca px-6 text-xl font-bold text-white hover:bg-marca-claro cursor-pointer">Quero trocar</button>
                    @endif
                @else
                    {{-- Confirmação --}}
                    <div class="rounded-xl border-2 border-marca p-4 text-lg">
                        <p>Você tem <strong>{{ T::moedas($resumo->disponivel()) }}</strong> para trocar.</p>
                        <p class="mt-1">Depois do pedido, ficam <strong>{{ T::moedas($resumo->disponivel() - $produto->valor_moedas) }}</strong>.
                            As <strong>{{ $produto->valor_moedas }}</strong> do produto ficam separadas até o RH responder.</p>
                    </div>
                    <button type="button" wire:click="confirmar" wire:loading.attr="disabled" class="flex min-h-14 w-full items-center justify-center rounded-xl bg-green-700 px-6 text-xl font-bold text-white hover:bg-green-800 disabled:opacity-60 cursor-pointer">Confirmar pedido</button>
                @endif

                <button type="button" wire:click="voltar" class="flex min-h-12 w-full items-center justify-center rounded-xl border-2 border-zinc-300 text-lg font-semibold text-zinc-800 hover:bg-zinc-50 cursor-pointer">Voltar</button>
            </div>
        </section>
    @endif
</div>
