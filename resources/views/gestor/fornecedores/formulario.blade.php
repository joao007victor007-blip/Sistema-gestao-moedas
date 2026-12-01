<x-layouts::gestor :titulo="$fornecedor ? 'Editar fornecedor' : 'Novo fornecedor'" ativo="fornecedores">
    <livewire:gestor.fornecedores.formulario :fornecedor="$fornecedor" />
</x-layouts::gestor>
