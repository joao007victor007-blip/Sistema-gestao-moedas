<div>
    <x-gestor.abas-auditoria ativa="registros" />
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    <div class="mb-4 flex justify-end">
        <button type="button" wire:click="exportar" class="rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 cursor-pointer">Exportar .xlsx</button>
    </div>

    <div class="mb-4 grid gap-3 rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-5">
        <div>
            <label for="inicio" class="block text-xs font-medium text-zinc-700">De</label>
            <input id="inicio" type="date" wire:model.live="inicio" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
        </div>
        <div>
            <label for="fim" class="block text-xs font-medium text-zinc-700">Até</label>
            <input id="fim" type="date" wire:model.live="fim" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
        </div>
        <div>
            <label for="autor" class="block text-xs font-medium text-zinc-700">Autor</label>
            <select id="autor" wire:model.live="autor" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="">Todos</option>
                <option value="sistema">Sistema</option>
                @foreach ($autores as $a) <option value="{{ $a->id }}">{{ $a->nome }}</option> @endforeach
            </select>
        </div>
        <div>
            <label for="acao" class="block text-xs font-medium text-zinc-700">Ação</label>
            <select id="acao" wire:model.live="acao" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="">Todas</option>
                @foreach ($acoes as $a) <option value="{{ $a }}">{{ $a }}</option> @endforeach
            </select>
        </div>
        <div>
            <label for="entidade" class="block text-xs font-medium text-zinc-700">Entidade</label>
            <select id="entidade" wire:model.live="entidade" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="">Todas</option>
                @foreach ($entidades as $e) <option value="{{ $e }}">{{ $e }}</option> @endforeach
            </select>
        </div>
    </div>

    <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white shadow-sm">
        <table class="min-w-full text-sm">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-600">
                <tr>
                    <th class="px-4 py-3">Data e hora</th>
                    <th class="px-4 py-3">Autor</th>
                    <th class="px-4 py-3">Ação</th>
                    <th class="px-4 py-3">Entidade</th>
                    <th class="px-4 py-3">IP</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100">
                @forelse ($registros as $r)
                    <tr wire:key="aud-{{ $r->id }}" class="hover:bg-zinc-50">
                        <td class="whitespace-nowrap px-4 py-2 text-zinc-700">{{ $r->created_at->format('d/m/Y H:i:s') }}</td>
                        <td class="px-4 py-2 text-zinc-900">{{ $r->autor?->nome ?? 'Sistema' }}</td>
                        <td class="px-4 py-2 font-mono text-xs text-zinc-800">{{ $r->acao }}</td>
                        <td class="px-4 py-2 text-zinc-700">{{ $r->entidade }}{{ $r->entidade_id ? ' #'.$r->entidade_id : '' }}</td>
                        <td class="px-4 py-2 font-mono text-xs text-zinc-600">{{ $r->ip ?? '—' }}</td>
                        <td class="px-4 py-2 text-right"><button type="button" wire:click="abrir({{ $r->id }})" class="font-medium text-indigo-700 hover:underline cursor-pointer">Detalhes</button></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-zinc-500">Nenhum registro encontrado.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $registros->links() }}</div>

    @if ($aberto)
        <div class="fixed inset-0 z-40 flex justify-end bg-black/30">
            <button type="button" class="flex-1 cursor-default" wire:click="fechar" aria-label="Fechar"></button>
            <aside class="h-full w-full max-w-xl overflow-y-auto bg-white p-5 shadow-xl" role="dialog" aria-modal="true" aria-label="Registro de auditoria">
                <div class="flex items-start justify-between">
                    <h2 class="font-mono text-base font-bold text-zinc-900">{{ $aberto->acao }}</h2>
                    <button type="button" wire:click="fechar" class="rounded-md px-3 py-1 text-sm font-semibold text-zinc-600 hover:bg-zinc-100 cursor-pointer">Fechar</button>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                    <div><dt class="text-zinc-500">Quando</dt><dd>{{ $aberto->created_at->format('d/m/Y H:i:s') }}</dd></div>
                    <div><dt class="text-zinc-500">Autor</dt><dd>{{ $aberto->autor?->nome ?? 'Sistema' }}</dd></div>
                    <div><dt class="text-zinc-500">Entidade</dt><dd>{{ $aberto->entidade ?? '—' }}{{ $aberto->entidade_id ? ' #'.$aberto->entidade_id : '' }}</dd></div>
                    <div><dt class="text-zinc-500">IP</dt><dd class="font-mono">{{ $aberto->ip ?? '—' }}</dd></div>
                    <div class="col-span-2"><dt class="text-zinc-500">Navegador</dt><dd class="break-all text-xs">{{ $aberto->user_agent ?? '—' }}</dd></div>
                </dl>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <h3 class="text-sm font-semibold text-zinc-800">Antes</h3>
                        <pre class="mt-1 overflow-x-auto rounded-md bg-zinc-50 p-3 text-xs text-zinc-800">{{ $aberto->antes ? json_encode($aberto->antes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—' }}</pre>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-zinc-800">Depois</h3>
                        <pre class="mt-1 overflow-x-auto rounded-md bg-zinc-50 p-3 text-xs text-zinc-800">{{ $aberto->depois ? json_encode($aberto->depois, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—' }}</pre>
                    </div>
                </div>
            </aside>
        </div>
    @endif
</div>
