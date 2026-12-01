<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faixas de Tempo de empresa (ESCOPO 2.4): "a partir de N anos = X moedas".
 * Os valores são cadastrados pelo RH na tela Valores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faixas_tempo_empresa', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anos_minimos')->unique();
            $table->unsignedInteger('valor');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faixas_tempo_empresa');
    }
};
