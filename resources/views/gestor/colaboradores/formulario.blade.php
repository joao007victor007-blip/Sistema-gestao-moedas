<x-layouts::gestor :titulo="$user ? 'Editar colaborador' : 'Novo colaborador'" ativo="colaboradores">
    <livewire:gestor.colaboradores.formulario :user="$user" />
</x-layouts::gestor>
