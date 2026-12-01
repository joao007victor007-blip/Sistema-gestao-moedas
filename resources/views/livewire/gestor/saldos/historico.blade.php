<div class="space-y-6">
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('gestor.saldos.index') }}" class="text-sm font-medium text-indigo-700 hover:underline">← Saldos</a>
            <h2 class="mt-1 text-lg font-semibold text-zinc-900">{{ $user->nome }}</h2>
            <p class="text-sm text-zinc-600">{{ $user->cpf_mascarado }} · {{ $user->cargo?->nome ?? '—' }} · {{ $user->setor?->nome ?? '—' }} @unless ($user->ativo) · <strong>inativo (saldo congelado)</strong> @endunless</p>
        </div>
        <div class="flex gap-3">
            <a href="{{ route('gestor.colaboradores.ficha', $user) }}" class="rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50">Ficha</a>
            <button type="button" wire:click="exportar" class="rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 cursor-pointer">Exportar .xlsx</button>
        </div>
    </div>

    {{-- Resumo --}}
    <dl class="grid gap-3 sm:grid-cols-5">
        @foreach ([['Acumulado', '+'.$resumo->acumulado, 'text-entrada'], ['Usado', '−'.$resumo->usado, 'text-saida'], ['Reservado', $resumo->reservado, 'text-zinc-900'], ['Atual', $resumo->atual, $resumo->atual < 0 ? 'text-saida' : 'text-zinc-900'], ['Disponível', $resumo->disponivel(), 'text-zinc-900']] as [$rotulo, $valor, $cor])
            <div class="rounded-lg border border-zinc-200 bg-white p-4 shadow-sm">
                <dt class="text-xs uppercase tracking-wide text-zinc-500">{{ $rotulo }}</dt>
                <dd class="mt-1 text-xl font-bold {{ $cor }}">{{ $valor }}</dd>
            </div>
        @endforeach
    </dl>

    {{-- Filtros --}}
    <div class="grid gap-3 rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-5">
        <div>
            <label for="inicio" class="block text-xs font-medium text-zinc-700">De</label>
            <input id="inicio" type="date" wire:model.live="inicio" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
        </div>
        <div>
            <label for="fim" class="block text-xs font-medium text-zinc-700">Até</label>
            <input id="fim" type="date" wire:model.live="fim" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
        </div>
        <div>
            <label for="tipo" class="block text-xs font-medium text-zinc-700">Tipo</label>
            <select id="tipo" wire:model.live="tipo" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="todos">Entradas e saídas</option>
                <option value="entradas">Só entradas</option>
                <option value="saidas">Só saídas</option>
            </select>
        </div>
        <div>
            <label for="acaoId" class="block text-xs font-medium text-zinc-700">Ação</label>
            <select id="acaoId" wire:model.live="acaoId" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="">Todas</option>
                @foreach ($acoes as $a) <option value="{{ $a->id }}">{{ $a->nome }}</option> @endforeach
            </select>
        </div>
        <div>
            <label for="autor" class="block text-xs font-medium text-zinc-700">Autor</label>
            <select id="autor" wire:model.live="autor" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="">Todos</option>
                <option value="sistema">Sistema</option>
                @foreach ($autores as $a) <option value="{{ $a->id }}">{{ $a->nome }}</option> @endforeach
            </select>
        </div>
    </div>

    {{-- Extrato --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white shadow-sm">
        <table class="min-w-full text-sm">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-600">
                <tr>
                    <th class="px-4 py-3">Data e hora</th>
                    <th class="px-4 py-3">Descrição</th>
                    <th class="px-4 py-3 text-right">Moedas</th>
                    <th class="px-4 py-3">Autor</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100">
                @forelse ($movimentacoes as $m)
                    <tr wire:key="mov-{{ $m->id }}" @class(['align-top', 'bg-zinc-50' => $m->original || $m->estorno])>
                        <td class="whitespace-nowrap px-4 py-3 text-zinc-700">{{ $m->created_at->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3">
                            <div class="text-zinc-900">{{ $m->descricao }}</div>
                            @if ($m->observacao)
                                <div class="text-xs text-zinc-600">{{ $m->origem === 'estorno' ? 'Motivo' : 'Observação' }}: {{ $m->observacao }}</div>
                            @endif
                            @if ($m->lote_id)
                                <div class="text-xs text-zinc-500">Lote {{ \Illuminate\Support\Str::substr($m->lote_id, 0, 8) }}</div>
                            @endif
                            @if ($m->original)
                                <div class="text-xs font-medium text-zinc-600">↩ Estorno da movimentação de {{ $m->original->created_at->format('d/m/Y H:i') }}</div>
                            @endif
                            @if ($m->estorno)
                                <div class="text-xs font-medium text-zinc-600">↩ Estornada em {{ $m->estorno->created_at->format('d/m/Y H:i') }} por {{ $m->estorno->autor?->nome ?? 'Sistema' }}</div>
                            @endif
                        </td>
                        <td @class(['whitespace-nowrap px-4 py-3 text-right font-bold', 'text-entrada' => $m->valor > 0, 'text-saida' => $m->valor < 0])>
                            {{ $m->valor > 0 ? '+' : '−' }}{{ abs($m->valor) }}
                        </td>
                        <td class="px-4 py-3 text-zinc-700">{{ $m->autor?->nome ?? 'Sistema' }}</td>
                        <td class="px-4 py-3 text-right">
                            @if (! $eVoce && $user->ativo && ! $m->estorno && ! in_array($m->origem, ['estorno', 'resgate'], true))
                                <button type="button" wire:click="abrirEstorno({{ $m->id }})" class="font-medium text-red-700 hover:underline cursor-pointer">Estornar</button>
                            @endif
                        </td>
                    </tr>
                    @if ($estornandoId === $m->id)
                        <tr wire:key="estornar-{{ $m->id }}">
                            <td colspan="5" class="bg-red-50 px-4 py-4">
                                <form wire:submit="estornar" class="flex flex-wrap items-end gap-3">
                                    <div class="min-w-64 flex-1">
                                        <label for="motivoEstorno" class="block text-xs font-medium text-zinc-700">
                                            Motivo do estorno de {{ $m->valor > 0 ? '+' : '−' }}{{ abs($m->valor) }} ({{ $m->descricao }})
                                        </label>
                                        <input id="motivoEstorno" type="text" maxlength="500" wire:model="motivoEstorno" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                                    </div>
                                    <button type="submit" class="rounded-md bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800 cursor-pointer">Confirmar estorno</button>
                                    <button type="button" wire:click="cancelarEstorno" class="rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm cursor-pointer">Cancelar</button>
                                </form>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-zinc-500">Nenhuma movimentação encontrada.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $movimentacoes->links() }}</div>
</div>
