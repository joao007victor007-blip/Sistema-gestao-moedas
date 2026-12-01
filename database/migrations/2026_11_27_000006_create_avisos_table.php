<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avisos dentro do painel do colaborador (ESCOPO seção 5). O colaborador não
 * recebe e-mail: tudo chega pelo sino. A tela do colaborador é da etapa 06.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avisos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // moedas | pedido | comentario
            $table->string('tipo', 30);
            $table->string('texto', 255);
            $table->string('link', 255)->nullable();
            $table->timestamp('lido_em')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'lido_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avisos');
    }
};
