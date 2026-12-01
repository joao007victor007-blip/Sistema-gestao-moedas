<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * S-10 / S-11 / S-13: cabeçalhos de segurança e cookies.
 */
class CabecalhosSegurancaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_tela_de_entrar_tem_os_cabecalhos_de_seguranca(): void
    {
        $resposta = $this->get('/entrar');

        $resposta->assertOk();
        $resposta->assertHeader('X-Content-Type-Options', 'nosniff');
        $resposta->assertHeader('X-Frame-Options', 'DENY');
        $resposta->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString('camera=()', $resposta->headers->get('Permissions-Policy'));
        $this->assertStringContainsString('geolocation=()', $resposta->headers->get('Permissions-Policy'));
    }

    public function test_hsts_presente_em_https(): void
    {
        $resposta = $this->get('https://localhost/entrar');

        $resposta->assertOk();
        $this->assertStringContainsString('max-age=31536000', $resposta->headers->get('Strict-Transport-Security'));
    }

    public function test_csp_so_permite_o_proprio_dominio_e_bloqueia_script_inline(): void
    {
        $csp = $this->get('/entrar')->headers->get('Content-Security-Policy');

        $this->assertNotNull($csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);

        preg_match('/script-src ([^;]+)/', $csp, $scriptSrc);
        $this->assertNotEmpty($scriptSrc, 'CSP sem script-src.');
        $this->assertStringNotContainsString("'unsafe-inline'", $scriptSrc[1]);
        $this->assertStringNotContainsString('*', $scriptSrc[1]);
        $this->assertMatchesRegularExpression("~'nonce-[A-Za-z0-9+/=]+'~", $scriptSrc[1]);
    }

    public function test_script_do_livewire_recebe_o_nonce_do_csp(): void
    {
        $resposta = $this->get('/entrar');

        preg_match("~'nonce-([^']+)'~", $resposta->headers->get('Content-Security-Policy'), $nonce);
        $this->assertNotEmpty($nonce);

        $this->assertStringContainsString('nonce="'.$nonce[1].'"', $resposta->getContent());
    }

    public function test_nonce_muda_a_cada_requisicao(): void
    {
        $primeira = $this->get('/entrar')->headers->get('Content-Security-Policy');
        $segunda = $this->get('/entrar')->headers->get('Content-Security-Policy');

        $this->assertNotSame($primeira, $segunda);
    }

    public function test_cookies_de_sessao_httponly_e_samesite_lax(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }
}
