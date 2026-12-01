<div>
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('gestor.loja.novo') }}" class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro">Novo produto</a>
        <button type="button" wire:click="exportar" class="rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 cursor-pointer">Exportar .xlsx</button>
    </div>

    <div class="mb-4 grid gap-3 rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-5">
        <div>
            <label for="busca" class="block text-xs font-medium text-zinc-700">Produto</label>
            <input id="busca" type="search" wire:model.live.debounce.400ms="busca" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
        </div>
        <div>
            <label for="fornecedor" class="block text-xs font-medium text-zinc-700">Fornecedor</label>
            <select id="fornecedor" wire:model.live="fornecedor" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="">Todos</option>
                @foreach ($fornecedores as $f) <option value="{{ $f->id }}">{{ $f->nome }}</option> @endforeach
            </select>
        </div>
        <div>
            <label for="situacao" class="block text-xs font-medium text-zinc-700">Situação</label>
            <select id="situacao" wire:model.live="situacao" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="todos">Todos</option>
                <option value="ativos">Ativos</option>
                <option value="inativos">Inativos</option>
            </select>
        </div>
        <div>
            <label for="minimo" class="block text-xs font-medium text-zinc-700">Moedas de</label>
            <input id="minimo" type="number" min="0" wire:model.live.debounce.400ms="minimo" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
        </div>
        <div>
            <label for="maximo" class="block text-xs font-medium text-zinc-700">até</label>
            <input id="maximo" type="number" min="0" wire:model.live.debounce.400ms="maximo" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
        </div>
    </div>

    <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white shadow-sm">
        <table class="min-w-full text-sm">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-600">
                <tr>
                    <th class="px-4 py-3">Produto</th>
                    <th class="px-4 py-3">Fornecedor</th>
                    <th class="px-4 py-3 text-right">Valor real</th>
                    <th class="px-4 py-3 text-right">Moedas</th>
                    <th class="px-4 py-3 text-right">Estoque</th>
                    <th class="px-4 py-3">Situação</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100">
                @forelse ($produtos as $p)
                    <tr wire:key="prod-{{ $p->id }}" class="hover:bg-zinc-50">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                @if ($p->url_foto)
                                    <img src="{{ $p->url_foto }}" alt="" class="h-12 w-12 shrink-0 rounded object-cover" loading="lazy">
                                @else
                                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded bg-zinc-100 text-xs text-zinc-400">sem foto</div>
                                @endif
                                <span class="font-medium text-zinc-900">{{ $p->nome }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-zinc-700">{{ $p->fornecedor?->nome }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right text-zinc-900">{{ $p->valor_real_formatado }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-moeda">{{ $p->valor_moedas }}</td>
                        <td class="px-4 py-3 text-right text-zinc-700">{{ $p->controla_estoque ? $p->estoque : '—' }}</td>
                        <td class="px-4 py-3">
                            <span @class(['rounded px-2 py-0.5 text-xs', 'bg-green-100 text-green-800' => $p->ativo, 'bg-zinc-200 text-zinc-700' => ! $p->ativo])>{{ $p->ativo ? 'Ativo' : 'Inativo' }}</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right space-x-3">
                            <a href="{{ route('gestor.loja.editar', $p) }}" class="font-medium text-indigo-700 hover:underline">Editar</a>
                            <button type="button" wire:click="alternarAtivo({{ $p->id }})" class="font-medium text-zinc-700 hover:underline cursor-pointer">{{ $p->ativo ? 'Inativar' : 'Ativar' }}</button>
                            <button type="button" wire:click="excluir({{ $p->id }})" wire:confirm="Excluir o produto &quot;{{ $p->nome }}&quot;?" class="font-medium text-red-700 hover:underline cursor-pointer">Excluir</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-zinc-500">Nenhum produto encontrado.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $produtos->links() }}</div>
</div>
