<div>
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('gestor.colaboradores.novo') }}"
           class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro">
            Novo colaborador
        </a>
        <button type="button" wire:click="exportar"
                class="rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 cursor-pointer">
            Exportar .xlsx
        </button>
    </div>

    {{-- Filtros --}}
    <div class="mb-4 grid gap-3 rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-6">
        <div class="lg:col-span-2">
            <label for="busca" class="block text-xs font-medium text-zinc-700">Nome ou CPF completo</label>
            <input id="busca" type="search" wire:model.live.debounce.400ms="busca" autocomplete="off"
                   class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
        </div>
        <div>
            <label for="setor" class="block text-xs font-medium text-zinc-700">Setor</label>
            <select id="setor" wire:model.live="setor" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="">Todos</option>
                @foreach ($setores as $s)
                    <option value="{{ $s->id }}">{{ $s->nome }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="cargo" class="block text-xs font-medium text-zinc-700">Cargo</label>
            <select id="cargo" wire:model.live="cargo" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="">Todos</option>
                @foreach ($cargos as $c)
                    <option value="{{ $c->id }}">{{ $c->nome }}</option>
                @endforeach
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
            <label for="perfil" class="block text-xs font-medium text-zinc-700">Perfil</label>
            <select id="perfil" wire:model.live="perfil" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="todos">Todos</option>
                <option value="admins">Admins</option>
                <option value="colaboradores">Colaboradores</option>
            </select>
        </div>
    </div>

    <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white shadow-sm">
        <table class="min-w-full text-sm">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-600">
                <tr>
                    <th class="px-4 py-3">Nome</th>
                    <th class="px-4 py-3">CPF</th>
                    <th class="px-4 py-3">Cargo</th>
                    <th class="px-4 py-3">Setor</th>
                    <th class="px-4 py-3">Situação</th>
                    <th class="px-4 py-3">Perfil</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100">
                @forelse ($colaboradores as $c)
                    <tr wire:key="colab-{{ $c->id }}" class="hover:bg-zinc-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('gestor.colaboradores.ficha', $c) }}" class="font-medium text-indigo-700 hover:underline">{{ $c->nome }}</a>
                        </td>
                        <td class="px-4 py-3 font-mono text-zinc-700">{{ $c->cpf_mascarado }}</td>
                        <td class="px-4 py-3 text-zinc-700">{{ $c->cargo?->nome ?? '—' }}</td>
                        <td class="px-4 py-3 text-zinc-700">{{ $c->setor?->nome ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <span @class(['rounded px-2 py-0.5 text-xs', 'bg-green-100 text-green-800' => $c->ativo, 'bg-zinc-200 text-zinc-700' => ! $c->ativo])>
                                {{ $c->ativo ? 'Ativo' : 'Inativo' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-zinc-700">{{ $c->is_admin ? 'Admin' : 'Colaborador' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-zinc-500">
                            Nenhum colaborador encontrado.
                            <button type="button" wire:click="limparFiltros" class="ml-1 font-medium text-indigo-700 hover:underline cursor-pointer">Limpar filtros</button>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $colaboradores->links() }}
    </div>
</div>
