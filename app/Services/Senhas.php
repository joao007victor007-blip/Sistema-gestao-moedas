<?php

namespace App\Services;

use App\Models\TokenPrimeiraSenha;
use App\Models\User;
use App\Notifications\LinkPrimeiraSenha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

/**
 * Senhas: troca pelo próprio usuário (S-26), regras da senha do admin (S-20),
 * link de primeira senha do admin (S-21) e encerramento de sessões (S-25).
 */
class Senhas
{
    public const DIAS_VALIDADE_LINK = 7;

    /**
     * S-20: senha do admin. Mínimo de 12 caracteres, com letras e números,
     * e não pode ter aparecido em vazamentos (consulta feita só quando há
     * internet: sem conexão, a regra deixa passar).
     *
     * @return array<int, mixed>
     */
    public static function regrasSenhaAdmin(User $user): array
    {
        return [
            'required',
            'string',
            'max:72',
            'confirmed',
            Password::min(12)->letters()->numbers()->uncompromised(),
            // A @CPF nunca é aceita para admin (S-19).
            function (string $atributo, mixed $valor, \Closure $falhar) use ($user) {
                if (hash_equals(User::senhaPadraoDoCpf($user->cpf), (string) $valor)) {
                    $falhar('A senha não pode ser @ seguido do seu CPF.');
                }
            },
        ];
    }

    /**
     * Senha escolhida pelo colaborador (opcional; ele pode ficar com a @CPF).
     *
     * @return array<int, mixed>
     */
    public static function regrasSenhaColaborador(): array
    {
        return ['required', 'string', 'min:8', 'max:72', 'confirmed'];
    }

    /** Regras da nova senha conforme o perfil. */
    public static function regrasNovaSenha(User $user): array
    {
        return $user->isAdmin() ? self::regrasSenhaAdmin($user) : self::regrasSenhaColaborador();
    }

    /**
     * S-26: o próprio usuário troca a senha (a senha atual já foi conferida
     * na validação). A @CPF deixa de valer e as outras sessões são encerradas.
     */
    public function trocar(User $user, string $novaSenha, Request $request): void
    {
        $tinhaManterConectado = $request->cookies->has(Auth::guard('web')->getRecallerName());

        $user->forceFill([
            'password' => $novaSenha,
            'senha_padrao' => false,
        ])->save();

        $this->encerrarSessoes($user, exceto: $request->session()->getId());

        // Recoloca a sessão atual com o novo "lembrar" (o antigo foi invalidado).
        Auth::guard('web')->login($user, $tinhaManterConectado && ! $user->isAdmin());
        $request->session()->regenerate();
        $request->session()->put(Autenticacao::SESSAO_ULTIMA_ATIVIDADE, now()->getTimestamp());

        Auditoria::registrar('senha_trocada', $user, depois: ['cpf' => $user->cpf]);
    }

    /**
     * Encerra as sessões abertas do usuário e invalida o "Manter conectado".
     * Usado na troca de senha (S-26) e, na etapa 02, na inativação (S-25)
     * e no "Voltar senha para @CPF" (S-27).
     */
    public function encerrarSessoes(User $user, ?string $exceto = null): void
    {
        DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->when($exceto !== null, fn ($q) => $q->where('id', '!=', $exceto))
            ->delete();

        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    /**
     * S-21: gera um link novo de primeira senha e envia ao e-mail do admin.
     * O link anterior, se houver, deixa de valer.
     */
    public function enviarLinkPrimeiraSenha(User $user): void
    {
        if (! $user->isAdmin() || blank($user->email)) {
            throw new InvalidArgumentException('O link de primeira senha é só para admins com e-mail cadastrado.');
        }

        $token = Str::random(64);

        TokenPrimeiraSenha::updateOrCreate(
            ['user_id' => $user->getKey()],
            [
                'token_hash' => hash('sha256', $token),
                'expira_em' => now()->addDays(self::DIAS_VALIDADE_LINK),
                'usado_em' => null,
            ],
        );

        $user->notify(new LinkPrimeiraSenha(route('primeira-senha', ['token' => $token])));

        Auditoria::registrar('link_primeira_senha_enviado', $user, depois: [
            'cpf' => $user->cpf,
            'validade_dias' => self::DIAS_VALIDADE_LINK,
        ]);
    }

    /**
     * Devolve o registro do link se ele ainda vale (não usado, não vencido,
     * admin ativo); senão, null.
     */
    public function linkValido(string $token): ?TokenPrimeiraSenha
    {
        $registro = TokenPrimeiraSenha::with('user')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('usado_em')
            ->where('expira_em', '>', now())
            ->first();

        if ($registro === null || ! $registro->user->isAdmin() || ! $registro->user->estaAtivo()) {
            return null;
        }

        return $registro;
    }

    /**
     * Define a senha do admin pelo link e marca o link como usado (uso único).
     */
    public function definirPrimeiraSenha(TokenPrimeiraSenha $link, string $senha): User
    {
        return DB::transaction(function () use ($link, $senha) {
            $link = TokenPrimeiraSenha::whereKey($link->getKey())->lockForUpdate()->firstOrFail();

            if ($link->usado_em !== null) {
                throw new InvalidArgumentException('Este link já foi usado.');
            }

            $link->update(['usado_em' => now()]);

            $user = $link->user;
            $user->forceFill(['password' => $senha, 'senha_padrao' => false])->save();
            $this->encerrarSessoes($user);

            Auditoria::registrar('senha_admin_criada', $user, depois: ['cpf' => $user->cpf], autor: $user);

            return $user;
        });
    }
}
