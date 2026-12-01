{{-- Card do kanban de resgates. --}}
@props(['resgate', 'posicao' => null, 'sugerido' => false, 'cabe' => null])

<button type="button" wire:click="abrir({{ $resgate->id }})" wire:key="card-{{ $resgate->id }}"
        class="block w-full rounded-md border border-zinc-200 bg-white p-3 text-left shadow-sm hover:border-zinc-400 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 cursor-pointer">
    <div class="flex items-start justify-between gap-2">
        <span class="font-semibold text-zinc-900">{{ $resgate->user->nome }}</span>
        @if ($sugerido)
            <span class="shrink-0 rounded bg-indigo-600 px-1.5 py-0.5 text-[11px] font-bold uppercase text-white">Sugerido</span>
        @endif
    </div>
    <div class="text-xs text-zinc-500">{{ $resgate->user->setor?->nome ?? '—' }}</div>
    <div class="mt-2 text-sm text-zinc-800">{{ $resgate->produto->nome }}</div>
    <div class="mt-1 flex flex-wrap gap-x-3 text-xs">
        <span class="font-semibold text-moeda">{{ $resgate->preco_moedas }} moedas</span>
        <span class="text-zinc-700">{{ $resgate->valor_real_formatado }}</span>
    </div>
    <div class="mt-1 text-xs text-zinc-500">
        Pedido em {{ $resgate->solicitado_em->format('d/m/Y H:i') }}
        @if ($posicao) · {{ $posicao }}º na fila @endif
    </div>
    @if ($cabe !== null)
        <div @class(['mt-1 text-xs font-semibold', 'text-green-700' => $cabe, 'text-amber-700' => ! $cabe])>
            {{ $cabe ? '✓ Cabe no orçamento' : '✗ Não cabe no orçamento do mês' }}
        </div>
    @endif
    @if ($resgate->status === 'aprovado')
        @php $proxima = $resgate->proximaEtapa(); @endphp
        @if ($resgate->foiEntregueAoColaborador())
            <div class="mt-2 inline-block rounded bg-green-100 px-1.5 py-0.5 text-[11px] font-semibold text-green-900">Já entregue ao colaborador</div>
        @endif
        <div class="mt-1 text-xs text-zinc-700">{{ $resgate->foiEntregueAoColaborador() ? 'Falta' : 'Etapa' }}: <strong>{{ $proxima?->nome ?? '—' }}</strong></div>
        <div class="mt-1 h-1.5 w-full overflow-hidden rounded bg-zinc-200" role="progressbar" aria-valuenow="{{ $resgate->progresso() }}" aria-valuemin="0" aria-valuemax="100">
            <div class="h-1.5 bg-green-600" style="width: {{ $resgate->progresso() }}%"></div>
        </div>
    @elseif ($resgate->status === 'entregue')
        <div class="mt-1 text-xs text-green-700">Entregue em {{ $resgate->entregue_em?->format('d/m/Y') }}</div>
    @elseif ($resgate->status === 'reprovado')
        <div class="mt-1 text-xs text-red-700">Reprovado em {{ $resgate->reprovado_em?->format('d/m/Y') }}</div>
    @elseif ($resgate->status === 'cancelado')
        <div class="mt-1 text-xs text-zinc-600">Cancelado em {{ $resgate->cancelado_em?->format('d/m/Y') }} ({{ $resgate->motivo_cancelamento }})</div>
    @endif
</button>
