<div class="space-y-6">
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    {{-- Tabela de ações --}}
    <section class="rounded-lg bg-white border border-zinc-200 shadow-sm">
        <header class="border-b border-zinc-200 px-5 py-4">
            <h2 class="text-base font-semibold text-zinc-900">Ações</h2>
            <p class="mt-1 text-sm text-zinc-600">Mudar um valor vale daqui em diante; o que já foi lançado não muda.</p>
        </header>

        <form wire:submit="criarAcao" class="grid gap-3 border-b border-zinc-100 px-5 py-4 sm:grid-cols-[1fr_auto_8rem_auto] sm:items-end">
            <div>
                <label for="novaNome" class="block text-xs font-medium text-zinc-700">Nome da nova ação</label>
                <input id="novaNome" type="text" wire:model="novaNome" maxlength="100" placeholder="Ex.: Advertência verbal"
                       class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>
            <div>
                <label for="novoTipo" class="block text-xs font-medium text-zinc-700">Tipo</label>
                <select id="novoTipo" wire:model="novoTipo" class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="credito">Crédito (+)</option>
                    <option value="debito">Débito (−)</option>
                </select>
            </div>
            <div>
                <label for="novoValor" class="block text-xs font-medium text-zinc-700">Moedas</label>
                <input id="novoValor" type="number" min="1" max="100000" step="1" inputmode="numeric" wire:model="novoValor"
                       class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>
            <button type="submit" class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro cursor-pointer">Adicionar</button>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-600">
                    <tr>
                        <th class="px-5 py-3">Ação</th>
                        <th class="px-5 py-3">Valor</th>
                        <th class="px-5 py-3">Situação</th>
                        <th class="px-5 py-3 text-right">Opções</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100">
                    @foreach ($acoes as $acao)
                        <tr wire:key="acao-{{ $acao->id }}">
                            @if ($editandoAcaoId === $acao->id)
                                <td class="px-5 py-3" colspan="4">
                                    <form wire:submit="salvarAcao" class="flex flex-wrap items-end gap-2">
                                        <div class="flex-1 min-w-48">
                                            <label for="editNome" class="block text-xs font-medium text-zinc-700">Nome</label>
                                            <input id="editNome" type="text" wire:model="editNome" maxlength="100" @disabled($acao->eDoSistema())
                                                   class="mt-1 block w-full rounded-md border-zinc-300 text-sm disabled:bg-zinc-100 focus:border-indigo-500 focus:ring-indigo-500">
                                        </div>
                                        @if ($acao->chave_sistema !== 'tempo_empresa')
                                            <div class="w-32">
                                                <label for="editValor" class="block text-xs font-medium text-zinc-700">Moedas</label>
                                                <input id="editValor" type="number" min="1" max="100000" step="1" wire:model="editValor"
                                                       class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                            </div>
                                        @endif
                                        <button type="submit" class="rounded-md bg-marca px-3 py-2 text-sm font-semibold text-white cursor-pointer">Salvar</button>
                                        <button type="button" wire:click="cancelarAcao" class="rounded-md border border-zinc-300 px-3 py-2 text-sm cursor-pointer">Cancelar</button>
                                    </form>
                                </td>
                            @else
                                <td class="px-5 py-3 text-zinc-900">
                                    {{ $acao->nome }}
                                    @if ($acao->eDoSistema())
                                        <span class="ml-2 rounded bg-zinc-100 px-2 py-0.5 text-xs text-zinc-600">sistema</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3 font-semibold {{ $acao->eCredito() ? 'text-entrada' : 'text-saida' }}">
                                    @if ($acao->chave_sistema === 'tempo_empresa')
                                        <span class="font-normal text-zinc-600">pelas faixas abaixo</span>
                                    @else
                                        {{ $acao->valor_formatado }}
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    <span @class(['rounded px-2 py-0.5 text-xs', 'bg-green-100 text-green-800' => $acao->ativa, 'bg-zinc-200 text-zinc-700' => ! $acao->ativa])>
                                        {{ $acao->ativa ? 'Ativa' : 'Inativa' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right whitespace-nowrap space-x-3">
                                    <button type="button" wire:click="editarAcao({{ $acao->id }})" class="font-medium text-indigo-700 hover:underline cursor-pointer">Editar</button>
                                    @unless ($acao->eDoSistema())
                                        <button type="button" wire:click="alternarAtiva({{ $acao->id }})" class="font-medium text-zinc-700 hover:underline cursor-pointer">
                                            {{ $acao->ativa ? 'Inativar' : 'Ativar' }}
                                        </button>
                                        @unless ($acao->usada)
                                            <button type="button" wire:click="excluirAcao({{ $acao->id }})" wire:confirm="Excluir a ação &quot;{{ $acao->nome }}&quot;?"
                                                    class="font-medium text-red-700 hover:underline cursor-pointer">Excluir</button>
                                        @endunless
                                    @endunless
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Faixas de Tempo de empresa --}}
        <section class="rounded-lg bg-white border border-zinc-200 shadow-sm">
            <header class="border-b border-zinc-200 px-5 py-4">
                <h2 class="text-base font-semibold text-zinc-900">Faixas de Tempo de empresa</h2>
                <p class="mt-1 text-sm text-zinc-600">No aniversário de admissão, vale a maior faixa alcançada.</p>
            </header>

            <form wire:submit="criarFaixa" class="flex flex-wrap items-end gap-2 border-b border-zinc-100 px-5 py-4">
                <div class="w-28">
                    <label for="faixaAnos" class="block text-xs font-medium text-zinc-700">A partir de (anos)</label>
                    <input id="faixaAnos" type="number" min="1" max="80" step="1" wire:model="faixaAnos"
                           class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div class="w-28">
                    <label for="faixaValor" class="block text-xs font-medium text-zinc-700">Moedas</label>
                    <input id="faixaValor" type="number" min="1" max="100000" step="1" wire:model="faixaValor"
                           class="mt-1 block w-full rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <button type="submit" class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro cursor-pointer">Adicionar</button>
            </form>

            <ul class="divide-y divide-zinc-100">
                @forelse ($faixas as $faixa)
                    <li class="flex items-center gap-3 px-5 py-3 text-sm" wire:key="faixa-{{ $faixa->id }}">
                        @if ($editandoFaixaId === $faixa->id)
                            <form wire:submit="salvarFaixa" class="flex flex-1 flex-wrap items-end gap-2">
                                <input type="number" min="1" max="80" wire:model="editFaixaAnos" aria-label="Anos"
                                       class="w-24 rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <input type="number" min="1" max="100000" wire:model="editFaixaValor" aria-label="Moedas"
                                       class="w-28 rounded-md border-zinc-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <button type="submit" class="rounded-md bg-marca px-3 py-2 text-sm font-semibold text-white cursor-pointer">Salvar</button>
                                <button type="button" wire:click="cancelarFaixa" class="rounded-md border border-zinc-300 px-3 py-2 text-sm cursor-pointer">Cancelar</button>
                            </form>
                        @else
                            <span class="flex-1 text-zinc-900">
                                A partir de {{ $faixa->anos_minimos }} {{ $faixa->anos_minimos === 1 ? 'ano' : 'anos' }}
                            </span>
                            <span class="font-semibold text-entrada">+{{ $faixa->valor }}</span>
                            <button type="button" wire:click="editarFaixa({{ $faixa->id }})" class="font-medium text-indigo-700 hover:underline cursor-pointer">Editar</button>
                            <button type="button" wire:click="excluirFaixa({{ $faixa->id }})" wire:confirm="Excluir a faixa de {{ $faixa->anos_minimos }} ano(s)?"
                                    class="font-medium text-red-700 hover:underline cursor-pointer">Excluir</button>
                        @endif
                    </li>
                @empty
                    <li class="px-5 py-6 text-sm text-zinc-500">Nenhuma faixa cadastrada: o Tempo de empresa não paga nada até o RH cadastrar.</li>
                @endforelse
            </ul>
        </section>

        {{-- Créditos automáticos --}}
        <section class="rounded-lg bg-white border border-zinc-200 shadow-sm">
            <header class="border-b border-zinc-200 px-5 py-4">
                <h2 class="text-base font-semibold text-zinc-900">Créditos automáticos</h2>
                <p class="mt-1 text-sm text-zinc-600">Rodam todos os dias às 06:00.</p>
            </header>
            <ul class="divide-y divide-zinc-100">
                @foreach ($automacoes as $chave => [$rotulo, $ligada])
                    <li class="flex items-center justify-between gap-3 px-5 py-4" wire:key="auto-{{ $chave }}">
                        <span class="text-sm text-zinc-900">{{ $rotulo }}</span>
                        <button type="button" wire:click="alternarAutomacao('{{ $chave }}')" role="switch" aria-checked="{{ $ligada ? 'true' : 'false' }}"
                                @class(['min-w-28 rounded-md px-3 py-2 text-sm font-semibold cursor-pointer', 'bg-green-700 text-white' => $ligada, 'bg-zinc-200 text-zinc-800' => ! $ligada])>
                            {{ $ligada ? 'Ligado' : 'Desligado' }}
                        </button>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</div>
