<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orçamento mensal em R$ (ESCOPO 2.6, item 4). Mês sem cadastro = orçamento zero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orcamentos', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('ano');
            $table->unsignedTinyInteger('mes');
            $table->decimal('valor', 10, 2);
            $table->timestamps();

            $table->unique(['ano', 'mes']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orcamentos');
    }
};
