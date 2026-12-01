<div wire:poll.60s>
    <x-gestor.abas-auditoria ativa="status" />

    <div class="grid gap-4 md:grid-cols-3">
        @foreach ($itens as $chave => $item)
            <section wire:key="status-{{ $chave }}" @class([
                'rounded-lg border-2 p-5 shadow-sm',
                'border-green-300 bg-green-50' => $item['situacao'] === 'ok',
                'border-amber-300 bg-amber-50' => $item['situacao'] === 'atencao',
                'border-red-400 bg-red-50' => $item['situacao'] === 'alerta',
            ])>
                <h2 class="text-sm font-semibold text-zinc-900">{{ $item['rotulo'] }}</h2>
                <p @class(['mt-2 text-lg font-bold', 'text-green-800' => $item['situacao'] === 'ok', 'text-amber-800' => $item['situacao'] === 'atencao', 'text-red-800' => $item['situacao'] === 'alerta'])>
                    {{ ['ok' => '✓ OK', 'atencao' => '! Atenção', 'alerta' => '✗ Atrasado'][$item['situacao']] }}
                </p>
                <p class="mt-1 text-sm text-zinc-700">
                    @if ($item['quando'])
                        Última execução: {{ $item['quando']->format('d/m/Y H:i') }} ({{ $item['quando']->diffForHumans() }})
                    @else
                        Nunca rodou.
                    @endif
                </p>
                <p class="mt-1 text-sm text-zinc-700">{{ $item['explicacao'] }}</p>
            </section>
        @endforeach
    </div>

    <p class="mt-4 text-sm text-zinc-600">
        Em produção, o Cron do cPanel roda <code class="rounded bg-zinc-100 px-1">php artisan schedule:run</code> a cada minuto; ele dispara a fila, a limpeza (02:30), o backup (03:00) e os créditos automáticos (06:00).
    </p>
</div>
