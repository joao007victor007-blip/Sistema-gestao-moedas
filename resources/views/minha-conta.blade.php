{{-- Minha conta: os próprios dados (sem editar, S-55), troca de senha opcional (S-26) e sair. --}}
<x-layouts::colaborador titulo="Minha conta" ativo="conta">
    <div class="space-y-6 max-w-2xl">

        <section class="rounded-2xl bg-white p-6 shadow-sm border border-zinc-200">
            <h2 class="text-xl font-bold text-marca">Meus dados</h2>
            <dl class="mt-4 divide-y divide-zinc-200">
                <div class="py-3 sm:flex sm:gap-4">
                    <dt class="font-semibold text-zinc-600 sm:w-32">Nome</dt>
                    <dd class="text-zinc-900">{{ $user->nome }}</dd>
                </div>
                <div class="py-3 sm:flex sm:gap-4">
                    <dt class="font-semibold text-zinc-600 sm:w-32">CPF</dt>
                    <dd class="text-zinc-900">{{ $user->cpf_mascarado }}</dd>
                </div>
                <div class="py-3 sm:flex sm:gap-4">
                    <dt class="font-semibold text-zinc-600 sm:w-32">Cargo</dt>
                    <dd class="text-zinc-900">{{ $user->cargo?->nome ?? 'Não informado' }}</dd>
                </div>
                <div class="py-3 sm:flex sm:gap-4">
                    <dt class="font-semibold text-zinc-600 sm:w-32">Setor</dt>
                    <dd class="text-zinc-900">{{ $user->setor?->nome ?? 'Não informado' }}</dd>
                </div>
            </dl>
            <p class="mt-3 text-base text-zinc-600">Algum dado errado? Fale com o RH.</p>
        </section>

        <section class="rounded-2xl bg-white p-6 shadow-sm border border-zinc-200">
            <h2 class="text-xl font-bold text-marca">Trocar senha</h2>
            <p class="mt-2 text-zinc-700">
                @if ($user->isAdmin())
                    A senha precisa ter pelo menos 12 caracteres, com letras e números.
                @else
                    Trocar a senha é opcional. A nova senha precisa ter pelo menos 8 caracteres.
                @endif
            </p>

            @if ($errors->senha->any())
                <div class="mt-5 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-900" role="alert">
                    @foreach ($errors->senha->all() as $erro)
                        <p>{{ $erro }}</p>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('minha-conta.senha') }}" class="mt-5 space-y-5">
                @csrf
                @method('PUT')

                <input type="hidden" name="cpf" value="{{ $user->cpf_mascarado }}" autocomplete="username">

                <div>
                    <label for="senha_atual" class="block font-semibold text-zinc-900">Senha atual</label>
                    <input id="senha_atual" name="senha_atual" type="password" autocomplete="current-password" required
                           class="mt-2 block w-full min-h-12 rounded-lg border-zinc-400 text-lg focus:border-indigo-500 focus:ring-indigo-500">
                </div>

                <div>
                    <label for="password" class="block font-semibold text-zinc-900">Nova senha</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" required
                           class="mt-2 block w-full min-h-12 rounded-lg border-zinc-400 text-lg focus:border-indigo-500 focus:ring-indigo-500">
                </div>

                <div>
                    <label for="password_confirmation" class="block font-semibold text-zinc-900">Repita a nova senha</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required
                           class="mt-2 block w-full min-h-12 rounded-lg border-zinc-400 text-lg focus:border-indigo-500 focus:ring-indigo-500">
                </div>

                <button type="submit"
                        class="flex w-full sm:w-auto items-center justify-center min-h-12 rounded-lg bg-marca px-6 text-lg font-semibold text-white hover:bg-marca-claro focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 cursor-pointer">
                    Trocar senha
                </button>
            </form>
        </section>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit"
                    class="flex w-full items-center justify-center min-h-12 rounded-lg border-2 border-zinc-400 bg-white px-6 text-lg font-semibold text-zinc-800 hover:bg-zinc-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 cursor-pointer">
                Sair
            </button>
        </form>
    </div>
</x-layouts::colaborador>
