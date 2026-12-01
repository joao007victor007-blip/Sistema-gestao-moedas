<?php

namespace Database\Seeders;

use App\Models\Cargo;
use App\Models\Setor;
use App\Models\User;
use App\Services\Creditos;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Dados de DESENVOLVIMENTO (só no PC local). Tudo fictício (S-06):
 * os CPFs foram gerados pelo Faker e são válidos, mas não são de ninguém conhecido.
 * As senhas estão documentadas no README.
 */
class DatabaseSeeder extends Seeder
{
    public const SENHA_ADMIN = 'MoedasAdmin2026';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('O seeder de desenvolvimento só roda no ambiente local.');
        }

        $cargos = collect(['Pedreiro', 'Carpinteiro', 'Mestre de obras', 'Analista de RH', 'Analista de TI'])
            ->mapWithKeys(fn ($nome) => [$nome => Cargo::firstOrCreate(['nome' => $nome])]);

        $setores = collect(['Obras', 'RH', 'TI', 'Administrativo'])
            ->mapWithKeys(fn ($nome) => [$nome => Setor::firstOrCreate(['nome' => $nome])]);

        // Admin de desenvolvimento.
        User::updateOrCreate(['cpf' => '67571929423'], [
            'nome' => 'Ana Admin Teste',
            'data_nascimento' => '1988-03-15',
            'data_admissao' => '2018-06-01',
            'cargo_id' => $cargos['Analista de TI']->id,
            'setor_id' => $setores['TI']->id,
            'celular' => '11999990000',
            'email' => 'admin@exemplo.test',
            'is_admin' => true,
            'ativo' => true,
            'password' => self::SENHA_ADMIN,
            'senha_padrao' => false,
        ]);

        // Colaboradores: senha @CPF.
        $colaboradores = [
            ['21994816465', 'Bruno Pedreiro Teste', '1985-07-20', '2015-02-10', 'Pedreiro', 'Obras', true],
            ['62123627933', 'Carla Carpinteira Teste', '1992-11-02', '2020-09-14', 'Carpinteiro', 'Obras', true],
            ['91293626520', 'Diego Mestre Teste', '1979-01-30', '2010-04-05', 'Mestre de obras', 'Obras', true],
            ['90672997665', 'Elisa RH Teste', '1995-05-25', '2022-01-17', 'Analista de RH', 'RH', true],
            ['39835370303', 'Fábio Inativo Teste', '1990-09-09', '2019-03-11', 'Pedreiro', 'Obras', false],
        ];

        foreach ($colaboradores as [$cpf, $nome, $nascimento, $admissao, $cargo, $setor, $ativo]) {
            User::updateOrCreate(['cpf' => $cpf], [
                'nome' => $nome,
                'data_nascimento' => $nascimento,
                'data_admissao' => $admissao,
                'cargo_id' => $cargos[$cargo]->id,
                'setor_id' => $setores[$setor]->id,
                'celular' => null,
                'email' => null,
                'is_admin' => false,
                'ativo' => $ativo,
                'inativado_em' => $ativo ? null : now(),
                'motivo_inativacao' => $ativo ? null : 'Desligamento (dado fictício)',
                'password' => User::senhaPadraoDoCpf($cpf),
                'senha_padrao' => true,
            ]);
        }

        // Créditos de entrada (Boas-vindas e Aniversário, se já passou) para quem
        // está ativo. A trava anual impede duplicar se o seeder rodar de novo.
        $creditos = app(Creditos::class);
        User::ativos()->each(function (User $user) use ($creditos) {
            $creditos->boasVindas($user);
            $creditos->aniversarioNoCadastro($user, now());
        });
    }
}
