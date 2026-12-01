<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fornecedores e o modelo de fluxo de entrega (ESCOPO seção 4).
 *
 * fornecedor_etapas guarda só as etapas intermediárias. A última etapa,
 * "Entregue ao colaborador", é fixa: o sistema sempre a acrescenta no fim
 * (Fornecedor::ETAPA_FINAL), então ela nunca pode ser removida nem movida.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fornecedores', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 150)->unique();
            $table->string('contato_nome', 150)->nullable();
            $table->string('telefone', 20)->nullable();
            $table->string('email', 255)->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('fornecedor_etapas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fornecedor_id')->constrained('fornecedores')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordem');
            $table->string('nome', 100);
            $table->timestamps();

            $table->unique(['fornecedor_id', 'ordem']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fornecedor_etapas');
        Schema::dropIfExists('fornecedores');
    }
};
