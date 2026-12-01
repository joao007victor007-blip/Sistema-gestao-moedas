<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Rules\CpfValido;
use App\Services\Auditoria;
use App\Services\Senhas;
use App\Support\Cpf;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Cria o primeiro admin na instalação e envia o link de primeira senha (S-21).
 * Os outros admins são marcados pela tela de Colaboradores (etapa 02).
 */
class CriarAdmin extends Command
{
    protected $signature = 'moedas:criar-admin
                            {--nome= : Nome completo}
                            {--cpf= : CPF (com ou sem pontuação)}
                            {--email= : E-mail corporativo}
                            {--nascimento= : Data de nascimento (dd/mm/aaaa)}
                            {--admissao= : Data de admissão (dd/mm/aaaa)}';

    protected $description = 'Cria um admin do Gestor Moedas e envia o link para ele criar a senha';

    public function handle(Senhas $senhas): int
    {
        $dados = [
            'nome' => trim((string) ($this->option('nome') ?? $this->ask('Nome completo'))),
            'cpf' => Cpf::normalizar($this->option('cpf') ?? $this->ask('CPF')),
            'email' => mb_strtolower(trim((string) ($this->option('email') ?? $this->ask('E-mail corporativo')))),
            'nascimento' => trim((string) ($this->option('nascimento') ?? $this->ask('Data de nascimento (dd/mm/aaaa)'))),
            'admissao' => trim((string) ($this->option('admissao') ?? $this->ask('Data de admissão (dd/mm/aaaa)'))),
        ];

        $validador = Validator::make($dados, [
            'nome' => ['required', 'string', 'max:150'],
            'cpf' => ['required', new CpfValido, 'unique:users,cpf'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'nascimento' => ['required', 'date_format:d/m/Y', 'before:today'],
            'admissao' => ['required', 'date_format:d/m/Y', 'before_or_equal:today'],
        ], [
            'cpf.unique' => 'Este CPF já está cadastrado.',
            'email.unique' => 'Este e-mail já está cadastrado.',
        ], [
            'nascimento' => 'data de nascimento',
            'admissao' => 'data de admissão',
        ]);

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $erro) {
                $this->error($erro);
            }

            return self::FAILURE;
        }

        $nascimento = Carbon::createFromFormat('d/m/Y', $dados['nascimento'])->startOfDay();
        $admissao = Carbon::createFromFormat('d/m/Y', $dados['admissao'])->startOfDay();

        if ($admissao->lt($nascimento)) {
            $this->error('A data de admissão não pode ser antes do nascimento.');

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($dados, $nascimento, $admissao) {
            $user = User::create([
                'nome' => $dados['nome'],
                'cpf' => $dados['cpf'],
                'email' => $dados['email'],
                'data_nascimento' => $nascimento,
                'data_admissao' => $admissao,
                'is_admin' => true,
                'ativo' => true,
                // Senha aleatória que ninguém conhece: o admin cria a dele pelo link.
                'password' => Str::random(64),
                'senha_padrao' => false,
            ]);

            Auditoria::registrar('admin_criado', $user, depois: [
                'nome' => $user->nome,
                'cpf' => $user->cpf,
                'email' => $user->email,
                'origem' => 'moedas:criar-admin',
            ]);

            return $user;
        });

        $senhas->enviarLinkPrimeiraSenha($user);

        $this->info("Admin criado: {$user->nome} (CPF {$user->cpf_mascarado}).");
        $this->info("Link de primeira senha enviado para {$user->email} (vale por ".Senhas::DIAS_VALIDADE_LINK.' dias).');

        if (config('mail.default') === 'log') {
            $this->comment('No PC de desenvolvimento o e-mail não é enviado: o link está em storage/logs/laravel.log.');
        }

        return self::SUCCESS;
    }
}
