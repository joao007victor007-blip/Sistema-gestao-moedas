<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Configurações simples (chave/valor). Por enquanto, os interruptores dos
 * créditos automáticos (ESCOPO 2.3), ligados por padrão.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracoes', function (Blueprint $table) {
            $table->id();
            $table->string('chave', 60)->unique();
            $table->string('valor', 255);
            $table->timestamps();
        });

        $agora = now();
        DB::table('configuracoes')->insert([
            ['chave' => 'credito_aniversario', 'valor' => '1', 'created_at' => $agora, 'updated_at' => $agora],
            ['chave' => 'credito_tempo_empresa', 'valor' => '1', 'created_at' => $agora, 'updated_at' => $agora],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('configuracoes');
    }
};
