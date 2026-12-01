<div class="space-y-3">
    <p class="text-zinc-700">Descontos e benefícios para quem trabalha na Construtora Horizonte. Toque no parceiro para ver como usar.</p>

    @forelse ($parceiros as $p)
        <details id="parceiro-{{ $p->id }}" wire:key="parc-{{ $p->id }}" class="group rounded-2xl border border-zinc-200 bg-white shadow-sm open:border-marca">
            <summary class="flex min-h-16 cursor-pointer items-center gap-4 p-4">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xl font-bold text-marca" aria-hidden="true">
                    {{ mb_strtoupper(mb_substr($p->nome, 0, 1)) }}
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-lg font-bold text-zinc-900">{{ $p->nome }}</span>
                    <span class="block text-base text-zinc-700">{{ $p->beneficio }}</span>
                </span>
                @if ($p->informacoes)
                    <span aria-hidden="true" class="text-2xl text-zinc-400 transition group-open:rotate-90">›</span>
                @endif
            </summary>
            @if ($p->informacoes)
                <div class="border-t border-zinc-200 px-4 py-4 text-base leading-relaxed whitespace-pre-line text-zinc-800">{{ $p->informacoes }}</div>
            @endif
        </details>
    @empty
        <p class="rounded-2xl border border-zinc-200 bg-white p-8 text-center text-lg text-zinc-600">Em breve teremos parceiros por aqui.</p>
    @endforelse
</div>
