<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O extrato (ESCOPO 2.1 e 8.1). O saldo é SEMPRE a soma desta tabela.
 * Movimentações nunca são alteradas nem apagadas: erro se corrige com estorno (S-35).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimentacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // Inteiro com sinal: positivo = entrada, negativo = saída.
            $table->integer('valor');
            $table->enum('origem', ['acao', 'outro_motivo', 'resgate', 'estorno', 'sistema']);
            $table->foreignId('acao_id')->nullable()->constrained('acoes')->restrictOnDelete();
            $table->string('descricao', 255);
            $table->string('observacao', 500)->nullable();
            // Nulo = Sistema.
            $table->foreignId('autor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('lote_id')->nullable()->index();
            // A chave estrangeira para "resgates" entra na etapa 05, quando a tabela existir.
            $table->unsignedBigInteger('resgate_id')->nullable()->index();
            // S-38: uma movimentação só pode ser estornada uma vez.
            $table->foreignId('estorno_de_id')->nullable()->unique()->constrained('movimentacoes')->restrictOnDelete();
            // Créditos automáticos: boas_vindas (ano 0 = uma vez na vida), aniversario, tempo_empresa.
            $table->string('chave_automatica', 30)->nullable();
            $table->unsignedSmallInteger('ano_referencia')->nullable();
            // Preparada para uma regra futura de validade (ESCOPO 2.1). Sempre nula por enquanto.
            $table->date('expira_em')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            // S-37: cada crédito automático no máximo uma vez por ano por pessoa.
            $table->unique(['user_id', 'chave_automatica', 'ano_referencia'], 'movimentacoes_credito_automatico_unico');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movimentacoes');
    }
};
