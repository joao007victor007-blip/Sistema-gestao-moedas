<?php

namespace App\Services;

use App\Models\User;
use App\Support\Cpf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Regras do login por CPF (ESCOPO seção 3; S-14 a S-19, S-22, S-23, S-25).
 */
class Autenticacao
{
    /** S-17: 5 senhas erradas no mesmo CPF bloqueiam por 15 minutos. */
    public const MAX_ERROS_POR_CPF = 5;

    public const MINUTOS_BLOQUEIO = 15;

    /** S-17: até 20 tentativas por minuto por IP. */
    public const MAX_TENTATIVAS_POR_IP = 20;

    /** Chave da sessão com a hora da última atividade (S-24). */
    public const SESSAO_ULTIMA_ATIVIDADE = 'ultima_atividade';

    /**
     * Tenta entrar. Devolve o usuário logado ou lança ValidationException com a
     * mensagem para a tela (sempre genérica, S-16).
     */
    public function entrar(string $cpfDigitado, string $senha, bool $manterConectado, Request $request): User
    {
        $cpf = Cpf::normalizar($cpfDigitado);
        $chaveCpf = 'login:cpf:'.hash('sha256', $cpf);
        $chaveBloqueio = 'login:bloqueio:'.hash('sha256', $cpf);
        $chaveIp = 'login:ip:'.$request->ip();

        // S-17: limite por IP (conta toda tentativa, certa ou errada).
        if (RateLimiter::tooManyAttempts($chaveIp, self::MAX_TENTATIVAS_POR_IP)) {
            $this->registrarBloqueio($cpf, 'limite_por_ip');
            $this->falharPorBloqueio(RateLimiter::availableIn($chaveIp));
        }
        RateLimiter::hit($chaveIp, 60);

        // S-17: CPF bloqueado por 15 minutos depois de 5 erros.
        $bloqueadoAte = Cache::get($chaveBloqueio);
        if ($bloqueadoAte !== null && $bloqueadoAte > now()->getTimestamp()) {
            $this->registrarBloqueio($cpf, 'cpf_bloqueado');
            $this->falharPorBloqueio($bloqueadoAte - now()->getTimestamp());
        }

        $user = strlen($cpf) === 11 ? User::where('cpf', $cpf)->first() : null;

        // S-16: sempre roda uma verificação de hash, exista o CPF ou não,
        // para o tempo de resposta não revelar se o CPF está cadastrado.
        $senhaConfere = Hash::check($senha, $user?->password ?? $this->hashFicticio());

        $motivo = match (true) {
            $user === null => 'cpf_inexistente',
            ! $senhaConfere => 'senha_incorreta',
            ! $user->estaAtivo() => 'usuario_inativo',                                       // S-25
            $user->isAdmin() && hash_equals(User::senhaPadraoDoCpf($cpf), $senha) => 'admin_com_senha_padrao', // S-19
            default => null,
        };

        if ($motivo !== null) {
            $this->registrarFalha($cpf, $user, $motivo, $chaveCpf, $chaveBloqueio);

            throw ValidationException::withMessages(['cpf' => __('auth.failed')]);
        }

        RateLimiter::clear($chaveCpf);

        // S-23: "Manter conectado" (30 dias). Nunca para admin: a sessão do admin
        // expira após 30 minutos sem uso (S-24) e o cookie anularia esse limite.
        Auth::login($user, $manterConectado && ! $user->isAdmin());
        $request->session()->regenerate(); // S-22
        $request->session()->put(self::SESSAO_ULTIMA_ATIVIDADE, now()->getTimestamp());

        Auditoria::registrar('login', $user, depois: [
            'cpf' => $user->cpf,
            'manter_conectado' => $manterConectado && ! $user->isAdmin(),
        ], autor: $user);

        return $user;
    }

    /**
     * Logout (S-22): registra, encerra e invalida a sessão.
     */
    public function sair(Request $request, string $acao = 'logout'): void
    {
        $user = $request->user();

        if ($user !== null) {
            Auditoria::registrar($acao, $user, depois: ['cpf' => $user->cpf], autor: $user);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    /** Para onde cada perfil vai depois do login. */
    public function destinoApos(User $user): string
    {
        return $user->isAdmin() ? route('gestor.dashboard') : route('inicio');
    }

    private function registrarFalha(string $cpf, ?User $user, string $motivo, string $chaveCpf, string $chaveBloqueio): void
    {
        RateLimiter::hit($chaveCpf, self::MINUTOS_BLOQUEIO * 60);

        Auditoria::registrar('login_falhou', $user ?? 'users', depois: [
            'cpf' => $cpf,
            'motivo' => $motivo,
        ]);

        // Ao chegar no 5º erro, bloqueia por 15 minutos a partir de agora.
        if (RateLimiter::attempts($chaveCpf) >= self::MAX_ERROS_POR_CPF) {
            $ate = now()->addMinutes(self::MINUTOS_BLOQUEIO)->getTimestamp();
            Cache::put($chaveBloqueio, $ate, self::MINUTOS_BLOQUEIO * 60);
            RateLimiter::clear($chaveCpf);

            Auditoria::registrar('login_bloqueado', $user ?? 'users', depois: [
                'cpf' => $cpf,
                'motivo' => 'cinco_erros',
                'minutos' => self::MINUTOS_BLOQUEIO,
            ]);
        }
    }

    private function registrarBloqueio(string $cpf, string $motivo): void
    {
        Auditoria::registrar('login_recusado_bloqueio', 'users', depois: [
            'cpf' => $cpf,
            'motivo' => $motivo,
        ]);
    }

    /**
     * @return never
     */
    private function falharPorBloqueio(int $segundos): void
    {
        throw ValidationException::withMessages([
            'cpf' => trans_choice('auth.throttle', $minutos = max(1, (int) ceil($segundos / 60)), ['minutes' => $minutos]),
        ]);
    }

    /** Hash de uma senha aleatória, com o mesmo custo das senhas reais. */
    private function hashFicticio(): string
    {
        return Cache::rememberForever('login:hash-ficticio', fn () => Hash::make(Str::random(40)));
    }
}
