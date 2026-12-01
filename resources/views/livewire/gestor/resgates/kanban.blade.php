<div wire:poll.60s class="space-y-4">
    <x-gestor.mensagens :aviso="$aviso" :erro="$abertoId ? null : $erro" />

    {{-- Orçamento do mês --}}
    <dl class="grid gap-3 sm:grid-cols-3">
        @foreach ([['Orçamento de '.$mesAtual, $orcamentoMes['valor']], ['Usado', $orcamentoMes['usado']], ['Disponível', $orcamentoMes['disponivel']]] as [$rotulo, $valor])
            <div class="rounded-lg border border-zinc-200 bg-white p-4 shadow-sm">
                <dt class="text-xs uppercase tracking-wide text-zinc-500">{{ $rotulo }}</dt>
                <dd class="mt-1 text-xl font-bold text-zinc-900">{{ \App\Support\Dinheiro::formatar($valor) }}</dd>
            </div>
        @endforeach
    </dl>

    {{-- Filtros --}}
    <div class="grid gap-3 rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-5">
        <div>
            <label for="setor" class="block text-xs font-medium text-zinc-700">Setor</label>
            <select id="setor" wire:model.live="setor" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="">Todos</option>
                @foreach ($setores as $s) <option value="{{ $s->id }}">{{ $s->nome }}</option> @endforeach
            </select>
        </div>
        <div>
            <label for="fornecedor" class="block text-xs font-medium text-zinc-700">Fornecedor</label>
            <select id="fornecedor" wire:model.live="fornecedor" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                <option value="">Todos</option>
                @foreach ($fornecedores as $f) <option value="{{ $f->id }}">{{ $f->nome }}</option> @endforeach
            </select>
        </div>
        <div>
            <label for="inicio" class="block text-xs font-medium text-zinc-700">Pedidos de</label>
            <input id="inicio" type="date" wire:model.live="inicio" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
        </div>
        <div>
            <label for="fim" class="block text-xs font-medium text-zinc-700">até</label>
            <input id="fim" type="date" wire:model.live="fim" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
        </div>
        <label class="flex items-end gap-2 pb-2 text-sm text-zinc-700">
            <input type="checkbox" wire:model.live="mostrarTodos" class="rounded border-zinc-300">
            Ver todos os entregues e encerrados (não só os últimos 30 dias)
        </label>
    </div>

    {{-- Colunas --}}
    <div class="grid gap-4 overflow-x-auto pb-2 lg:grid-cols-5" style="min-width: 0">
        @php
            $colunas = [
                ['Pendentes', 'Cabem no orçamento', $pendentes, true],
                ['Aguardando orçamento', 'Não cabem no disponível do mês', $aguardando, true],
                ['Em entrega', 'Aprovados', $emEntrega, false],
                ['Entregues', $mostrarTodos ? 'Todos' : 'Últimos 30 dias', $entregues, false],
                ['Reprovados e cancelados', $mostrarTodos ? 'Todos' : 'Últimos 30 dias', $encerrados, false],
            ];
        @endphp
        @foreach ($colunas as [$titulo, $subtitulo, $itens, $daFila])
            <section class="min-w-64 rounded-lg bg-zinc-200/60 p-3">
                <header class="mb-3 flex items-baseline justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-zinc-900">{{ $titulo }}</h2>
                        <p class="text-xs text-zinc-600">{{ $subtitulo }}</p>
                    </div>
                    <span class="rounded-full bg-white px-2 py-0.5 text-xs font-bold text-zinc-700">{{ count($itens) }}</span>
                </header>
                <div class="space-y-2">
                    @forelse ($itens as $item)
                        @if ($daFila)
                            <x-gestor.card-resgate :resgate="$item['resgate']" :posicao="$item['posicao']" :sugerido="$item['sugerido']" :cabe="$item['cabe']" />
                        @else
                            <x-gestor.card-resgate :resgate="$item" />
                        @endif
                    @empty
                        <p class="py-4 text-center text-xs text-zinc-500">Nenhum pedido.</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>

    {{-- Detalhe do resgate --}}
    @if ($aberto)
        <div class="fixed inset-0 z-40 flex justify-end bg-black/30" wire:key="painel-{{ $aberto->id }}">
            <button type="button" class="flex-1 cursor-default" wire:click="fechar" aria-label="Fechar"></button>
            <aside class="h-full w-full max-w-xl overflow-y-auto bg-white shadow-xl" role="dialog" aria-modal="true" aria-label="Pedido de {{ $aberto->user->nome }}">
                <header class="sticky top-0 flex items-start justify-between gap-3 border-b border-zinc-200 bg-white px-5 py-4">
                    <div>
                        <h2 class="text-lg font-bold text-zinc-900">{{ $aberto->produto->nome }}</h2>
                        <p class="text-sm text-zinc-600">{{ $aberto->user->nome }} · {{ $aberto->user->cpf_mascarado }} · {{ $aberto->user->setor?->nome ?? '—' }}</p>
                    </div>
                    <button type="button" wire:click="fechar" class="rounded-md px-3 py-1 text-sm font-semibold text-zinc-600 hover:bg-zinc-100 cursor-pointer">Fechar</button>
                </header>

                <div class="space-y-5 p-5 text-sm">
                    <x-gestor.mensagens :aviso="null" :erro="$erro" />

                    <dl class="grid grid-cols-2 gap-3">
                        <div><dt class="text-zinc-500">Situação</dt><dd class="font-semibold text-zinc-900">
                            @switch($aberto->status)
                                @case('pendente') {{ $filaDoAberto && ! $filaDoAberto['cabe'] ? 'Aguardando orçamento' : 'Pendente' }} @break
                                @case('aprovado') Em entrega @break
                                @case('entregue') Entregue @break
                                @case('reprovado') Reprovado @break
                                @default Cancelado
                            @endswitch
                        </dd></div>
                        <div><dt class="text-zinc-500">Fornecedor</dt><dd class="text-zinc-900">{{ $aberto->produto->fornecedor->nome }}</dd></div>
                        <div><dt class="text-zinc-500">Preço (congelado)</dt><dd class="font-semibold text-moeda">{{ $aberto->preco_moedas }} moedas</dd></div>
                        <div><dt class="text-zinc-500">Valor real</dt><dd class="text-zinc-900">{{ $aberto->valor_real_formatado }}</dd></div>
                        <div><dt class="text-zinc-500">Pedido em</dt><dd class="text-zinc-900">{{ $aberto->solicitado_em->format('d/m/Y H:i') }}</dd></div>
                        @if ($filaDoAberto)
                            <div><dt class="text-zinc-500">Fila</dt><dd class="text-zinc-900">{{ $filaDoAberto['posicao'] }}º {{ $filaDoAberto['sugerido'] ? '(sugerido)' : '' }}</dd></div>
                        @endif
                        @if ($aberto->aprovado_em)
                            <div><dt class="text-zinc-500">Aprovado</dt><dd class="text-zinc-900">{{ $aberto->aprovado_em->format('d/m/Y') }} por {{ $aberto->aprovador?->primeiro_nome }}</dd></div>
                        @endif
                        @if ($aberto->status === 'reprovado')
                            <div class="col-span-2"><dt class="text-zinc-500">Motivo da reprovação</dt><dd class="text-zinc-900">{{ $aberto->motivo_reprovacao }}</dd></div>
                        @endif
                        @if ($aberto->status === 'cancelado')
                            <div class="col-span-2"><dt class="text-zinc-500">Cancelamento</dt><dd class="text-zinc-900">
                                {{ $aberto->motivo_cancelamento }}
                                @if ($aberto->compra_realizada !== null) · compra {{ $aberto->compra_realizada ? 'já feita' : 'não feita' }} @endif
                            </dd></div>
                        @endif
                    </dl>

                    @if ($eMeu)
                        <p class="rounded-md bg-indigo-50 px-3 py-2 text-indigo-900">Este é o seu próprio pedido: outro admin precisa cuidar dele.</p>
                    @endif

                    {{-- Ações do pendente --}}
                    @if ($aberto->status === 'pendente' && ! $eMeu)
                        <section class="space-y-3 rounded-md border border-zinc-200 p-4">
                            <button type="button" wire:click="aprovar" wire:confirm="Aprovar o pedido? {{ $aberto->preco_moedas }} moedas serão descontadas e {{ $aberto->valor_real_formatado }} sairão do orçamento de {{ $mesAtual }}."
                                    @disabled($filaDoAberto && ! $filaDoAberto['cabe'])
                                    class="w-full rounded-md bg-green-700 px-4 py-2 font-semibold text-white hover:bg-green-800 disabled:opacity-50 cursor-pointer">
                                Aprovar
                            </button>
                            @if ($filaDoAberto && ! $filaDoAberto['cabe'])
                                <p class="text-xs text-amber-800">Não cabe no orçamento disponível de {{ $mesAtual }}. Aumente o orçamento ou aguarde o próximo mês.</p>
                            @endif
                            <form wire:submit="reprovar" class="space-y-2">
                                <label for="motivoReprovacao" class="block text-xs font-medium text-zinc-700">Motivo da reprovação (o colaborador vê)</label>
                                <input id="motivoReprovacao" type="text" maxlength="500" wire:model="motivoReprovacao" class="block w-full rounded-md border-zinc-300 text-sm">
                                <button type="submit" class="w-full rounded-md border border-red-300 px-4 py-2 font-semibold text-red-800 hover:bg-red-50 cursor-pointer">Reprovar</button>
                            </form>
                        </section>
                    @endif

                    {{-- Etapas --}}
                    @if ($aberto->etapas->isNotEmpty())
                        <section>
                            <h3 class="mb-2 font-semibold text-zinc-900">Etapas da entrega</h3>
                            @php
                                $proxima = $aberto->proximaEtapa();
                                $finalId = $aberto->etapas->last()->id;
                                $entregaOrdem = $aberto->etapaEntrega()?->ordem;
                                $ultimaResolvidaId = $aberto->etapas->filter(fn ($e) => $e->resolvida())->last()?->id;
                            @endphp
                            @if ($aberto->status === 'aprovado' && $aberto->foiEntregueAoColaborador())
                                <p class="mb-2 rounded-md bg-green-50 px-3 py-2 text-green-900">Já entregue ao colaborador em {{ $aberto->entregue_em->format('d/m/Y') }}. Faltam etapas internas para encerrar o pedido.</p>
                            @endif
                            <ol class="space-y-2">
                                @foreach ($aberto->etapas as $etapa)
                                    <li wire:key="etapa-{{ $etapa->id }}" @class(['rounded-md border p-3', 'border-green-300 bg-green-50' => $etapa->concluida_em, 'border-zinc-200 bg-zinc-50 text-zinc-500' => $etapa->pulada, 'border-indigo-300' => $proxima?->id === $etapa->id])>
                                        @if ($renomeandoEtapaId === $etapa->id)
                                            <form wire:submit="renomearEtapa" class="flex gap-2">
                                                <input type="text" wire:model="nomeEtapa" maxlength="100" aria-label="Novo nome da etapa" class="block w-full rounded-md border-zinc-300 text-sm">
                                                <button type="submit" class="rounded-md bg-marca px-3 py-1 text-white cursor-pointer">Salvar</button>
                                            </form>
                                        @else
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <span>
                                                    {{ $etapa->concluida_em ? '✓' : ($etapa->pulada ? '↷' : '○') }}
                                                    <span @class(['font-medium', 'line-through' => $etapa->pulada])>{{ $etapa->nome }}</span>
                                                    @if ($etapa->e_entrega)
                                                        <span class="ml-1 rounded bg-green-100 px-1.5 py-0.5 text-[11px] font-semibold text-green-900">entrega</span>
                                                    @elseif ($entregaOrdem !== null && $etapa->ordem > $entregaOrdem)
                                                        <span class="ml-1 rounded bg-zinc-100 px-1.5 py-0.5 text-[11px] text-zinc-600">interna</span>
                                                    @endif
                                                    @if ($etapa->concluida_em)
                                                        <span class="text-xs text-zinc-600">— {{ $etapa->concluida_em->format('d/m/Y H:i') }} por {{ $etapa->concluidaPor?->primeiro_nome }}</span>
                                                    @elseif ($etapa->pulada)
                                                        <span class="text-xs">(pulada)</span>
                                                    @endif
                                                </span>
                                                @if ($aberto->status === 'aprovado' && ! $eMeu && ! $etapa->concluida_em && ! $etapa->pulada)
                                                    <span class="flex gap-2 text-xs">
                                                        @if ($proxima?->id === $etapa->id)
                                                            <button type="button" wire:click="concluirEtapa({{ $etapa->id }})" class="rounded bg-green-700 px-2 py-1 font-semibold text-white cursor-pointer">Concluir</button>
                                                        @endif
                                                        @unless ($etapa->e_entrega)
                                                            <button type="button" wire:click="editarEtapa({{ $etapa->id }})" class="font-medium text-indigo-700 hover:underline cursor-pointer">Renomear</button>
                                                            @if ($etapa->id !== $finalId)
                                                                <button type="button" wire:click="pularEtapa({{ $etapa->id }})" wire:confirm="Pular a etapa &quot;{{ $etapa->nome }}&quot; neste pedido?" class="font-medium text-zinc-700 hover:underline cursor-pointer">Pular</button>
                                                            @endif
                                                        @endunless
                                                    </span>
                                                @elseif (in_array($aberto->status, ['aprovado', 'entregue'], true) && ! $eMeu && $ultimaResolvidaId === $etapa->id)
                                                    <button type="button" wire:click="desfazerEtapa({{ $etapa->id }})"
                                                            wire:confirm="Desfazer a etapa &quot;{{ $etapa->nome }}&quot;?{{ $etapa->e_entrega ? ' O pedido volta a ficar como não entregue para o colaborador.' : '' }}"
                                                            class="text-xs font-medium text-amber-800 hover:underline cursor-pointer">Desfazer</button>
                                                @endif
                                            </div>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                            @if ($aberto->status === 'aprovado' && ! $eMeu)
                                <form wire:submit="incluirEtapa" class="mt-2 flex gap-2">
                                    <input type="text" wire:model="novaEtapa" maxlength="100" placeholder="Incluir etapa só neste pedido" aria-label="Nova etapa" class="block w-full rounded-md border-zinc-300 text-sm">
                                    <button type="submit" class="shrink-0 rounded-md border border-zinc-300 px-3 py-1 font-semibold hover:bg-zinc-50 cursor-pointer">Incluir</button>
                                </form>
                                <p class="mt-1 text-xs text-zinc-500">{{ $aberto->foiEntregueAoColaborador() ? 'Entra no fim, como etapa interna.' : 'Entra logo antes de "Entregue ao colaborador".' }}</p>
                            @endif
                        </section>
                    @endif

                    {{-- Cancelar pedido aprovado (ainda não entregue) --}}
                    @if ($aberto->status === 'aprovado' && ! $aberto->foiEntregueAoColaborador() && ! $eMeu)
                        <section class="rounded-md border border-red-200 p-4">
                            <h3 class="font-semibold text-red-900">Cancelar pedido</h3>
                            <p class="mt-1 text-xs text-zinc-600">Ex.: o colaborador desistiu. As moedas voltam para ele, e ele pode fazer outro pedido na hora (cancelado não conta no limite de 3 meses).</p>
                            <form wire:submit="cancelarAprovado" class="mt-3 space-y-3">
                                <div>
                                    <label for="motivoCancelamento" class="block text-xs font-medium text-zinc-700">Motivo (o colaborador vê)</label>
                                    <input id="motivoCancelamento" type="text" maxlength="500" wire:model="motivoCancelamento" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                                </div>
                                <fieldset class="space-y-1 text-sm">
                                    <legend class="text-xs font-medium text-zinc-700">A compra já foi feita?</legend>
                                    <label class="flex items-center gap-2"><input type="radio" wire:model="compraRealizada" value="nao"> Não: o valor volta para o orçamento e o estoque volta</label>
                                    <label class="flex items-center gap-2"><input type="radio" wire:model="compraRealizada" value="sim"> Sim: continua contando no orçamento</label>
                                </fieldset>
                                <button type="submit" wire:confirm="Cancelar este pedido aprovado? As moedas voltam para o colaborador."
                                        class="w-full rounded-md border border-red-400 px-4 py-2 font-semibold text-red-800 hover:bg-red-50 cursor-pointer">Cancelar pedido</button>
                            </form>
                        </section>
                    @endif

                    {{-- Comentários --}}
                    <section>
                        <h3 class="mb-2 font-semibold text-zinc-900">Comentários</h3>
                        <ul class="space-y-2">
                            @forelse ($aberto->comentarios as $c)
                                <li wire:key="com-{{ $c->id }}" @class(['rounded-md p-3', 'bg-amber-50 border border-amber-200' => $c->interno, 'bg-zinc-50 border border-zinc-200' => ! $c->interno])>
                                    <div class="flex justify-between text-xs text-zinc-600">
                                        <span>{{ $c->autor->primeiro_nome }} · {{ $c->created_at->format('d/m/Y H:i') }} @if ($c->etapa) · {{ $c->etapa->nome }} @endif</span>
                                        <span class="font-semibold">{{ $c->interno ? 'Nota interna' : 'Visível ao colaborador' }}</span>
                                    </div>
                                    <p class="mt-1 text-zinc-900">{{ $c->texto }}</p>
                                </li>
                            @empty
                                <li class="text-xs text-zinc-500">Nenhum comentário.</li>
                            @endforelse
                        </ul>
                        @unless ($eMeu)
                            <form wire:submit="comentar" class="mt-3 space-y-2">
                                <label for="comentario" class="sr-only">Comentário</label>
                                <textarea id="comentario" wire:model="comentario" maxlength="500" rows="2" class="block w-full rounded-md border-zinc-300 text-sm" placeholder="Escreva um comentário"></textarea>
                                <div class="flex flex-wrap items-center gap-3">
                                    <label class="flex items-center gap-2 text-xs text-zinc-700"><input type="checkbox" wire:model="comentarioInterno" class="rounded border-zinc-300"> Nota interna (só admins)</label>
                                    @if ($aberto->etapas->isNotEmpty())
                                        <select wire:model="comentarioEtapaId" aria-label="Etapa do comentário" class="rounded-md border-zinc-300 text-xs">
                                            <option value="">Sem etapa</option>
                                            @foreach ($aberto->etapas as $e) <option value="{{ $e->id }}">{{ $e->nome }}</option> @endforeach
                                        </select>
                                    @endif
                                    <button type="submit" class="ml-auto rounded-md bg-marca px-3 py-1.5 text-xs font-semibold text-white cursor-pointer">Comentar</button>
                                </div>
                            </form>
                        @endunless
                    </section>
                </div>
            </aside>
        </div>
    @endif
</div>
