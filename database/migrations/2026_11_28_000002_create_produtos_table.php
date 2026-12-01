<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Produtos da loja (ESCOPO seção 4). O pedido congela o preço do momento
 * (etapa 05): mudar o produto nunca altera pedidos já feitos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produtos', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 150);
            $table->string('descricao', 300)->nullable();
            $table->foreignId('fornecedor_id')->constrained('fornecedores')->restrictOnDelete();
            $table->decimal('valor_real', 10, 2);
            $table->unsignedInteger('valor_moedas');
            // Nome do arquivo em storage/app/private/produtos (S-50). Nulo = sem foto.
            $table->string('foto', 60)->nullable();
            $table->boolean('controla_estoque')->default(false);
            $table->unsignedInteger('estoque')->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->index(['ativo', 'valor_moedas']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produtos');
    }
};
