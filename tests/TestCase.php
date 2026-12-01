<?php

namespace Tests;

use App\Models\User;
use App\Services\Autenticacao;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Os testes nunca acessam a internet. A consulta de senhas vazadas
        // (Password::uncompromised, S-20) responde "nenhum vazamento".
        Http::preventStrayRequests();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);

        $this->withoutVite();
    }

    /**
     * Entra como o usuário, com a sessão já marcada como ativa agora
     * (a sessão do admin expira com 30 minutos sem uso, S-24).
     */
    protected function entrarComo(User $user): static
    {
        return $this->actingAs($user)->withSession([
            Autenticacao::SESSAO_ULTIMA_ATIVIDADE => now()->getTimestamp(),
        ]);
    }
}
