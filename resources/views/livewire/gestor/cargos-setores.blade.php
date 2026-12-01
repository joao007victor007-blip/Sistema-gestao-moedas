<div>
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach (['cargo' => ['Cargos', $cargos, 'novoCargo'], 'setor' => ['Setores', $setores, 'novoSetor']] as $tipo => [$titulo, $itens, $campoNovo])
            <section class="rounded-lg bg-white border border-zinc-200 shadow-sm">
                <header class="border-b border-zinc-200 px-5 py-4">
                    <h2 class="text-base font-semibold text-zinc-900">{{ $titulo }}</h2>
                </header>

                <form wire:submit="criar('{{ $tipo }}')" class="flex gap-2 px-5 py-4 border-b border-zinc-100">
                    <label for="{{ $campoNovo }}" class="sr-only">Novo {{ $tipo }}</label>
                    <input id="{{ $campoNovo }}" type="text" wire:model="{{ $campoNovo }}" maxlength="100"
                           placeholder="Novo {{ $tipo }}"
                           class="block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <button type="submit" class="shrink-0 rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro cursor-pointer">
                        Adicionar
                    </button>
                </form>

                <ul class="divide-y divide-zinc-100">
                    @forelse ($itens as $item)
                        <li class="flex items-center gap-3 px-5 py-3" wire:key="{{ $tipo }}-{{ $item->id }}">
                            @if ($editandoTipo === $tipo && $editandoId === $item->id)
                                <form wire:submit="salvarEdicao" class="flex flex-1 gap-2">
                                    <label for="editar-{{ $tipo }}-{{ $item->id }}" class="sr-only">Novo nome</label>
                                    <input id="editar-{{ $tipo }}-{{ $item->id }}" type="text" wire:model="editandoNome" maxlength="100"
                                           class="block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    <button type="submit" class="rounded-md bg-marca px-3 py-2 text-sm font-semibold text-white cursor-pointer">Salvar</button>
                                    <button type="button" wire:click="cancelarEdicao" class="rounded-md border border-zinc-300 px-3 py-2 text-sm cursor-pointer">Cancelar</button>
                                </form>
                            @else
                                <span class="flex-1 text-sm text-zinc-900">{{ $item->nome }}</span>
                                <span class="text-xs text-zinc-500">{{ $item->users_count }} {{ $item->users_count === 1 ? 'pessoa' : 'pessoas' }}</span>
                                <button type="button" wire:click="editar('{{ $tipo }}', {{ $item->id }})" class="text-sm font-medium text-indigo-700 hover:underline cursor-pointer">Renomear</button>
                                <button type="button" wire:click="excluir('{{ $tipo }}', {{ $item->id }})"
                                        wire:confirm="Excluir &quot;{{ $item->nome }}&quot;?"
                                        class="text-sm font-medium text-red-700 hover:underline cursor-pointer">Excluir</button>
                            @endif
                        </li>
                    @empty
                        <li class="px-5 py-6 text-sm text-zinc-500">Nenhum {{ $tipo }} cadastrado.</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>
</div>
