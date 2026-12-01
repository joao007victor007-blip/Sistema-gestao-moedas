@php use App\Support\TextoColaborador as T; @endphp
<div class="space-y-5">
    <a href="{{ route('pedidos') }}" class="inline-flex min-h-12 items-center gap-2 font-semibold text-zinc-700 hover:underline">‹ Meus pedidos</a>

    @if ($aviso)
        <div class="rounded-xl border-2 border-green-300 bg-green-50 px-4 py-3 text-lg font-semibold text-green-900" role="status">{{ $aviso }}</div>
    @endif
    @if ($erro)
        <div class="rounded-xl border-2 border-red-300 bg-red-50 px-4 py-3 text-red-900" role="alert">{{ $erro }}</div>
    @endif

    <section class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm">
        <div class="flex items-center gap-4 p-5">
            @if ($pedido->produto->url_foto)
                <img src="{{ $pedido->produto->url_foto }}" alt="" class="h-24 w-24 shrink-0 rounded-xl object-cover">
            @endif
            <div>
                <h2 class="text-2xl font-bold text-marca">{{ $pedido->produto->nome }}</h2>
                <p class="text-base text-zinc-600">{{ T::moedas($pedido->preco_moedas) }} · pedido em {{ $pedido->solicitado_em->format('d/m/Y') }}</p>
                <span class="mt-2 inline-block rounded-lg px-3 py-1 text-base font-semibold {{ T::corDoPedido($pedido) }}">{{ T::situacaoDoPedido($pedido) }}</span>
            </div>
        </div>

        @if ($pedido->status === 'reprovado' && $pedido->motivo_reprovacao)
            <div class="border-t border-zinc-200 bg-red-50 p-5">
                <p class="font-semibold text-red-900">Por que não foi aprovado:</p>
                <p class="mt-1 text-zinc-900">{{ $pedido->motivo_reprovacao }}</p>
                <p class="mt-2 text-base text-zinc-700">As moedas separadas voltaram para você.</p>
            </div>
        @endif

        @if ($pedido->status === 'cancelado')
            <div class="border-t border-zinc-200 bg-zinc-50 p-5 text-zinc-800">
                Este pedido foi cancelado em {{ $pedido->cancelado_em?->format('d/m/Y') }}.
                @if ($pedido->aprovado_em && $pedido->motivo_cancelamento && $pedido->motivo_cancelamento !== 'Desligamento')
                    <p class="mt-1">Motivo: {{ $pedido->motivo_cancelamento }}</p>
                @endif
                @if ($pedido->aprovado_em)
                    <p class="mt-1">As moedas voltaram para você.</p>
                @endif
            </div>
        @endif
    </section>

    {{-- Linha do tempo --}}
    <section class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm">
        <h3 class="text-xl font-bold text-marca">Andamento</h3>
        <ol class="mt-4 space-y-0">
            <li class="relative flex gap-4 pb-6">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-green-600 text-lg font-bold text-white" aria-hidden="true">✓</span>
                <div>
                    <p class="font-semibold text-zinc-900">Pedido enviado</p>
                    <p class="text-base text-zinc-600">{{ $pedido->solicitado_em->format('d/m/Y H:i') }}</p>
                </div>
            </li>

            @if ($pedido->status === 'pendente')
                <li class="relative flex gap-4 pb-2">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border-4 border-amber-400 bg-white" aria-hidden="true"></span>
                    <div>
                        <p class="font-semibold text-zinc-900">Esperando o RH <span class="sr-only">(etapa atual)</span></p>
                        <p class="text-base text-zinc-600">As moedas ficam separadas até o RH responder.</p>
                    </div>
                </li>
            @elseif ($pedido->aprovado_em)
                {{-- Decisão do RH (01/12/2026): o colaborador não vê as etapas do fornecedor, só a situação. --}}
                <li class="relative flex gap-4 pb-6">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-green-600 text-lg font-bold text-white" aria-hidden="true">✓</span>
                    <div>
                        <p class="font-semibold text-zinc-900">Aprovado pelo RH</p>
                        <p class="text-base text-zinc-600">{{ $pedido->aprovado_em->format('d/m/Y H:i') }}</p>
                        @if ($pedido->status === 'aprovado' && ! $pedido->foiEntregueAoColaborador())
                            <p class="text-base text-zinc-600">O RH está providenciando o seu pedido.</p>
                        @endif
                    </div>
                </li>
                @if ($pedido->foiEntregueAoColaborador())
                    <li class="relative flex gap-4 pb-2">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-green-600 text-lg font-bold text-white" aria-hidden="true">✓</span>
                        <div>
                            <p class="font-semibold text-zinc-900">Entregue</p>
                            <p class="text-base text-zinc-600">{{ $pedido->entregue_em->format('d/m/Y') }}</p>
                        </div>
                    </li>
                @endif
            @elseif ($pedido->status === 'reprovado')
                <li class="relative flex gap-4 pb-2">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-red-600 text-lg font-bold text-white" aria-hidden="true">✗</span>
                    <div>
                        <p class="font-semibold text-zinc-900">Não aprovado pelo RH</p>
                        <p class="text-base text-zinc-600">{{ $pedido->reprovado_em?->format('d/m/Y H:i') }}</p>
                    </div>
                </li>
            @endif
        </ol>
    </section>

    {{-- Comentários do RH (só os visíveis) --}}
    @if ($pedido->comentarios->isNotEmpty())
        <section class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm">
            <h3 class="text-xl font-bold text-marca">Recados do RH</h3>
            <ul class="mt-3 space-y-3">
                @foreach ($pedido->comentarios as $c)
                    <li wire:key="com-{{ $c->id }}" class="rounded-xl bg-zinc-50 p-4">
                        <p class="text-zinc-900">{{ $c->texto }}</p>
                        <p class="mt-1 text-base text-zinc-600">{{ $c->created_at->format('d/m/Y H:i') }}</p>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($pedido->status === 'pendente')
        <button type="button" wire:click="cancelar" wire:confirm="Cancelar este pedido? As moedas separadas voltam para você."
                class="flex min-h-14 w-full items-center justify-center rounded-xl border-2 border-red-400 bg-white text-lg font-bold text-red-800 hover:bg-red-50 cursor-pointer">
            Cancelar pedido
        </button>
    @endif
</div>
