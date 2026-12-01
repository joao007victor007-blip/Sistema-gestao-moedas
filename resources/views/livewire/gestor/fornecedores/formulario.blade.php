<div class="max-w-3xl space-y-6">
    <x-gestor.mensagens :aviso="null" :erro="$erro" />

    <form wire:submit="salvar" class="space-y-6" novalidate>
        <section class="rounded-lg border border-zinc-200 bg-white shadow-sm">
            <header class="border-b border-zinc-200 px-5 py-4"><h2 class="text-base font-semibold text-zinc-900">Dados</h2></header>
            <div class="grid gap-4 p-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="nome" class="block text-sm font-medium text-zinc-800">Nome</label>
                    <input id="nome" type="text" wire:model="nome" maxlength="150" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    @error('nome') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="contato_nome" class="block text-sm font-medium text-zinc-800">Contato <span class="font-normal text-zinc-500">(opcional)</span></label>
                    <input id="contato_nome" type="text" wire:model="contato_nome" maxlength="150" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                </div>
                <div>
                    <label for="telefone" class="block text-sm font-medium text-zinc-800">Telefone <span class="font-normal text-zinc-500">(opcional)</span></label>
                    <input id="telefone" type="text" inputmode="numeric" wire:model="telefone" x-mask="(99) 99999-9999" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    @error('telefone') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="email" class="block text-sm font-medium text-zinc-800">E-mail <span class="font-normal text-zinc-500">(opcional)</span></label>
                    <input id="email" type="email" wire:model="email" maxlength="255" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white shadow-sm">
            <header class="border-b border-zinc-200 px-5 py-4">
                <h2 class="text-base font-semibold text-zinc-900">Fluxo de entrega</h2>
                <p class="mt-1 text-sm text-zinc-600">
                    As etapas que o RH acompanha depois de aprovar um pedido deste fornecedor. "{{ $etapaEntrega }}" é obrigatória,
                    mas pode ficar em qualquer posição (ex.: entregar o voucher antes de emitir a nota). O colaborador acompanha as etapas até a entrega;
                    as que vêm depois são internas do RH.
                </p>
            </header>
            <ol class="divide-y divide-zinc-100">
                @foreach ($etapas as $i => $etapa)
                    @php $eEntrega = $etapa === $etapaEntrega; @endphp
                    <li wire:key="etapa-{{ $i }}-{{ md5($etapa) }}" @class(['flex items-center gap-2 px-5 py-2', 'bg-green-50' => $eEntrega])>
                        <span class="w-6 text-sm text-zinc-500">{{ $i + 1 }}.</span>
                        @if ($eEntrega)
                            <span class="flex-1 py-2 text-sm font-semibold text-green-900">{{ $etapaEntrega }} <span class="ml-2 text-xs font-normal text-green-800">obrigatória</span></span>
                        @else
                            <label for="etapa-{{ $i }}" class="sr-only">Nome da etapa {{ $i + 1 }}</label>
                            <input id="etapa-{{ $i }}" type="text" wire:model.blur="etapas.{{ $i }}" maxlength="100" class="block w-full rounded-md border-zinc-300 text-sm">
                        @endif
                        <button type="button" wire:click="subir({{ $i }})" @disabled($i === 0) class="rounded px-2 py-1 text-zinc-600 hover:bg-zinc-100 disabled:opacity-30 cursor-pointer" aria-label="Subir etapa">↑</button>
                        <button type="button" wire:click="descer({{ $i }})" @disabled($loop->last) class="rounded px-2 py-1 text-zinc-600 hover:bg-zinc-100 disabled:opacity-30 cursor-pointer" aria-label="Descer etapa">↓</button>
                        @if ($eEntrega)
                            <span class="w-[4.5rem]"></span>
                        @else
                            <button type="button" wire:click="removerEtapa({{ $i }})" class="rounded px-2 py-1 text-red-700 hover:bg-red-50 cursor-pointer" aria-label="Remover etapa">Remover</button>
                        @endif
                    </li>
                @endforeach
            </ol>
            <div class="flex gap-2 border-t border-zinc-100 px-5 py-4">
                <label for="novaEtapa" class="sr-only">Nova etapa</label>
                <input id="novaEtapa" type="text" wire:model="novaEtapa" wire:keydown.enter.prevent="adicionarEtapa" maxlength="100" placeholder="Ex.: Solicitado ao fornecedor"
                       class="block w-full rounded-md border-zinc-300 text-sm">
                <button type="button" wire:click="adicionarEtapa" class="shrink-0 rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold hover:bg-zinc-50 cursor-pointer">Adicionar etapa</button>
            </div>
        </section>

        <div class="flex justify-end gap-3">
            <a href="{{ route('gestor.fornecedores.index') }}" class="rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold hover:bg-zinc-50">Cancelar</a>
            <button type="submit" class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro cursor-pointer">{{ $editando ? 'Salvar alterações' : 'Cadastrar' }}</button>
        </div>
    </form>
</div>
