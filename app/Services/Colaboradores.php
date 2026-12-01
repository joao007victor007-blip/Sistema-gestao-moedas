<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocio;
use App\Models\User;
use App\Rules\CpfValido;
use App\Support\Cpf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Cadastro e ciclo de vida dos colaboradores (ESCOPO 2.2, 2.7 e seção 3).
 * Toda ação grava auditoria com antes/depois (CPF mascarado).
 */
class Colaboradores
{
    /** Campos do cadastro que entram na auditoria. */
    private const CAMPOS_AUDITADOS = ['nome', 'cpf', 'data_nascimento', 'data_admissao', 'cargo_id', 'setor_id', 'celular', 'email'];

    public function __construct(
        private readonly Creditos $creditos,
        private readonly Senhas $senhas,
        private readonly Resgates $resgates,
    ) {}

    /**
     * Cadastro manual: cria o login (CPF + senha @CPF) e paga os créditos de
     * entrada (Boas-vindas e, se já passou, Aniversário).
     *
     * @param  array<string, mixed>  $dados
     */
    public function cadastrar(array $dados): User
    {
        $dados = $this->validar($dados);

        return DB::transaction(function () use ($dados) {
            $user = User::create($dados + [
                'is_admin' => false,
                'ativo' => true,
                'password' => User::senhaPadraoDoCpf($dados['cpf']),
                'senha_padrao' => true,
            ]);

            Auditoria::registrar('colaborador_criado', $user, depois: $this->instantaneo($user));

            $this->creditos->boasVindas($user);
            $this->creditos->aniversarioNoCadastro($user, now());

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    public function editar(User $user, array $dados): void
    {
        $dados = $this->validar($dados, $user);

        DB::transaction(function () use ($user, $dados) {
            $antes = $this->instantaneo($user);
            $user->update($dados);
            $depois = $this->instantaneo($user->fresh());

            $mudou = array_keys(array_diff_assoc(array_map('strval', $depois), array_map('strval', $antes)));
            if ($mudou !== []) {
                Auditoria::registrar(
                    'colaborador_editado',
                    $user,
                    array_intersect_key($antes, array_flip($mudou)) + ['cpf' => $antes['cpf']],
                    array_intersect_key($depois, array_flip($mudou)) + ['cpf' => $depois['cpf']],
                );
            }
        });
    }

    /**
     * Inativação (desligamento, ESCOPO 2.7): cancela todos os pedidos em aberto,
     * bloqueia o login, encerra as sessões e congela o saldo (não zera).
     *
     * @param  array<int, bool>  $comprasRealizadas  id do resgate aprovado → a compra já foi feita?
     */
    public function inativar(User $user, string $motivo, ?string $data = null, array $comprasRealizadas = []): void
    {
        $motivo = trim($motivo);
        if ($motivo === '' || mb_strlen($motivo) > 500) {
            throw new RegraDeNegocio('Informe o motivo da inativação (até 500 caracteres).');
        }

        $dataInativacao = $data ? Carbon::parse($data)->startOfDay() : now()->startOfDay();
        if ($dataInativacao->isFuture()) {
            throw new RegraDeNegocio('A data da inativação não pode ser no futuro.');
        }

        DB::transaction(function () use ($user, $motivo, $dataInativacao, $comprasRealizadas) {
            $user = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if (! $user->estaAtivo()) {
                throw new RegraDeNegocio('Este colaborador já está inativo.');
            }
            if ($user->is(Auth::user())) {
                throw new RegraDeNegocio('Você não pode inativar o seu próprio cadastro.');
            }
            if ($user->isAdmin()) {
                $this->garantirOutroAdminAtivo($user, 'Não é possível inativar o último admin ativo.');
            }

            // Todos os pedidos em aberto são cancelados (antes de inativar).
            $admin = Auth::user();
            foreach ($this->resgates->pedidosEmAberto($user) as $resgate) {
                if ($admin === null) {
                    throw new RegraDeNegocio('A inativação com pedidos em aberto precisa ser feita por um admin.');
                }
                $this->resgates->cancelarPorInativacao($resgate, $admin, $comprasRealizadas[$resgate->id] ?? null);
            }

            $user->update([
                'ativo' => false,
                'inativado_em' => $dataInativacao,
                'motivo_inativacao' => $motivo,
            ]);

            // S-25: sessões abertas e "Me mantenha conectado" deixam de valer.
            $this->senhas->encerrarSessoes($user);

            Auditoria::registrar('colaborador_inativado', $user, ['ativo' => true], [
                'ativo' => false,
                'cpf' => $user->cpf,
                'inativado_em' => $dataInativacao->toDateString(),
                'motivo' => $motivo,
            ]);
        });
    }

    /**
     * Reativação (recontratação): o login volta e o saldo volta a valer.
     * Não paga Boas-vindas de novo.
     */
    public function reativar(User $user, ?string $novaDataAdmissao = null): void
    {
        DB::transaction(function () use ($user, $novaDataAdmissao) {
            $user = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($user->estaAtivo()) {
                throw new RegraDeNegocio('Este colaborador já está ativo.');
            }

            $antes = [
                'ativo' => false,
                'inativado_em' => $user->inativado_em?->toDateString(),
                'motivo_inativacao' => $user->motivo_inativacao,
                'data_admissao' => $user->data_admissao->toDateString(),
            ];

            $alteracoes = ['ativo' => true, 'inativado_em' => null, 'motivo_inativacao' => null];

            if ($novaDataAdmissao) {
                $admissao = Carbon::parse($novaDataAdmissao)->startOfDay();
                if ($admissao->isFuture() || $admissao->lt($user->data_nascimento)) {
                    throw new RegraDeNegocio('A nova data de admissão é inválida.');
                }
                $alteracoes['data_admissao'] = $admissao;
            }

            $user->update($alteracoes);

            Auditoria::registrar('colaborador_reativado', $user, $antes, [
                'ativo' => true,
                'cpf' => $user->cpf,
                'data_admissao' => $user->data_admissao->toDateString(),
            ]);
        });
    }

    /**
     * Marca como admin (S-33). Exige e-mail corporativo; envia o link de
     * primeira senha. A partir daqui a @CPF não vale mais para esta pessoa.
     */
    public function marcarAdmin(User $user, ?string $email = null): void
    {
        DB::transaction(function () use ($user, $email) {
            $user = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($user->isAdmin()) {
                throw new RegraDeNegocio('Esta pessoa já é admin.');
            }
            if (! $user->estaAtivo()) {
                throw new RegraDeNegocio('Só colaboradores ativos podem ser admins.');
            }

            $email = $email !== null && trim($email) !== '' ? mb_strtolower(trim($email)) : $user->email;
            if (blank($email)) {
                throw new RegraDeNegocio('Para marcar como admin, informe o e-mail corporativo da pessoa.');
            }

            Validator::make(['email' => $email], [
                'email' => ['email', 'max:255', Rule::unique('users', 'email')->ignore($user->getKey())],
            ], ['email.unique' => 'Este e-mail já está cadastrado para outra pessoa.'])->validate();

            $user->update(['is_admin' => true, 'email' => $email]);

            // As sessões abertas como colaborador (com a @CPF) são encerradas.
            $this->senhas->encerrarSessoes($user);

            Auditoria::registrar('admin_marcado', $user, ['is_admin' => false], [
                'is_admin' => true,
                'cpf' => $user->cpf,
                'email' => $email,
            ]);

            $this->senhas->enviarLinkPrimeiraSenha($user);
        });
    }

    /**
     * Desmarca o admin (S-33): ninguém retira o próprio perfil e sempre fica
     * pelo menos 1 admin ativo. A pessoa continua com a senha que já tinha.
     */
    public function desmarcarAdmin(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if (! $user->isAdmin()) {
                throw new RegraDeNegocio('Esta pessoa não é admin.');
            }
            if ($user->is(Auth::user())) {
                throw new RegraDeNegocio('Você não pode retirar o seu próprio perfil de admin.');
            }
            $this->garantirOutroAdminAtivo($user, 'Precisa haver pelo menos 1 admin ativo.');

            $user->update(['is_admin' => false]);

            Auditoria::registrar('admin_desmarcado', $user, ['is_admin' => true], ['is_admin' => false, 'cpf' => $user->cpf]);
        });
    }

    /**
     * S-27: "Voltar senha para @CPF", só para quem não é admin. Encerra as sessões.
     */
    public function voltarSenhaPadrao(User $user): void
    {
        if ($user->isAdmin()) {
            throw new RegraDeNegocio('Para admins não existe senha @CPF. Use "Reenviar link".');
        }

        DB::transaction(function () use ($user) {
            $user->forceFill([
                'password' => User::senhaPadraoDoCpf($user->cpf),
                'senha_padrao' => true,
            ])->save();

            $this->senhas->encerrarSessoes($user);

            Auditoria::registrar('senha_voltou_para_padrao', $user, depois: ['cpf' => $user->cpf]);
        });
    }

    /** Reenvia o link de primeira senha (o anterior deixa de valer). */
    public function reenviarLink(User $user): void
    {
        if (! $user->isAdmin()) {
            throw new RegraDeNegocio('O link é só para admins.');
        }
        if (! $user->estaAtivo()) {
            throw new RegraDeNegocio('Esta pessoa está inativa.');
        }

        $this->senhas->enviarLinkPrimeiraSenha($user);
    }

    /**
     * Regras do formulário de cadastro e edição.
     *
     * @return array<string, mixed>
     */
    public static function regras(?User $user = null): array
    {
        return [
            'nome' => ['required', 'string', 'max:150'],
            'cpf' => ['required', 'string', new CpfValido, Rule::unique('users', 'cpf')->ignore($user?->getKey())],
            'data_nascimento' => ['required', 'date', 'before:today'],
            'data_admissao' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:data_nascimento'],
            'cargo_id' => ['required', 'integer', 'exists:cargos,id'],
            'setor_id' => ['required', 'integer', 'exists:setores,id'],
            'celular' => ['nullable', 'regex:/^\d{10,11}$/'],
            'email' => [
                Rule::requiredIf(fn () => $user?->isAdmin() === true),
                'nullable', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user?->getKey()),
            ],
        ];
    }

