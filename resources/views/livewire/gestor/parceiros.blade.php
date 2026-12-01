<div class="max-w-4xl space-y-6">
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    @if ($formularioAberto)
        <form wire:submit="salvar" class="rounded-lg border border-zinc-200 bg-white shadow-sm" novalidate>
            <header class="border-b border-zinc-200 px-5 py-4">
                <h2 class="text-base font-semibold text-zinc-900">{{ $editandoId ? 'Editar parceiro' : 'Novo parceiro' }}</h2>
            </header>
            <div class="space-y-4 p-5">
                <div>
                    <label for="nome" class="block text-sm font-medium text-zinc-800">Nome do parceiro</label>
                    <input id="nome" type="text" wire:model="nome" maxlength="150" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    @error('nome') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="beneficio" class="block text-sm font-medium text-zinc-800">Frase curta <span class="font-normal text-zinc-500">(aparece no card do colaborador, até {{ $limiteBeneficio }} caracteres)</span></label>
                    <input id="beneficio" type="text" wire:model="beneficio" maxlength="{{ $limiteBeneficio }}" placeholder="Ex.: 15% de desconto em óculos" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    @error('beneficio') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="informacoes" class="block text-sm font-medium text-zinc-800">Informações da parceria <span class="font-normal text-zinc-500">(opcional: como usar, regras, endereço, telefone)</span></label>
                    <textarea id="informacoes" wire:model="informacoes" rows="6" maxlength="{{ $limiteInformacoes }}" class="mt-1 block w-full rounded-md border-zinc-300 text-sm"></textarea>
                    @error('informacoes') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="flex justify-end gap-3 border-t border-zinc-200 px-5 py-4">
                <button type="button" wire:click="cancelar" class="rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold hover:bg-zinc-50 cursor-pointer">Cancelar</button>
                <button type="submit" class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro cursor-pointer">{{ $editandoId ? 'Salvar alterações' : 'Cadastrar' }}</button>
            </div>
        </form>
    @else
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-zinc-600">Os parceiros ativos aparecem no painel dos colaboradores. Os 3 mais recentes ficam em destaque no Início.</p>
            <button type="button" wire:click="novo" class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro cursor-pointer">Novo parceiro</button>
        </div>
    @endif

    <div class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 bg-white shadow-sm">
        @forelse ($parceiros as $p)
            <div wire:key="parc-{{ $p->id }}" class="flex flex-wrap items-start justify-between gap-3 px-5 py-4">
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-zinc-900">
                        {{ $p->nome }}
                        @unless ($p->ativo) <span class="ml-2 rounded bg-zinc-200 px-2 py-0.5 text-xs font-normal text-zinc-700">Inativo</span> @endunless
                    </p>
                    <p class="text-sm text-zinc-700">{{ $p->beneficio }}</p>
                    @if ($p->informacoes)
                        <p class="mt-1 line-clamp-2 whitespace-pre-line text-xs text-zinc-500">{{ $p->informacoes }}</p>
                    @endif
                </div>
                <div class="flex gap-3 text-sm">
                    <button type="button" wire:click="editar({{ $p->id }})" class="font-medium text-indigo-700 hover:underline cursor-pointer">Editar</button>
                    <button type="button" wire:click="alternarAtivo({{ $p->id }})" class="font-medium text-zinc-700 hover:underline cursor-pointer">{{ $p->ativo ? 'Inativar' : 'Ativar' }}</button>
                    <button type="button" wire:click="excluir({{ $p->id }})" wire:confirm="Excluir o parceiro &quot;{{ $p->nome }}&quot;?" class="font-medium text-red-700 hover:underline cursor-pointer">Excluir</button>
                </div>
            </div>
        @empty
            <p class="px-5 py-8 text-center text-sm text-zinc-500">Nenhum parceiro cadastrado.</p>
        @endforelse
    </div>
</div>
