<div>
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <a href="{{ route('gestor.fornecedores.novo') }}" class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro">Novo fornecedor</a>
        <div>
            <label for="situacao" class="block text-xs font-medium text-zinc-700">Situação</label>
            <select id="situacao" wire:model.live="situacao" class="mt-1 rounded-md border-zinc-300 text-sm">
                <option value="ativos">Ativos</option>
                <option value="inativos">Inativos</option>
                <option value="todos">Todos</option>
            </select>
        </div>
    </div>

    <div class="space-y-3">
        @forelse ($fornecedores as $f)
            <section wire:key="forn-{{ $f->id }}" class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-zinc-900">
                            {{ $f->nome }}
                            @unless ($f->ativo) <span class="ml-2 rounded bg-zinc-200 px-2 py-0.5 text-xs font-normal text-zinc-700">Inativo</span> @endunless
                        </h2>
                        <p class="mt-1 text-sm text-zinc-600">
                            {{ collect([$f->contato_nome, $f->telefone, $f->email])->filter()->implode(' · ') ?: 'Sem contato cadastrado' }}
                            · {{ $f->produtos_count }} {{ $f->produtos_count === 1 ? 'produto' : 'produtos' }}
                        </p>
                    </div>
                    <div class="flex gap-3 text-sm">
                        <a href="{{ route('gestor.fornecedores.editar', $f) }}" class="font-medium text-indigo-700 hover:underline">Editar</a>
                        <button type="button" wire:click="alternarAtivo({{ $f->id }})" class="font-medium text-zinc-700 hover:underline cursor-pointer">{{ $f->ativo ? 'Inativar' : 'Ativar' }}</button>
                        @if ($f->produtos_count === 0)
                            <button type="button" wire:click="excluir({{ $f->id }})" wire:confirm="Excluir o fornecedor &quot;{{ $f->nome }}&quot;?" class="font-medium text-red-700 hover:underline cursor-pointer">Excluir</button>
                        @endif
                    </div>
                </div>
                <ol class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                    @foreach ($f->fluxoCompleto() as $i => $etapa)
                        @if ($i > 0) <li aria-hidden="true" class="text-zinc-400">→</li> @endif
                        @php $eEntrega = $etapa === \App\Models\Fornecedor::ETAPA_ENTREGA; @endphp
                        <li @class(['rounded-full px-3 py-1', 'bg-zinc-100 text-zinc-800' => ! $eEntrega, 'bg-green-100 text-green-900 font-semibold' => $eEntrega])>{{ $etapa }}</li>
                    @endforeach
                </ol>
            </section>
        @empty
            <p class="rounded-lg border border-zinc-200 bg-white p-8 text-center text-sm text-zinc-500">Nenhum fornecedor encontrado.</p>
        @endforelse
    </div>
</div>
