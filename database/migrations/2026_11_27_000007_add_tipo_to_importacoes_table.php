<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipo da importação (decisão do responsável em 27/11/2026, ESCOPO seção 6):
 * - novos: colaboradores novos, recebem Boas-vindas e Aniversário na entrada;
 * - migracao: quem já tinha moedas na planilha antiga. Entra com o saldo
 *   informado (coluna "Saldo", vazia = 0) e não recebe créditos de entrada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('importacoes', function (Blueprint $table) {
            $table->enum('tipo', ['novos', 'migracao'])->default('novos')->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('importacoes', function (Blueprint $table) {
            $table->dropColumn('tipo');
        });
    }
};
