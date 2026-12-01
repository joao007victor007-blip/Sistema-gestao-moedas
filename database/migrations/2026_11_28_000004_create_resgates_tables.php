<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resgates (trocas de moedas), etapas de entrega e comentários (ESCOPO 2.6 e 8.1).
 *
 * "Aguardando orçamento" NÃO é um status gravado: é um pendente cujo valor
 * real não cabe no disponível do mês atual (calculado na hora).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resgates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('produto_id')->constrained('produtos')->restrictOnDelete();
            // S-42: preço congelado no momento do pedido.
            $table->unsignedInteger('preco_moedas');
            $table->decimal('valor_real', 10, 2);
            $table->enum('status', ['pendente', 'aprovado', 'entregue', 'reprovado', 'cancelado']);
            $table->timestamp('solicitado_em');
            $table->timestamp('aprovado_em')->nullable();
            $table->foreignId('aprovado_por')->nullable()->constrained('users')->restrictOnDelete();
            // Mês do orçamento consumido (o da aprovação).
            $table->unsignedSmallInteger('orcamento_ano')->nullable();
            $table->unsignedTinyInteger('orcamento_mes')->nullable();
            $table->timestamp('reprovado_em')->nullable();
            $table->foreignId('reprovado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motivo_reprovacao', 500)->nullable();
            $table->timestamp('cancelado_em')->nullable();
            $table->foreignId('cancelado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motivo_cancelamento', 500)->nullable();
            // Só no cancelamento por desligamento de um pedido aprovado.
            $table->boolean('compra_realizada')->nullable();
            $table->timestamp('entregue_em')->nullable();
            $table->timestamps();

            $table->index(['status', 'solicitado_em']);
            $table->index(['user_id', 'status']);
            $table->index(['orcamento_ano', 'orcamento_mes', 'status']);
        });

        Schema::create('resgate_etapas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resgate_id')->constrained('resgates')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordem');
            $table->string('nome', 100);
            $table->timestamp('concluida_em')->nullable();
            $table->foreignId('concluida_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('pulada')->default(false);
            $table->timestamps();

            $table->index(['resgate_id', 'ordem']);
        });

        Schema::create('resgate_comentarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resgate_id')->constrained('resgates')->cascadeOnDelete();
            $table->foreignId('resgate_etapa_id')->nullable()->constrained('resgate_etapas')->nullOnDelete();
            $table->foreignId('autor_id')->constrained('users')->restrictOnDelete();
            $table->string('texto', 500);
            // true = nota interna (só admins); false = visível ao colaborador.
            $table->boolean('interno')->default(false);
            $table->timestamps();
        });

        // A chave estrangeira que ficou pendente desde a etapa 02.
        Schema::table('movimentacoes', function (Blueprint $table) {
            $table->foreign('resgate_id')->references('id')->on('resgates')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('movimentacoes', function (Blueprint $table) {
            $table->dropForeign(['resgate_id']);
        });
        Schema::dropIfExists('resgate_comentarios');
        Schema::dropIfExists('resgate_etapas');
        Schema::dropIfExists('resgates');
    }
};
