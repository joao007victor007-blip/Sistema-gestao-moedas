@php use App\Support\TextoColaborador as T; @endphp
<div class="space-y-4">
    @if ($aviso)
        <div class="rounded-xl border-2 border-green-300 bg-green-50 px-4 py-3 text-lg font-semibold text-green-900" role="status">{{ $aviso }}</div>
    @endif

    @forelse ($pedidos as $p)
        <a href="{{ route('pedidos.detalhe', $p) }}" wire:key="ped-{{ $p->id }}"
           class="flex items-center gap-4 rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm hover:border-zinc-400 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
            @if ($p->produto->url_foto)
                <img src="{{ $p->produto->url_foto }}" alt="" class="h-20 w-20 shrink-0 rounded-xl object-cover" loading="lazy">
            @else
                <div class="flex h-20 w-20 shrink-0 items-center justify-center rounded-xl bg-zinc-100 text-zinc-400"><x-icone nome="loja" class="h-10 w-10" /></div>
            @endif
            <div class="min-w-0 flex-1">
                <p class="text-lg font-bold text-zinc-900">{{ $p->produto->nome }}</p>
                <p class="text-base text-zinc-600">Pedido em {{ $p->solicitado_em->format('d/m/Y') }} · {{ T::moedas($p->preco_moedas) }}</p>
                <span class="mt-1 inline-block rounded-lg px-3 py-1 text-base font-semibold {{ T::corDoPedido($p) }}">{{ T::situacaoDoPedido($p) }}</span>
            </div>
            <span aria-hidden="true" class="text-2xl text-zinc-400">›</span>
        </a>
    @empty
        <div class="rounded-2xl border border-zinc-200 bg-white p-8 text-center">
            <p class="text-lg text-zinc-700">Você ainda não fez nenhum pedido.</p>
            <a href="{{ route('loja') }}" class="mt-4 inline-flex min-h-12 items-center gap-2 rounded-xl bg-marca px-6 text-lg font-bold text-white hover:bg-marca-claro">
                <x-icone nome="loja" /> Ver a loja
            </a>
        </div>
    @endforelse
</div>
