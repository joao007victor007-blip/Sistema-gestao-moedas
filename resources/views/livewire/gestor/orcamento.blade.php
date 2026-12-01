<div class="max-w-4xl space-y-4">
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    <div class="flex items-center justify-between rounded-lg border border-zinc-200 bg-white px-5 py-3 shadow-sm">
        <button type="button" wire:click="anoAnterior" @disabled(! $podeVoltar) class="rounded-md px-3 py-2 text-sm font-semibold text-zinc-700 hover:bg-zinc-100 disabled:opacity-30 cursor-pointer" aria-label="Ano anterior">◀ {{ $ano - 1 }}</button>
        <h2 class="text-xl font-bold text-zinc-900">{{ $ano }}</h2>
        <button type="button" wire:click="proximoAno" @disabled(! $podeAvancar) class="rounded-md px-3 py-2 text-sm font-semibold text-zinc-700 hover:bg-zinc-100 disabled:opacity-30 cursor-pointer" aria-label="Próximo ano">{{ $ano + 1 }} ▶</button>
    </div>

    <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white shadow-sm">
        <table class="min-w-full text-sm">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-600">
                <tr>
                    <th class="px-4 py-3">Mês</th>
                    <th class="px-4 py-3">Orçamento (R$)</th>
                    <th class="px-4 py-3 text-right">Usado</th>
                    <th class="px-4 py-3 text-right">Disponível</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100">
                @foreach ($resumo['meses'] as $mes => $m)
                    <tr wire:key="mes-{{ $ano }}-{{ $mes }}" @class(['bg-indigo-50/50' => $mesAtual === $mes])>
                        <td class="px-4 py-2 font-medium text-zinc-900">
                            {{ $nomes[$mes] }}
                            @if ($mesAtual === $mes) <span class="ml-1 text-xs font-normal text-indigo-700">(mês atual)</span> @endif
                        </td>
                        <td class="px-4 py-2">
                            <form wire:submit="salvar({{ $mes }})" class="flex items-center gap-2">
                                <label for="valor-{{ $mes }}" class="sr-only">Orçamento de {{ $nomes[$mes] }}</label>
                                <input id="valor-{{ $mes }}" type="text" inputmode="decimal" wire:model="valores.{{ $mes }}"
                                       class="block w-36 rounded-md border-zinc-300 text-right text-sm">
                                <button type="submit" class="rounded-md border border-zinc-300 px-3 py-1.5 text-xs font-semibold hover:bg-zinc-50 cursor-pointer">Salvar</button>
                            </form>
                        </td>
                        <td class="whitespace-nowrap px-4 py-2 text-right text-zinc-700">{{ \App\Support\Dinheiro::formatar($m['usado']) }}</td>
                        <td @class(['whitespace-nowrap px-4 py-2 text-right font-semibold', 'text-zinc-900' => $m['disponivel'] > 0, 'text-zinc-400' => $m['disponivel'] === 0])>{{ \App\Support\Dinheiro::formatar($m['disponivel']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="border-t-2 border-zinc-300 bg-zinc-50 font-bold">
                <tr>
                    <td class="px-4 py-3">Total de {{ $ano }}</td>
                    <td class="whitespace-nowrap px-4 py-3">{{ \App\Support\Dinheiro::formatar($resumo['total']['valor']) }}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-right">{{ \App\Support\Dinheiro::formatar($resumo['total']['usado']) }}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-right">{{ \App\Support\Dinheiro::formatar($resumo['total']['disponivel']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    <p class="text-sm text-zinc-600">O orçamento é consumido na aprovação de cada pedido, pelo valor real. O que sobra no mês não passa para o seguinte. Mês sem valor = orçamento zero.</p>
</div>
