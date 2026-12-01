<div>
    <x-gestor.abas-auditoria ativa="backups" />
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-zinc-600">Backup automático todos os dias às 03:00 (banco + fotos). Ficam guardados por {{ $dias }} dias. Baixe o mais recente uma vez por semana e guarde fora do servidor.</p>
        <button type="button" wire:click="gerarAgora" wire:loading.attr="disabled" class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro disabled:opacity-60 cursor-pointer">
            <span wire:loading.remove wire:target="gerarAgora">Gerar backup agora</span>
            <span wire:loading wire:target="gerarAgora">Gerando…</span>
        </button>
    </div>

    <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white shadow-sm">
        <table class="min-w-full text-sm">
            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-600">
                <tr><th class="px-4 py-3">Arquivo</th><th class="px-4 py-3">Data</th><th class="px-4 py-3 text-right">Tamanho</th><th class="px-4 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-zinc-100">
                @forelse ($backups as $b)
                    <tr wire:key="bkp-{{ $b['nome'] }}">
                        <td class="px-4 py-2 font-mono text-xs text-zinc-800">{{ $b['nome'] }}</td>
                        <td class="px-4 py-2 text-zinc-700">{{ $b['criado_em']->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-2 text-right text-zinc-700">{{ number_format($b['tamanho'] / 1024, 0, ',', '.') }} KB</td>
                        <td class="px-4 py-2 text-right"><a href="{{ route('gestor.auditoria.backups.baixar', ['arquivo' => $b['nome']]) }}" class="font-medium text-indigo-700 hover:underline">Baixar</a></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-8 text-center text-zinc-500">Nenhum backup ainda.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
