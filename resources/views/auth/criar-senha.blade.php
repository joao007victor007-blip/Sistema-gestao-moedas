{{-- Primeiro acesso do admin (S-20, S-21). --}}
<x-layouts::colaborador titulo="Criar minha senha">
    <div class="mx-auto max-w-md">
        <section class="rounded-2xl bg-white p-6 shadow-sm border border-zinc-200">
            <p class="text-zinc-700">
                Olá, {{ $user->primeiro_nome }}. Crie a sua senha de acesso ao <strong>Gestor Moedas</strong>.
            </p>

            <ul class="mt-4 list-disc pl-6 text-base text-zinc-700 space-y-1">
                <li>Pelo menos 12 caracteres</li>
                <li>Com letras e números</li>
                <li>Não pode ser uma senha que já vazou na internet</li>
            </ul>

            @if ($errors->any())
                <div class="mt-5 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-900" role="alert">
                    @foreach ($errors->all() as $erro)
                        <p>{{ $erro }}</p>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('primeira-senha.salvar', ['token' => $token]) }}" class="mt-6 space-y-5">
                @csrf

                {{-- Ajuda o gerenciador de senhas do navegador a associar a senha ao CPF. --}}
                <input type="hidden" name="cpf" value="{{ $user->cpf_mascarado }}" autocomplete="username">

                <div>
                    <label for="password" class="block font-semibold text-zinc-900">Nova senha</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" required minlength="12"
                           class="mt-2 block w-full min-h-12 rounded-lg border-zinc-400 text-lg focus:border-indigo-500 focus:ring-indigo-500">
                </div>

                <div>
                    <label for="password_confirmation" class="block font-semibold text-zinc-900">Repita a nova senha</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required
                           class="mt-2 block w-full min-h-12 rounded-lg border-zinc-400 text-lg focus:border-indigo-500 focus:ring-indigo-500">
                </div>

                <button type="submit"
                        class="flex w-full items-center justify-center min-h-12 rounded-lg bg-marca px-6 text-lg font-semibold text-white hover:bg-marca-claro focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 cursor-pointer">
                    Criar senha e entrar
                </button>
            </form>
        </section>
    </div>
</x-layouts::colaborador>
