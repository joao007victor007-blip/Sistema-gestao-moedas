{{-- Abas da área de Auditoria: Registros, Status do sistema e Backups. --}}
@props(['ativa'])

<nav class="mb-4 flex flex-wrap gap-2" aria-label="Auditoria">
    @foreach (['registros' => ['Registros', 'gestor.auditoria.index'], 'status' => ['Status do sistema', 'gestor.auditoria.status'], 'backups' => ['Backups', 'gestor.auditoria.backups']] as $chave => [$rotulo, $rota])
        <a href="{{ route($rota) }}" @if ($ativa === $chave) aria-current="page" @endif
           @class(['rounded-md px-4 py-2 text-sm font-semibold', 'bg-marca text-white' => $ativa === $chave, 'bg-white text-zinc-700 border border-zinc-300 hover:bg-zinc-50' => $ativa !== $chave])>
            {{ $rotulo }}
        </a>
    @endforeach
</nav>
