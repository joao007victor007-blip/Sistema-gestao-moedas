{{-- Tela de login única (colaborador e admin). Linguagem simples, pensada para celular. --}}
<x-layouts::colaborador titulo="Entrar">
    <div class="mx-auto max-w-md">
        <section class="rounded-2xl bg-white p-6 shadow-sm border border-zinc-200">
            <p class="text-zinc-700">Use o seu CPF e a sua senha.</p>

            @if ($errors->any())
                <div class="mt-5 flex gap-3 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-900" role="alert">
                    <span aria-hidden="true" class="font-bold">!</span>
                    <div>
                        @foreach ($errors->all() as $erro)
                            <p>{{ $erro }}</p>
                        @endforeach
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('login.entrar') }}" class="mt-6 space-y-5" novalidate>
                @csrf

                <div>
                    <label for="cpf" class="block font-semibold text-zinc-900">CPF</label>
                    <input id="cpf" name="cpf" type="text" inputmode="numeric" autocomplete="username"
                           value="{{ old('cpf') }}" required autofocus
                           placeholder="000.000.000-00"
                           x-data x-mask="999.999.999-99"
                           class="mt-2 block w-full min-h-12 rounded-lg border-zinc-400 text-lg tracking-wide focus:border-indigo-500 focus:ring-indigo-500">
                </div>

                <div x-data="{ ver: false }">
                    <label for="senha" class="block font-semibold text-zinc-900">Senha</label>
                    <div class="mt-2 flex gap-2">
                        <input id="senha" name="senha" type="password" :type="ver ? 'text' : 'password'"
                               autocomplete="current-password" required
                               class="block w-full min-h-12 rounded-lg border-zinc-400 text-lg focus:border-indigo-500 focus:ring-indigo-500">
                        <button type="button" x-on:click="ver = ! ver" x-cloak
                                class="shrink-0 min-h-12 px-4 rounded-lg border border-zinc-400 bg-white font-semibold text-zinc-800 hover:bg-zinc-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                :aria-pressed="ver.toString()">
                            <span x-text="ver ? 'Esconder' : 'Mostrar'">Mostrar</span>
                        </button>
                    </div>
                </div>

                <label for="manter_conectado" class="flex items-center gap-3 min-h-12 cursor-pointer">
                    <input id="manter_conectado" name="manter_conectado" type="checkbox" value="1"
                           @checked(old('manter_conectado'))
                           class="h-6 w-6 rounded border-zinc-400 text-marca focus:ring-indigo-500">
                    <span>Me mantenha conectado</span>
                </label>

                <button type="submit"
                        class="flex w-full items-center justify-center min-h-12 rounded-lg bg-marca px-6 text-lg font-semibold text-white hover:bg-marca-claro focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 cursor-pointer">
                    Entrar
                </button>
            </form>
        </section>

        <p class="mt-6 text-center text-zinc-600">Esqueceu a senha? Fale com o RH.</p>
    </div>
</x-layouts::colaborador>
