<x-layouts::gestor :titulo="$produto ? 'Editar produto' : 'Novo produto'" ativo="loja">
    <livewire:gestor.loja.formulario :produto="$produto" />
</x-layouts::gestor>
