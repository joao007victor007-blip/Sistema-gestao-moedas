<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabela de valores (ESCOPO 2.4). O valor é sempre positivo; o tipo define o sinal.
 * As três ações do sistema nascem aqui (valem também em produção).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acoes', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 100)->unique();
            $table->enum('tipo', ['credito', 'debito']);
            $table->unsignedInteger('valor');
            // boas_vindas, aniversario ou tempo_empresa; nulo para as ações criadas pelo RH.
            $table->string('chave_sistema', 30)->nullable()->unique();
            $table->boolean('ativa')->default(true);
            $table->timestamps();
        });

        $agora = now();
        DB::table('acoes')->insert([
            ['nome' => 'Boas-vindas', 'tipo' => 'credito', 'valor' => 50, 'chave_sistema' => 'boas_vindas', 'ativa' => true, 'created_at' => $agora, 'updated_at' => $agora],
            ['nome' => 'Aniversário', 'tipo' => 'credito', 'valor' => 20, 'chave_sistema' => 'aniversario', 'ativa' => true, 'created_at' => $agora, 'updated_at' => $agora],
            // O valor de Tempo de empresa vem das faixas (faixas_tempo_empresa).
            ['nome' => 'Tempo de empresa', 'tipo' => 'credito', 'valor' => 0, 'chave_sistema' => 'tempo_empresa', 'ativa' => true, 'created_at' => $agora, 'updated_at' => $agora],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('acoes');
    }
};
