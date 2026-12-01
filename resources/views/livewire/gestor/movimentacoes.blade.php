<div class="max-w-4xl space-y-6">
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    {{-- Modo --}}
    <div class="inline-flex rounded-md border border-zinc-300 bg-white p-1" role="tablist">
        <label @class(['cursor-pointer rounded px-4 py-2 text-sm font-semibold', 'bg-marca text-white' => $modo === 'um', 'text-zinc-700' => $modo !== 'um'])>
            <input type="radio" wire:model.live="modo" value="um" class="sr-only"> Um colaborador
        </label>
        <label @class(['cursor-pointer rounded px-4 py-2 text-sm font-semibold', 'bg-marca text-white' => $modo === 'lote', 'text-zinc-700' => $modo !== 'lote'])>
            <input type="radio" wire:model.live="modo" value="lote" class="sr-only"> Lote
        </label>
    </div>

    {{-- 1. Quem recebe --}}
    <section class="rounded-lg border border-zinc-200 bg-white shadow-sm">
        <header class="border-b border-zinc-200 px-5 py-4">
            <h2 class="text-base font-semibold text-zinc-900">1. Quem recebe</h2>
        </header>
        <div class="space-y-4 p-5">
            @if ($modo === 'lote')
                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="criterio" value="selecionados"> Escolher pessoas</label>
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="criterio" value="setor"> Um setor inteiro</label>
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="criterio" value="todos"> Todos os ativos</label>
                </div>
                @if ($criterio === 'setor')
                    <div class="max-w-xs">
                        <label for="setorId" class="block text-xs font-medium text-zinc-700">Setor</label>
                        <select id="setorId" wire:model.live="setorId" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                            <option value="">Escolha…</option>
                            @foreach ($setores as $s)
                                <option value="{{ $s->id }}">{{ $s->nome }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            @endif

            @if (($modo === 'um' && ! $colaborador) || ($modo === 'lote' && $criterio === 'selecionados'))
                <div class="relative max-w-lg">
                    <label for="busca" class="block text-xs font-medium text-zinc-700">Buscar por nome ou CPF completo</label>
                    <input id="busca" type="search" wire:model.live.debounce.300ms="busca" autocomplete="off"
                           class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    @if ($resultados->isNotEmpty())
                        <ul class="absolute z-10 mt-1 w-full divide-y divide-zinc-100 rounded-md border border-zinc-200 bg-white shadow-lg">
                            @foreach ($resultados as $r)
                                <li wire:key="res-{{ $r->id }}">
                                    <button type="button" wire:click="escolher({{ $r->id }})" class="flex w-full justify-between px-3 py-2 text-left text-sm hover:bg-zinc-50 cursor-pointer">
                                        <span class="text-zinc-900">{{ $r->nome }}</span>
                                        <span class="text-zinc-500">{{ $r->cpf_mascarado }} · {{ $r->cargo?->nome ?? 'Sem cargo' }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @elseif (mb_strlen(trim($busca)) >= 2)
                        <p class="mt-1 text-xs text-zinc-500">Nenhum colaborador ativo encontrado. Você não aparece na busca: ninguém lança moedas para si mesmo.</p>
                    @endif
                </div>
            @endif

            @if ($modo === 'um' && $colaborador)
                <div class="flex flex-wrap items-center justify-between gap-4 rounded-md bg-zinc-50 p-4">
                    <dl class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                        <div><dt class="inline text-zinc-500">Nome:</dt> <dd class="inline font-semibold text-zinc-900">{{ $colaborador->nome }}</dd></div>
                        <div><dt class="inline text-zinc-500">CPF:</dt> <dd class="inline font-mono">{{ $colaborador->cpf_mascarado }}</dd></div>
                        <div><dt class="inline text-zinc-500">Cargo:</dt> <dd class="inline">{{ $colaborador->cargo?->nome ?? '—' }}</dd></div>
                        <div><dt class="inline text-zinc-500">Setor:</dt> <dd class="inline">{{ $colaborador->setor?->nome ?? '—' }}</dd></div>
                        <div><dt class="inline text-zinc-500">Saldo atual:</dt> <dd @class(['inline font-bold', 'text-saida' => $saldoColaborador < 0])>{{ $saldoColaborador }} moedas</dd></div>
                    </dl>
                    <button type="button" wire:click="trocarColaborador" class="text-sm font-medium text-indigo-700 hover:underline cursor-pointer">Trocar</button>
                </div>
            @endif

            @if ($modo === 'lote' && $criterio === 'selecionados' && $escolhidos->isNotEmpty())
                <ul class="flex flex-wrap gap-2">
                    @foreach ($escolhidos as $e)
                        <li wire:key="esc-{{ $e->id }}" class="flex items-center gap-2 rounded-full bg-zinc-100 py-1 pl-3 pr-1 text-sm">
                            {{ $e->nome }}
                            <button type="button" wire:click="remover({{ $e->id }})" class="rounded-full px-2 text-zinc-500 hover:bg-zinc-200 cursor-pointer" aria-label="Remover {{ $e->nome }}">×</button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    {{-- 2. O quê --}}
    <section class="rounded-lg border border-zinc-200 bg-white shadow-sm">
        <header class="border-b border-zinc-200 px-5 py-4">
            <h2 class="text-base font-semibold text-zinc-900">2. Ação</h2>
        </header>
        <div class="space-y-4 p-5">
            <div class="max-w-md">
                <label for="acaoId" class="block text-xs font-medium text-zinc-700">Ação</label>
                <select id="acaoId" wire:model.live="acaoId" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    <option value="">Escolha…</option>
                    @foreach ($acoes as $a)
                        <option value="{{ $a->id }}">{{ $a->nome }} ({{ $a->valor_formatado }})</option>
                    @endforeach
                    <option value="outro">Outro motivo…</option>
                </select>
            </div>

            @if ($acaoId === 'outro')
                <div class="grid gap-4 sm:grid-cols-[10rem_8rem_1fr]">
                    <div>
                        <label for="outroTipo" class="block text-xs font-medium text-zinc-700">Tipo</label>
                        <select id="outroTipo" wire:model.live="outroTipo" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                            <option value="credito">Crédito (+)</option>
                            <option value="debito">Débito (−)</option>
                        </select>
                    </div>
                    <div>
                        <label for="outroValor" class="block text-xs font-medium text-zinc-700">Moedas</label>
                        <input id="outroValor" type="number" min="1" max="100000" step="1" wire:model.live.debounce.300ms="outroValor" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    </div>
                    <div>
                        <label for="outroMotivo" class="block text-xs font-medium text-zinc-700">Motivo (o colaborador vê)</label>
                        <input id="outroMotivo" type="text" maxlength="500" wire:model="outroMotivo" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    </div>
                </div>
            @endif

            @if ($valorPrevia !== null)
                <p @class(['text-lg font-bold', 'text-entrada' => $valorPrevia > 0, 'text-saida' => $valorPrevia < 0])>
                    {{ $valorPrevia > 0 ? '+' : '−' }}{{ abs($valorPrevia) }} moedas
                </p>
            @endif

            <div>
                <label for="observacao" class="block text-xs font-medium text-zinc-700">Observação <span class="font-normal text-zinc-500">(opcional)</span></label>
                <input id="observacao" type="text" maxlength="500" wire:model="observacao" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
            </div>
        </div>
    </section>

    {{-- 3. Prévia e confirmação --}}
    @if (! $emPrevia)
        <div class="flex justify-end">
            <button type="button" wire:click="verPrevia" class="rounded-md bg-marca px-5 py-2 text-sm font-semibold text-white hover:bg-marca-claro cursor-pointer">Ver prévia</button>
        </div>
    @else
        <section class="rounded-lg border-2 border-marca bg-white shadow-sm">
            <header class="border-b border-zinc-200 px-5 py-4">
                <h2 class="text-base font-semibold text-zinc-900">3. Confira antes de confirmar</h2>
            </header>
            <div class="space-y-3 p-5 text-sm">
                @php $qtd = $modo === 'um' ? 1 : ($lote ? $lote['destinatarios']->count() : 0); @endphp
                <p>
                    <span @class(['text-lg font-bold', 'text-entrada' => $valorPrevia > 0, 'text-saida' => $valorPrevia < 0])>{{ $valorPrevia > 0 ? '+' : '−' }}{{ abs($valorPrevia) }} moedas</span>
                    para <strong>{{ $qtd }}</strong> {{ $qtd === 1 ? 'colaborador' : 'colaboradores' }}
                    @if ($qtd > 1) (total {{ $valorPrevia > 0 ? '+' : '−' }}{{ abs($valorPrevia) * $qtd }}) @endif
                </p>

                @if ($modo === 'lote' && $lote)
                    @if ($lote['autor_retirado'])
                        <p class="rounded-md bg-amber-50 px-3 py-2 text-amber-900">Você foi retirado do lote: ninguém lança moedas para si mesmo.</p>
                    @endif
                    @if ($lote['inativos_ignorados'] > 0)
                        <p class="rounded-md bg-zinc-100 px-3 py-2 text-zinc-700">{{ $lote['inativos_ignorados'] }} inativo(s) não vão receber.</p>
                    @endif
                    <ul class="max-h-64 divide-y divide-zinc-100 overflow-y-auto rounded-md border border-zinc-200">
                        @foreach ($lote['destinatarios'] as $d)
                            <li wire:key="prev-{{ $d->id }}" class="flex justify-between px-3 py-2">
                                <span>{{ $d->nome }}</span>
                                <span class="text-zinc-500">{{ $d->cpf_mascarado }} · {{ $d->cargo?->nome ?? 'Sem cargo' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @elseif ($colaborador)
                    <p>Colaborador: <strong>{{ $colaborador->nome }}</strong> ({{ $colaborador->cpf_mascarado }}). Saldo depois: <strong>{{ $saldoColaborador + $valorPrevia }}</strong> moedas.</p>
                @endif

                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" wire:click="$set('emPrevia', false)" class="rounded-md border border-zinc-300 px-4 py-2 font-semibold cursor-pointer">Voltar</button>
                    <button type="button" wire:click="confirmar" wire:loading.attr="disabled" class="rounded-md bg-marca px-5 py-2 font-semibold text-white hover:bg-marca-claro disabled:opacity-60 cursor-pointer">Confirmar</button>
                </div>
            </div>
        </section>
    @endif
</div>
