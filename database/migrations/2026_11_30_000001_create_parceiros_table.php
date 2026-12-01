<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Parceiros (decisão do responsável em 30/11/2026): cadastro só informativo
 * (convênios e benefícios), sem ligação com moedas. Cadastrado pelo DP no
 * Gestor e mostrado ao colaborador no Início e na tela "Nossos parceiros".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parceiros', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 150)->unique();
            // Frase curta mostrada no card (ex.: "15% de desconto em óculos").
            $table->string('beneficio', 100);
            // Informações da parceria (opcional): como usar, regras, contato.
            $table->text('informacoes')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->index(['ativo', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parceiros');
    }
};
