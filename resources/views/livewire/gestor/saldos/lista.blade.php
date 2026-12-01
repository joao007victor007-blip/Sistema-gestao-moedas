<div>
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    <div class="mb-4 flex justify-end">
        <button type="button" wire:click="exportar" class="rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 cursor-pointer">Exportar .xlsx</button>
    </div>

    <div class="mb-4 grid gap-3 rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-8">
        <div class="lg:col-span-2">
            <label for="busca" class="block text-xs font-medium text-zinc-700">Nome ou CPF completo</label>
            <input id="busca" type="search" wire:model.live.debounce.400ms="busca" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
        </div>
        <div>
            <label for="setor" class="block text-xs font-medium text-zinc-700">Setor</label>
            <select id="setor" wire:model.live="setor" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="">Todos</option>
                @foreach ($setores as $s) <option value="{{ $s->id }}">{{ $s->nome }}</option> @endforeach
            </select>
        </div>
        <div>
            <label for="cargo" class="block text-xs font-medium text-zinc-700">Cargo</label>
            <select id="cargo" wire:model.live="cargo" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="">Todos</option>
                @foreach ($cargos as $c) <option value="{{ $c->id }}">{{ $c->nome }}</option> @endforeach
            </select>
        </div>
        <div>
            <label for="situacao" class="block text-xs font-medium text-zinc-700">Situação</label>
            <select id="situacao" wire:model.live="situacao" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="ativos">Ativos</option>
                <option value="inativos">Inativos</option>
                <option value="todos">Todos</option>
            </select>
        </div>
        <div>
            <label for="faixa" class="block text-xs font-medium text-zinc-700">Saldo</label>
            <select id="faixa" wire:model.live="faixa" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="todos">Todos</option>
                <option value="negativos">Negativos</option>
                <option value="zerados">Zerados</option>
                <option value="positivos">Positivos</option>
            </select>
        </div>
        <div>
            <label for="minimo" class="block text-xs font-medium text-zinc-700">Mínimo</label>
            <input id="minimo" type="number" step="1" wire:model.live.debounce.400ms="minimo" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
        </div>
        <div>
            <label for="maximo" class="block text-xs font-medium text-zinc-700">Máximo</label>
            <input id="maximo" type="number" step="1" wire:model.live.debounce.400ms="maximo" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
        </div>
    </div>

    @php
        $colunas = ['nome' => 'Nome', 'saldo_acumulado' => 'Acumulado', 'saldo_usado' => 'Usado', 'saldo_reservado' => 'Reservado', 'saldo_atual' => 'Atual', 'saldo_disponivel' => 'Disponível'];
    @endphp

    <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white shadow-sm">
        <table class="min-w-full text-sm">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-600">
                <tr>
                    @foreach ($colunas as $campo => $rotulo)
                        <th class="px-4 py-3 {{ $campo !== 'nome' ? 'text-right' : '' }}">
                            <button type="button" wire:click="ordenar('{{ $campo }}')" class="inline-flex items-center gap-1 uppercase hover:text-zinc-900 cursor-pointer">
                                {{ $rotulo }}
                                @if ($ordenarPor === $campo) <span aria-hidden="true">{{ $direcao === 'asc' ? '▲' : '▼' }}</span> @endif
                            </button>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100">
                @forelse ($colaboradores as $c)
                    <tr wire:key="saldo-{{ $c->id }}" class="hover:bg-zinc-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('gestor.saldos.historico', $c) }}" class="font-medium text-indigo-700 hover:underline">{{ $c->nome }}</a>
                            <div class="text-xs text-zinc-500">{{ $c->cpf_mascarado }} · {{ $c->setor?->nome ?? '—' }} @unless ($c->ativo) · <span class="font-semibold">inativo</span> @endunless</div>
                        </td>
                        <td class="px-4 py-3 text-right text-entrada">+{{ $c->saldo_acumulado }}</td>
                        <td class="px-4 py-3 text-right text-saida">{{ $c->saldo_usado > 0 ? '−'.$c->saldo_usado : '0' }}</td>
                        <td class="px-4 py-3 text-right text-zinc-700">{{ $c->saldo_reservado }}</td>
                        <td @class(['px-4 py-3 text-right font-bold', 'text-saida' => $c->saldo_atual < 0, 'text-zinc-900' => $c->saldo_atual >= 0])>{{ $c->saldo_atual < 0 ? '−'.abs($c->saldo_atual) : $c->saldo_atual }}</td>
                        <td @class(['px-4 py-3 text-right', 'text-saida' => $c->saldo_disponivel < 0, 'text-zinc-900' => $c->saldo_disponivel >= 0])>{{ $c->saldo_disponivel < 0 ? '−'.abs($c->saldo_disponivel) : $c->saldo_disponivel }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-zinc-500">Nenhum colaborador encontrado.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $colaboradores->links() }}</div>
</div>
