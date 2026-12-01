<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * Colaboradores FICTÍCIOS para testes e seeders (S-06): nomes do Faker e
 * CPFs gerados válidos. Nunca use dados reais aqui.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /** Senha forte usada pelos admins de teste (S-20). */
    public const SENHA_ADMIN = 'SenhaForteAdmin2026';

    public function definition(): array
    {
        $cpf = fake('pt_BR')->unique()->cpf(false);

        return [
            'nome' => fake('pt_BR')->name(),
            'cpf' => $cpf,
            'data_nascimento' => fake()->dateTimeBetween('-60 years', '-18 years')->format('Y-m-d'),
            'data_admissao' => fake()->dateTimeBetween('-10 years', '-1 month')->format('Y-m-d'),
            'cargo_id' => null,
            'setor_id' => null,
            'celular' => '119'.fake()->numerify('########'),
            'email' => null,
            'is_admin' => false,
            'ativo' => true,
            // Senha padrão do colaborador: @ + CPF.
            'password' => Hash::make(User::senhaPadraoDoCpf($cpf)),
            'senha_padrao' => true,
        ];
    }

    /** Admin com e-mail e senha própria forte. */
    public function admin(): static
    {
        return $this->state(fn (array $atributos) => [
            'is_admin' => true,
            'email' => fake()->unique()->userName().'@exemplo.test',
            'password' => Hash::make(self::SENHA_ADMIN),
            'senha_padrao' => false,
        ]);
    }

    /** Admin recém-marcado, que ainda não criou a senha (só tem o link). */
    public function adminSemSenha(): static
    {
        return $this->admin()->state(fn (array $atributos) => [
            'password' => Hash::make(\Illuminate\Support\Str::random(64)),
        ]);
    }

    public function inativo(): static
    {
        return $this->state(fn (array $atributos) => [
            'ativo' => false,
            'inativado_em' => now(),
            'motivo_inativacao' => 'Desligamento (teste)',
        ]);
    }
}
