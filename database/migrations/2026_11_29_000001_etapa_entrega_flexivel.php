<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Decisão do responsável em 28/11/2026: "Entregue ao colaborador" continua
 * obrigatória (uma por fluxo, sem renomear nem remover), mas pode ficar em
 * qualquer posição (ex.: voucher entregue antes da emissão da nota fiscal).
 *
 * - fornecedor_etapas passa a guardar também a etapa de entrega (antes ela
 *   era acrescentada no fim pelo sistema). Os fornecedores existentes ganham
 *   a etapa gravada no fim, como funcionavam até aqui.
 * - e_entrega marca a etapa de entrega, nos modelos e nos resgates.
 */
return new class extends Migration
{
    private const ETAPA = 'Entregue ao colaborador';

    public function up(): void
    {
        Schema::table('fornecedor_etapas', function (Blueprint $table) {
            $table->boolean('e_entrega')->default(false)->after('nome');
        });

        Schema::table('resgate_etapas', function (Blueprint $table) {
            $table->boolean('e_entrega')->default(false)->after('nome');
        });

        $agora = now();
        foreach (DB::table('fornecedores')->pluck('id') as $fornecedorId) {
            $ordem = (int) DB::table('fornecedor_etapas')->where('fornecedor_id', $fornecedorId)->max('ordem');
            DB::table('fornecedor_etapas')->insert([
                'fornecedor_id' => $fornecedorId,
                'ordem' => $ordem + 1,
                'nome' => self::ETAPA,
                'e_entrega' => true,
                'created_at' => $agora,
                'updated_at' => $agora,
            ]);
        }

        DB::table('resgate_etapas')->where('nome', self::ETAPA)->update(['e_entrega' => true]);
    }

    public function down(): void
    {
        DB::table('fornecedor_etapas')->where('e_entrega', true)->delete();

        Schema::table('resgate_etapas', function (Blueprint $table) {
            $table->dropColumn('e_entrega');
        });

        Schema::table('fornecedor_etapas', function (Blueprint $table) {
            $table->dropColumn('e_entrega');
        });
    }
};
