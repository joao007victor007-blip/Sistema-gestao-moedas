{{-- Mensagens de sucesso/erro dos componentes do Gestor Moedas. --}}
@props(['aviso' => null, 'erro' => null])

@if ($aviso)
    <div class="mb-4 flex items-start justify-between gap-3 rounded-md border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-900" role="status">
        <span>{{ $aviso }}</span>
    </div>
@endif

@if ($erro)
    <div class="mb-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">
        {{ $erro }}
    </div>
@endif
