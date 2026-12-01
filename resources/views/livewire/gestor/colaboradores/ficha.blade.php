<div class="space-y-6">
    <x-gestor.mensagens :aviso="$aviso" :erro="$erro" />

    <div class="flex flex-wrap items-center gap-3">
        <a href="{{ route('gestor.colaboradores.index') }}" class="text-sm font-medium text-indigo-700 hover:underline">← Colaboradores</a>
        <span @class(['rounded px-2 py-0.5 text-xs', 'bg-green-100 text-green-800' => $user->ativo, 'bg-zinc-200 text-zinc-700' => ! $user->ativo])>
            {{ $user->ativo ? 'Ativo' : 'Inativo' }}
        </span>
        @if ($user->is_admin)
            <span class="rounded bg-marca px-2 py-0.5 text-xs text-white">Admin</span>
        @endif
        @if ($eVoce)
            <span class="rounded bg-indigo-100 px-2 py-0.5 text-xs text-indigo-800">Você</span>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Dados --}}
        <section class="lg:col-span-2 rounded-lg border border-zinc-200 bg-white shadow-sm">
            <header class="flex items-center justify-between border-b border-zinc-200 px-5 py-4">
                <h2 class="text-base font-semibold text-zinc-900">{{ $user->nome }}</h2>
                <a href="{{ route('gestor.colaboradores.editar', $user) }}" class="text-sm font-semibold text-indigo-700 hover:underline">Editar</a>
            </header>
            <dl class="grid gap-x-6 gap-y-4 p-5 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-zinc-500">CPF</dt>
                    <dd class="font-mono text-zinc-900">{{ \App\Support\Cpf::formatar($user->cpf) }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Celular</dt>
                    <dd class="text-zinc-900">{{ $user->celular ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Nascimento</dt>
                    <dd class="text-zinc-900">{{ $user->data_nascimento->format('d/m/Y') }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Admissão</dt>
                    <dd class="text-zinc-900">{{ $user->data_admissao->format('d/m/Y') }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Cargo</dt>
                    <dd class="text-zinc-900">{{ $user->cargo?->nome ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Setor</dt>
                    <dd class="text-zinc-900">{{ $user->setor?->nome ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">E-mail</dt>
                    <dd class="text-zinc-900">{{ $user->email ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Senha</dt>
                    <dd class="text-zinc-900">
                        @if ($user->is_admin) Senha própria de admin
                        @elseif ($user->senha_padrao) @ + CPF (padrão)
                        @else Trocada pela pessoa
                        @endif
                    </dd>
                </div>
                @unless ($user->ativo)
                    <div class="sm:col-span-2 rounded-md bg-zinc-50 p-3">
                        <dt class="text-zinc-500">Inativado em {{ $user->inativado_em?->format('d/m/Y') }}</dt>
                        <dd class="text-zinc-900">{{ $user->motivo_inativacao }}</dd>
                    </div>
                @endunless
            </dl>
        </section>

        {{-- Saldo resumido --}}
        <section class="rounded-lg border border-zinc-200 bg-white shadow-sm">
            <header class="flex items-center justify-between border-b border-zinc-200 px-5 py-4">
                <h2 class="text-base font-semibold text-zinc-900">Moedas</h2>
                <a href="{{ route('gestor.saldos.historico', $user) }}" class="text-sm font-semibold text-indigo-700 hover:underline">Ver histórico</a>
            </header>
            <dl class="divide-y divide-zinc-100 text-sm">
                <div class="flex justify-between px-5 py-3"><dt class="text-zinc-600">Atual</dt><dd class="text-lg font-bold text-zinc-900">{{ $saldo->atual }}</dd></div>
                <div class="flex justify-between px-5 py-3"><dt class="text-zinc-600">Acumulado</dt><dd class="text-entrada font-semibold">+{{ $saldo->acumulado }}</dd></div>
                <div class="flex justify-between px-5 py-3"><dt class="text-zinc-600">Usado</dt><dd class="text-saida font-semibold">−{{ $saldo->usado }}</dd></div>
                <div class="flex justify-between px-5 py-3"><dt class="text-zinc-600">Reservado</dt><dd class="text-zinc-900">{{ $saldo->reservado }}</dd></div>
                <div class="flex justify-between px-5 py-3"><dt class="text-zinc-600">Disponível para trocar</dt><dd class="font-semibold text-zinc-900">{{ $saldo->disponivel() }}</dd></div>
            </dl>
        </section>
    </div>

    {{-- Ações --}}
    <section class="rounded-lg border border-zinc-200 bg-white shadow-sm">
        <header class="border-b border-zinc-200 px-5 py-4">
            <h2 class="text-base font-semibold text-zinc-900">Ações</h2>
        </header>

        <div class="flex flex-wrap gap-3 p-5">
            @if ($user->ativo)
                @unless ($eVoce)
                    <button type="button" wire:click="abrir('inativar')" class="rounded-md border border-red-300 px-4 py-2 text-sm font-semibold text-red-800 hover:bg-red-50 cursor-pointer">Inativar</button>
                @endunless
            @else
                <button type="button" wire:click="abrir('reativar')" class="rounded-md border border-green-400 px-4 py-2 text-sm font-semibold text-green-800 hover:bg-green-50 cursor-pointer">Reativar</button>
            @endif

            @if ($user->ativo && ! $user->is_admin)
                <button type="button" wire:click="abrir('admin')" class="rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 cursor-pointer">Marcar como admin</button>
                @unless ($user->senha_padrao)
                    <button type="button" wire:click="voltarSenhaPadrao" wire:confirm="Voltar a senha de {{ $user->primeiro_nome }} para @ + CPF? As sessões abertas dela serão encerradas."
                            class="rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 cursor-pointer">Voltar senha para @CPF</button>
                @endunless
            @endif

            @if ($user->is_admin)
                @if ($user->ativo)
                    <button type="button" wire:click="reenviarLink" wire:confirm="Enviar um novo link de senha? O link anterior deixa de valer."
                            class="rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 cursor-pointer">Reenviar link de senha</button>
                @endif
                @unless ($eVoce)
                    <button type="button" wire:click="desmarcarAdmin" wire:confirm="Retirar o perfil de admin de {{ $user->primeiro_nome }}?"
                            class="rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-800 hover:bg-zinc-50 cursor-pointer">Retirar perfil de admin</button>
                @endunless
            @endif
        </div>

        @if ($painel === 'inativar')
            <form wire:submit="inativar" class="space-y-4 border-t border-zinc-200 p-5">
                <p class="text-sm text-zinc-700">O acesso será bloqueado na hora e o saldo ficará congelado (não zera).</p>
                @if ($pedidosEmAberto->isNotEmpty())
                    <div class="rounded-md border border-amber-300 bg-amber-50 p-4 text-sm">
                        <p class="font-semibold text-amber-900">Pedidos em aberto que serão cancelados:</p>
                        <ul class="mt-2 space-y-3">
                            @foreach ($pedidosEmAberto as $r)
                                <li wire:key="aberto-{{ $r->id }}">
                                    <span class="font-medium text-zinc-900">{{ $r->produto->nome }}</span>
                                    — {{ $r->preco_moedas }} moedas · {{ $r->valor_real_formatado }} ·
                                    {{ $r->status === 'pendente' ? 'pendente (a reserva será liberada)' : 'aprovado em '.$r->aprovado_em->format('d/m/Y') }}
                                    @if ($r->status === 'aprovado')
                                        <fieldset class="mt-1 flex flex-wrap items-center gap-4">
                                            <legend class="sr-only">A compra já foi feita?</legend>
                                            <span class="text-zinc-800">A compra já foi feita?</span>
                                            <label class="flex items-center gap-1"><input type="radio" wire:model="comprasRealizadas.{{ $r->id }}" value="sim"> Sim (continua contando no orçamento)</label>
                                            <label class="flex items-center gap-1"><input type="radio" wire:model="comprasRealizadas.{{ $r->id }}" value="nao"> Não (o orçamento e o estoque voltam)</label>
                                        </fieldset>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-amber-900">Nos pedidos aprovados, as moedas voltam ao saldo congelado (estorno).</p>
                    </div>
                @endif
                <div class="grid gap-4 sm:grid-cols-[12rem_1fr]">
                    <div>
                        <label for="dataInativacao" class="block text-sm font-medium text-zinc-800">Data</label>
                        <input id="dataInativacao" type="date" wire:model="dataInativacao" max="{{ now()->toDateString() }}" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    </div>
                    <div>
                        <label for="motivoInativacao" class="block text-sm font-medium text-zinc-800">Motivo</label>
                        <input id="motivoInativacao" type="text" wire:model="motivoInativacao" maxlength="500" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    </div>
                </div>
                <div class="flex gap-3">
                    <button type="submit" class="rounded-md bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800 cursor-pointer">Confirmar inativação</button>
                    <button type="button" wire:click="fechar" class="rounded-md border border-zinc-300 px-4 py-2 text-sm cursor-pointer">Cancelar</button>
                </div>
            </form>
        @elseif ($painel === 'reativar')
            <form wire:submit="reativar" class="space-y-4 border-t border-zinc-200 p-5">
                <p class="text-sm text-zinc-700">O acesso volta a funcionar e o saldo volta a valer. Não há novo crédito de Boas-vindas.</p>
                <div class="max-w-xs">
                    <label for="novaAdmissao" class="block text-sm font-medium text-zinc-800">Data de admissão</label>
                    <input id="novaAdmissao" type="date" wire:model="novaAdmissao" max="{{ now()->toDateString() }}" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    <p class="mt-1 text-xs text-zinc-500">Altere se for uma recontratação.</p>
                </div>
                <div class="flex gap-3">
                    <button type="submit" class="rounded-md bg-green-700 px-4 py-2 text-sm font-semibold text-white hover:bg-green-800 cursor-pointer">Confirmar reativação</button>
                    <button type="button" wire:click="fechar" class="rounded-md border border-zinc-300 px-4 py-2 text-sm cursor-pointer">Cancelar</button>
                </div>
            </form>
        @elseif ($painel === 'admin')
            <form wire:submit="marcarAdmin" class="space-y-4 border-t border-zinc-200 p-5">
                <p class="text-sm text-zinc-700">
                    A pessoa receberá por e-mail um link para criar a senha de admin (vale 7 dias).
                    A partir daqui, a senha @CPF deixa de funcionar para ela.
                </p>
                <div class="max-w-md">
                    <label for="emailAdmin" class="block text-sm font-medium text-zinc-800">E-mail corporativo</label>
                    <input id="emailAdmin" type="email" wire:model="emailAdmin" maxlength="255" class="mt-1 block w-full rounded-md border-zinc-300 text-sm">
                    @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div class="flex gap-3">
                    <button type="submit" class="rounded-md bg-marca px-4 py-2 text-sm font-semibold text-white hover:bg-marca-claro cursor-pointer">Marcar como admin e enviar link</button>
                    <button type="button" wire:click="fechar" class="rounded-md border border-zinc-300 px-4 py-2 text-sm cursor-pointer">Cancelar</button>
                </div>
            </form>
        @endif
    </section>
</div>
