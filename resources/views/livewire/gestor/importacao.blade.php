<div class="space-y-6" @if ($importacao?->status === 'processando') wire:poll.3s @endif>
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    @if (! $importacao || $importacao->status === 'cancelada')
        {{-- 1. Envio --}}
        <section class="rounded-lg border border-zinc-200 bg-white shadow-sm">
            <header class="border-b border-zinc-200 px-5 py-4">
                <h2 class="text-base font-semibold text-zinc-900">Enviar planilha de colaboradores</h2>
            </header>
            <div class="space-y-4 p-5 text-sm text-zinc-700">
                <p>
                    Colunas: <strong>nome completo, data de nascimento, data de admissão, cargo, celular, CPF e setor</strong>
                    (em qualquer ordem; maiúsculas e acentos não importam). Celular é opcional.
                    Na migração, inclua também a coluna <strong>Saldo</strong>.
                </p>
                <ul class="list-disc space-y-1 pl-5">
                    <li>Só arquivo .xlsx, até 5 MB e {{ number_format($maxLinhas, 0, ',', '.') }} linhas.</li>
                    <li>Datas como data do Excel ou texto dd/mm/aaaa. CPF com ou sem pontuação.</li>
                    <li>Remova os desligados antes de enviar. Nada é gravado antes de você confirmar a prévia.</li>
                </ul>

                <fieldset class="space-y-3">
                    <legend class="font-semibold text-zinc-900">Tipo de importação</legend>
                    <label @class(['flex cursor-pointer gap-3 rounded-md border p-3', 'border-marca bg-zinc-50' => $tipo === 'migracao', 'border-zinc-300' => $tipo !== 'migracao'])>
                        <input type="radio" wire:model.live="tipo" value="migracao" class="mt-1">
                        <span>
                            <strong>Migração da planilha antiga</strong> — para quem já tem moedas hoje.<br>
                            Inclua a coluna <strong>Saldo</strong> (vazia = 0; pode ser negativa). A pessoa entra com esse saldo e
                            <strong>não recebe</strong> Boas-vindas nem Aniversário. Aniversários e tempo de empresa anteriores à
                            importação não são pagos de novo.
                        </span>
                    </label>
                    <label @class(['flex cursor-pointer gap-3 rounded-md border p-3', 'border-marca bg-zinc-50' => $tipo === 'novos', 'border-zinc-300' => $tipo !== 'novos'])>
                        <input type="radio" wire:model.live="tipo" value="novos" class="mt-1">
                        <span>
                            <strong>Novos colaboradores</strong> — contratados depois que o sistema entrou no ar.<br>
                            Cada um recebe Boas-vindas e, se o aniversário deste ano já passou, Aniversário. Sem coluna Saldo.
                        </span>
                    </label>
                    @error('tipo') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                </fieldset>

                <form wire:submit="enviar" class="flex flex-wrap items-center gap-3">
                    <label for="arquivo" class="sr-only">Planilha .xlsx</label>
                    <input id="arquivo" type="file" wire:model="arquivo" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                           class="block text-sm file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-4 file:py-2 file:text-sm file:font-semibold">
                    <button type="submit" wire:loading.attr="disabled" wire:target="arquivo,enviar"
                            class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro disabled:opacity-60 cursor-pointer">
                        <span wire:loading.remove wire:target="enviar">Ler planilha</span>
                        <span wire:loading wire:target="enviar">Lendo…</span>
                    </button>
                    <button type="button" wire:click="baixarModelo" class="text-sm font-medium text-indigo-700 hover:underline cursor-pointer">Baixar modelo</button>
                </form>
                @error('arquivo') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
        </section>
    @elseif ($importacao->status === 'previa')
        {{-- 2. Prévia --}}
        <section class="rounded-lg border border-zinc-200 bg-white shadow-sm">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 px-5 py-4">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900">Prévia: {{ $importacao->nome_original }}</h2>
                    <p class="text-sm text-zinc-600">
                        <span class="rounded bg-zinc-200 px-2 py-0.5 text-xs font-semibold text-zinc-800">{{ $importacao->eMigracao() ? 'Migração da planilha antiga' : 'Novos colaboradores' }}</span>
                        {{ $importacao->total_linhas }} linhas lidas ·
                        <span class="font-semibold text-entrada">{{ $importacao->totalProntos() }} prontas</span> ·
                        <span class="font-semibold text-saida">{{ $importacao->totalRecusadosPrevia() }} recusadas</span>
                        @if ($importacao->eMigracao())
                            · saldo total das prontas: <strong>{{ $importacao->somaSaldos() }}</strong> moedas
                        @endif
                    </p>
                </div>
                <div class="flex gap-3">
                    <button type="button" wire:click="cancelar" class="rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold cursor-pointer">Cancelar</button>
                    <button type="button" wire:click="confirmar" @disabled($importacao->totalProntos() === 0)
                            wire:confirm="{{ $importacao->eMigracao()
                                ? 'Criar '.$importacao->totalProntos().' colaborador(es) com o saldo da planilha? Cada um recebe login e senha @CPF, sem créditos de entrada.'
                                : 'Criar '.$importacao->totalProntos().' colaborador(es)? Cada um recebe login, senha @CPF e as moedas de entrada.' }}"
                            class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro disabled:opacity-50 cursor-pointer">
                        Confirmar importação ({{ $importacao->totalProntos() }})
                    </button>
                </div>
            </header>

            @if ($importacao->cargos_novos || $importacao->setores_novos)
                <div class="border-b border-zinc-100 px-5 py-4 text-sm">
                    <p class="font-medium text-zinc-800">Serão criados junto:</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($importacao->cargos_novos ?? [] as $nome)
                            <span class="rounded bg-indigo-50 px-2 py-1 text-indigo-900">Cargo: {{ $nome }}</span>
                        @endforeach
                        @foreach ($importacao->setores_novos ?? [] as $nome)
                            <span class="rounded bg-amber-50 px-2 py-1 text-amber-900">Setor: {{ $nome }}</span>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($importacao->recusados)
                <div class="border-b border-zinc-100">
                    <h3 class="px-5 pt-4 text-sm font-semibold text-saida">Recusadas (corrija na planilha e envie de novo)</h3>
                    <div class="overflow-x-auto">
                        <table class="mt-2 min-w-full text-sm">
                            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-600">
                                <tr><th class="px-5 py-2">Linha</th><th class="px-5 py-2">Nome</th><th class="px-5 py-2">CPF</th><th class="px-5 py-2">Motivo</th></tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100">
                                @foreach ($importacao->recusados as $r)
                                    <tr wire:key="rec-{{ $r['linha'] }}">
                                        <td class="px-5 py-2 text-zinc-700">{{ $r['linha'] }}</td>
                                        <td class="px-5 py-2 text-zinc-900">{{ $r['nome'] }}</td>
                                        <td class="px-5 py-2 font-mono text-zinc-700">{{ $r['cpf'] }}</td>
                                        <td class="px-5 py-2 text-red-800">{{ implode('; ', $r['motivos']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($importacao->prontos)
                <div>
                    <h3 class="px-5 pt-4 text-sm font-semibold text-entrada">Prontas</h3>
                    <div class="overflow-x-auto">
                        <table class="mt-2 min-w-full text-sm">
                            <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-600">
                                <tr><th class="px-5 py-2">Linha</th><th class="px-5 py-2">Nome</th><th class="px-5 py-2">CPF</th><th class="px-5 py-2">Cargo</th><th class="px-5 py-2">Setor</th><th class="px-5 py-2">Nascimento</th><th class="px-5 py-2">Admissão</th>@if ($importacao->eMigracao())<th class="px-5 py-2 text-right">Saldo</th>@endif</tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100">
                                @foreach (array_slice($importacao->prontos, 0, 100) as $p)
                                    <tr wire:key="ok-{{ $p['linha'] }}">
                                        <td class="px-5 py-2 text-zinc-700">{{ $p['linha'] }}</td>
                                        <td class="px-5 py-2 text-zinc-900">{{ $p['nome'] }}</td>
                                        <td class="px-5 py-2 font-mono text-zinc-700">{{ \App\Support\Cpf::mascarar($p['cpf']) }}</td>
                                        <td class="px-5 py-2 text-zinc-700">{{ $p['cargo'] }}</td>
                                        <td class="px-5 py-2 text-zinc-700">{{ $p['setor'] }}</td>
                                        <td class="px-5 py-2 text-zinc-700">{{ \Illuminate\Support\Carbon::parse($p['data_nascimento'])->format('d/m/Y') }}</td>
                                        <td class="px-5 py-2 text-zinc-700">{{ \Illuminate\Support\Carbon::parse($p['data_admissao'])->format('d/m/Y') }}</td>
                                        @if ($importacao->eMigracao())
                                            <td @class(['px-5 py-2 text-right font-semibold', 'text-saida' => ($p['saldo'] ?? 0) < 0, 'text-zinc-900' => ($p['saldo'] ?? 0) >= 0])>
                                                {{ ($p['saldo'] ?? 0) < 0 ? '−'.abs($p['saldo']) : ($p['saldo'] ?? 0) }}
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($importacao->totalProntos() > 100)
                        <p class="px-5 py-3 text-sm text-zinc-500">Mostrando as 100 primeiras de {{ $importacao->totalProntos() }} linhas prontas.</p>
                    @endif
                </div>
            @endif
        </section>
    @elseif ($importacao->status === 'processando')
        {{-- 3. Processando --}}
        <section class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm">
            <h2 class="text-base font-semibold text-zinc-900">Criando colaboradores…</h2>
            @php $pct = $importacao->totalProntos() ? intdiv($importacao->processadas * 100, $importacao->totalProntos()) : 0; @endphp
            <p class="mt-2 text-sm text-zinc-700">{{ $importacao->processadas }} de {{ $importacao->totalProntos() }} linhas ({{ $pct }}%).</p>
            <div class="mt-3 h-3 w-full overflow-hidden rounded bg-zinc-200" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
                <div class="h-3 bg-green-700" style="width: {{ $pct }}%"></div>
            </div>
            <p class="mt-3 text-xs text-zinc-500">A tela atualiza sozinha. Pode fechar e voltar depois: o processamento continua.</p>
        </section>
    @else
        {{-- 4. Concluída --}}
        <section class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm">
            <h2 class="text-base font-semibold text-zinc-900">Importação concluída: {{ $importacao->nome_original }}</h2>
            <p class="mt-2 text-sm text-zinc-700">
                <span class="font-semibold text-entrada">{{ $importacao->criados }} colaborador(es) criado(s)</span> ·
                <span class="font-semibold text-saida">{{ $importacao->totalRecusados() }} recusado(s)</span>
            </p>
            @if ($resultadosRecusados->isNotEmpty())
                <ul class="mt-3 list-disc pl-5 text-sm text-red-800">
                    @foreach ($resultadosRecusados as $r)
                        <li>Linha {{ $r->linha }} ({{ $r->nome }}): {{ $r->motivo }}</li>
                    @endforeach
                </ul>
            @endif
            <div class="mt-4 flex flex-wrap gap-3">
                <button type="button" wire:click="baixarRelatorio({{ $importacao->id }})" class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro cursor-pointer">Baixar relatório .xlsx</button>
                <button type="button" wire:click="novaImportacao" class="rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold cursor-pointer">Nova importação</button>
            </div>
        </section>
    @endif

    {{-- Histórico --}}
    @if ($historico->isNotEmpty())
        <section class="rounded-lg border border-zinc-200 bg-white shadow-sm">
            <header class="border-b border-zinc-200 px-5 py-4">
                <h2 class="text-base font-semibold text-zinc-900">Últimas importações</h2>
            </header>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-600">
                        <tr><th class="px-5 py-2">Data</th><th class="px-5 py-2">Arquivo</th><th class="px-5 py-2">Por</th><th class="px-5 py-2">Criados</th><th class="px-5 py-2">Situação</th><th class="px-5 py-2"></th></tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        @foreach ($historico as $h)
                            <tr wire:key="hist-{{ $h->id }}">
                                <td class="px-5 py-2 text-zinc-700">{{ $h->created_at->format('d/m/Y H:i') }}</td>
                                <td class="px-5 py-2 text-zinc-900">{{ $h->nome_original }}</td>
                                <td class="px-5 py-2 text-zinc-700">{{ $h->autor?->primeiro_nome }}</td>
                                <td class="px-5 py-2 text-zinc-700">{{ $h->criados }}</td>
                                <td class="px-5 py-2 text-zinc-700">{{ $h->status === 'concluida' ? 'Concluída' : 'Processando' }}</td>
                                <td class="px-5 py-2 text-right">
                                    @if ($h->status === 'concluida')
                                        <button type="button" wire:click="baixarRelatorio({{ $h->id }})" class="font-medium text-indigo-700 hover:underline cursor-pointer">Relatório</button>
                                    @else
                                        <button type="button" wire:click="abrir({{ $h->id }})" class="font-medium text-indigo-700 hover:underline cursor-pointer">Acompanhar</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
