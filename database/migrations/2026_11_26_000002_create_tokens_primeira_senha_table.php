<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Link de primeira senha do admin (S-21): uso único, 7 dias de validade.
 * Um token por usuário: reenviar substitui (e invalida) o anterior.
 * Guarda só o hash SHA-256 do token, nunca o token em si.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tokens_primeira_senha', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expira_em');
            $table->timestamp('usado_em')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tokens_primeira_senha');
    }
};
