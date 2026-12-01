<div class="max-w-3xl">
    <form wire:submit="salvar" class="rounded-lg border border-zinc-200 bg-white shadow-sm" novalidate>
        <div class="grid gap-5 p-6 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="nome" class="block text-sm font-medium text-zinc-800">Nome completo</label>
                <input id="nome" type="text" wire:model="nome" maxlength="150" autocomplete="off"
                       class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                @error('nome') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="cpf" class="block text-sm font-medium text-zinc-800">CPF</label>
                <input id="cpf" type="text" inputmode="numeric" wire:model="cpf" x-mask="999.999.999-99" placeholder="000.000.000-00" autocomplete="off"
                       class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                @error('cpf') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="celular" class="block text-sm font-medium text-zinc-800">Celular <span class="font-normal text-zinc-500">(opcional)</span></label>
                <input id="celular" type="text" inputmode="numeric" wire:model="celular" x-mask="(99) 99999-9999" placeholder="(00) 00000-0000" autocomplete="off"
                       class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                @error('celular') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="data_nascimento" class="block text-sm font-medium text-zinc-800">Data de nascimento</label>
                <input id="data_nascimento" type="date" wire:model="data_nascimento" max="{{ now()->toDateString() }}"
                       class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                @error('data_nascimento') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="data_admissao" class="block text-sm font-medium text-zinc-800">Data de admissão</label>
                <input id="data_admissao" type="date" wire:model="data_admissao" max="{{ now()->toDateString() }}"
                       class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                @error('data_admissao') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="cargo_id" class="block text-sm font-medium text-zinc-800">Cargo</label>
                <select id="cargo_id" wire:model="cargo_id" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    <option value="">Escolha…</option>
                    @foreach ($cargos as $c)
                        <option value="{{ $c->id }}">{{ $c->nome }}</option>
                    @endforeach
                </select>
                @error('cargo_id') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="setor_id" class="block text-sm font-medium text-zinc-800">Setor</label>
                <select id="setor_id" wire:model="setor_id" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    <option value="">Escolha…</option>
                    @foreach ($setores as $s)
                        <option value="{{ $s->id }}">{{ $s->nome }}</option>
                    @endforeach
                </select>
                @error('setor_id') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="email" class="block text-sm font-medium text-zinc-800">
                    E-mail corporativo
                    <span class="font-normal text-zinc-500">{{ $exigeEmail ? '(obrigatório para admin)' : '(só para admins)' }}</span>
                </label>
                <input id="email" type="email" wire:model="email" maxlength="255" autocomplete="off"
                       class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            @if ($cargos->isEmpty() || $setores->isEmpty())
                <p class="sm:col-span-2 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    Cadastre pelo menos um cargo e um setor em <a href="{{ route('gestor.cargos-setores') }}" class="font-semibold underline">Cargos e setores</a>.
                </p>
            @endif

            @unless ($editando)
                <p class="sm:col-span-2 text-sm text-zinc-600">
                    Ao cadastrar, a pessoa recebe as moedas de Boas-vindas e, se o aniversário deste ano já passou, as de Aniversário.
                    A senha de acesso é @ seguido dos números do CPF.
                </p>
            @endunless
        </div>

        <div class="flex items-center justify-end gap-3 border-t border-zinc-200 px-6 py-4">
            <a href="{{ $editando ? route('gestor.colaboradores.ficha', $userId) : route('gestor.colaboradores.index') }}"
               class="rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50">Cancelar</a>
            <button type="submit" wire:loading.attr="disabled"
                    class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro disabled:opacity-60 cursor-pointer">
                {{ $editando ? 'Salvar alterações' : 'Cadastrar' }}
            </button>
        </div>
    </form>
</div>
