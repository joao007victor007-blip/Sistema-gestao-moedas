<div class="space-y-3">
    @forelse ($avisos as $aviso)
        @php $novo = in_array($aviso->id, $novos, true); @endphp
        <a href="{{ $aviso->link ?: route('inicio') }}" wire:key="aviso-{{ $aviso->id }}"
           @class(['flex items-start gap-3 rounded-2xl border p-4 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500', 'border-amber-300 bg-amber-50' => $novo, 'border-zinc-200 bg-white' => ! $novo])>
            <x-icone :nome="$aviso->tipo === 'moedas' ? 'moeda' : 'pedidos'" class="mt-0.5 h-7 w-7 text-zinc-700" />
            <div class="min-w-0 flex-1">
                <p class="text-zinc-900">
                    @if ($novo) <span class="mr-1 rounded bg-amber-400 px-2 py-0.5 text-sm font-bold text-amber-950">Novo</span> @endif
                    {{ $aviso->texto }}
                </p>
                <p class="mt-1 text-base text-zinc-600">{{ $aviso->created_at->format('d/m/Y H:i') }}</p>
            </div>
            <span aria-hidden="true" class="text-2xl text-zinc-400">›</span>
        </a>
    @empty
        <p class="rounded-2xl border border-zinc-200 bg-white p-8 text-center text-lg text-zinc-600">Você ainda não tem avisos.</p>
    @endforelse
</div>
