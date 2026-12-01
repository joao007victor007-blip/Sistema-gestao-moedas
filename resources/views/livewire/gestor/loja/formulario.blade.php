<div class="max-w-3xl">
    <x-gestor.mensagens :aviso="null" :erro="$erro" />

    <form wire:submit="salvar" class="rounded-lg border border-zinc-200 bg-white shadow-sm" novalidate>
        <div class="grid gap-5 p-6 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="nome" class="block text-sm font-medium text-zinc-800">Nome do produto</label>
                <input id="nome" type="text" wire:model="nome" maxlength="150" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                @error('nome') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="descricao" class="block text-sm font-medium text-zinc-800">Descrição curta <span class="font-normal text-zinc-500">(até 300 caracteres)</span></label>
                <textarea id="descricao" wire:model="descricao" maxlength="300" rows="2" class="mt-1 block w-full rounded-md border-zinc-300 text-sm"></textarea>
                @error('descricao') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="fornecedor_id" class="block text-sm font-medium text-zinc-800">Fornecedor</label>
                <select id="fornecedor_id" wire:model="fornecedor_id" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    <option value="">Escolha…</option>
                    @foreach ($fornecedores as $f)
                        <option value="{{ $f->id }}">{{ $f->nome }}{{ $f->ativo ? '' : ' (inativo)' }}</option>
                    @endforeach
                </select>
                @error('fornecedor_id') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                @if ($fornecedores->isEmpty())
                    <p class="mt-1 text-sm text-amber-800">Cadastre um fornecedor ativo antes, em <a href="{{ route('gestor.fornecedores.novo') }}" class="font-semibold underline">Fornecedores</a>.</p>
                @endif
            </div>

            <div>
                <label for="valor_real" class="block text-sm font-medium text-zinc-800">Valor real (R$)</label>
                <input id="valor_real" type="text" inputmode="decimal" wire:model="valor_real" placeholder="1.234,56" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                @error('valor_real') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="valor_moedas" class="block text-sm font-medium text-zinc-800">Valor em moedas</label>
                <input id="valor_moedas" type="number" min="1" step="1" inputmode="numeric" wire:model="valor_moedas" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                @error('valor_moedas') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2 flex flex-wrap items-end gap-6">
                <label class="flex items-center gap-2 text-sm text-zinc-800">
                    <input type="checkbox" wire:model.live="controla_estoque" class="rounded border-zinc-300">
                    Controlar estoque
                </label>
                @if ($controla_estoque)
                    <div class="w-40">
                        <label for="estoque" class="block text-sm font-medium text-zinc-800">Quantidade</label>
                        <input id="estoque" type="number" min="0" step="1" wire:model="estoque" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                        @error('estoque') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                    </div>
                @endif
            </div>

            <div class="sm:col-span-2">
                <span class="block text-sm font-medium text-zinc-800">Foto</span>
                <div class="mt-2 flex flex-wrap items-center gap-4">
                    @if ($foto && ! $errors->has('foto'))
                        <p class="text-sm text-zinc-600">Nova foto escolhida: {{ $foto->getClientOriginalName() }} (será ajustada ao salvar).</p>
                    @elseif ($produto?->url_foto && ! $removerFoto)
                        <img src="{{ $produto->url_foto }}" alt="Foto atual" class="h-24 w-24 rounded object-cover">
                    @endif
                    <div>
                        <label for="foto" class="sr-only">Escolher foto</label>
                        <input id="foto" type="file" wire:model="foto" accept="image/jpeg,image/png,image/webp"
                               class="block text-sm file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-4 file:py-2 file:text-sm file:font-semibold">
                        <p class="mt-1 text-xs text-zinc-500">JPEG, PNG ou WebP, até 5 MB. A foto é ajustada para até 1200 px.</p>
                        <div wire:loading wire:target="foto" class="mt-1 text-xs text-zinc-600">Enviando…</div>
                    </div>
                    @if ($produto?->foto && ! $foto)
                        <label class="flex items-center gap-2 text-sm text-zinc-700">
                            <input type="checkbox" wire:model.live="removerFoto" class="rounded border-zinc-300"> Remover a foto
                        </label>
                    @endif
                </div>
                @error('foto') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 border-t border-zinc-200 px-6 py-4">
            <a href="{{ route('gestor.loja.index') }}" class="rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold hover:bg-zinc-50">Cancelar</a>
            <button type="submit" wire:loading.attr="disabled" class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro disabled:opacity-60 cursor-pointer">
                {{ $editando ? 'Salvar alterações' : 'Cadastrar' }}
            </button>
        </div>
    </form>
</div>
