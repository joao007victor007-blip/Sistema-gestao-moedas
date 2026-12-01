<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Importação da planilha de colaboradores (ESCOPO seção 6).
 *
 * - importacoes: uma por arquivo enviado (prévia, processamento e totais).
 * - importacao_resultados: o resultado de cada linha confirmada, gravado na
 *   MESMA transação que cria o colaborador (o relatório nunca fica diferente
 *   do que foi gravado, mesmo se o processamento for interrompido).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('importacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('nome_original', 255);
            // Arquivo em storage/app/private/importacoes. Nulo depois de apagado (S-47).
            $table->string('arquivo', 255)->nullable();
            $table->enum('status', ['previa', 'processando', 'concluida', 'cancelada']);
            $table->unsignedInteger('total_linhas')->default(0);
            // Prévia: linhas prontas (dados normalizados), recusadas (linha e motivos),
            // cargos e setores que serão criados.
            $table->json('prontos')->nullable();
            $table->json('recusados')->nullable();
            $table->json('cargos_novos')->nullable();
            $table->json('setores_novos')->nullable();
            // Andamento da confirmação: quantas linhas prontas já foram processadas.
            $table->unsignedInteger('processadas')->default(0);
            $table->unsignedInteger('criados')->default(0);
            $table->timestamp('confirmada_em')->nullable();
            $table->timestamp('concluida_em')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('importacao_resultados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('importacao_id')->constrained('importacoes')->cascadeOnDelete();
            $table->unsignedInteger('linha');
            $table->string('nome', 150);
            $table->string('cpf_mascarado', 14);
            $table->enum('resultado', ['criado', 'recusado']);
            $table->string('motivo', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['importacao_id', 'linha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('importacao_resultados');
        Schema::dropIfExists('importacoes');
    }
};
