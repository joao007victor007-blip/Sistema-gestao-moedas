<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usuários (ESCOPO 8.1). Todo admin também é colaborador (mesma conta, mesmo CPF).
 * Ninguém é excluído: o desligado é inativado (ESCOPO 2.7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 150);
            $table->char('cpf', 11)->unique();
            $table->date('data_nascimento');
            $table->date('data_admissao');
            // Nulos: o primeiro admin (moedas:criar-admin) é criado sem cargo e setor.
            $table->foreignId('cargo_id')->nullable()->constrained('cargos')->restrictOnDelete();
            $table->foreignId('setor_id')->nullable()->constrained('setores')->restrictOnDelete();
            $table->string('celular', 11)->nullable();
            // Obrigatório só para admin (validado no cadastro).
            $table->string('email')->nullable()->unique();
            $table->boolean('is_admin')->default(false);
            $table->boolean('ativo')->default(true);
            $table->timestamp('inativado_em')->nullable();
            $table->string('motivo_inativacao', 500)->nullable();
            $table->string('password');
            // true enquanto a senha for a @CPF (nunca vale para admin).
            $table->boolean('senha_padrao')->default(true);
            $table->rememberToken();
            $table->timestamps();

            $table->index(['ativo', 'is_admin']);
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