    /** @return array<string, string> */
    public static function mensagens(): array
    {
        return [
            'cpf.unique' => 'CPF já cadastrado.',
            'email.unique' => 'Este e-mail já está cadastrado para outra pessoa.',
            'email.required' => 'O e-mail é obrigatório para admins.',
            'celular.regex' => 'O celular precisa ter DDD + número (10 ou 11 dígitos).',
            'data_admissao.after_or_equal' => 'A data de admissão não pode ser antes do nascimento.',
            'data_nascimento.before' => 'A data de nascimento precisa ser no passado.',
            'cargo_id.required' => 'Escolha o cargo.',
            'setor_id.required' => 'Escolha o setor.',
        ];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function validar(array $dados, ?User $user = null): array
    {
        $dados['nome'] = trim(preg_replace('/\s+/u', ' ', (string) ($dados['nome'] ?? '')));
        $dados['cpf'] = Cpf::normalizar($dados['cpf'] ?? '');
        $dados['celular'] = preg_replace('/\D/', '', (string) ($dados['celular'] ?? '')) ?: null;
        $dados['email'] = trim((string) ($dados['email'] ?? '')) !== '' ? mb_strtolower(trim($dados['email'])) : null;

        return Validator::make($dados, self::regras($user), self::mensagens())->validate();
    }

    /** @return array<string, mixed> */
    private function instantaneo(User $user): array
    {
        $dados = $user->only(self::CAMPOS_AUDITADOS);
        $dados['data_nascimento'] = $user->data_nascimento?->toDateString();
        $dados['data_admissao'] = $user->data_admissao?->toDateString();

        return $dados;
    }

    private function garantirOutroAdminAtivo(User $user, string $mensagem): void
    {
        $outros = User::adminsAtivos()->whereKeyNot($user->getKey())->lockForUpdate()->count();

        if ($outros === 0) {
            throw new RegraDeNegocio($mensagem);
        }
    }
}
