{{-- Link de primeira senha já usado, vencido ou substituído (S-21, T-114). --}}
<x-layouts::colaborador titulo="Link inválido">
    <div class="mx-auto max-w-md">
        <section class="rounded-2xl bg-white p-6 shadow-sm border border-zinc-200">
            <p class="text-zinc-700">
                Este link não vale mais. Ele pode já ter sido usado, ter passado dos 7 dias
                ou ter sido trocado por um link mais novo.
            </p>
            <p class="mt-3 text-zinc-700">Peça a outro administrador para reenviar o link.</p>

            <a href="{{ route('login') }}"
               class="mt-6 flex w-full items-center justify-center min-h-12 rounded-lg bg-marca px-6 text-lg font-semibold text-white hover:bg-marca-claro focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                Ir para a tela de entrar
            </a>
        </section>
    </div>
</x-layouts::colaborador>
