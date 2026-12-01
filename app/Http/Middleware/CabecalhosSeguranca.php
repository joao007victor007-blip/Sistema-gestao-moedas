<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * S-10 / S-11: cabeçalhos de segurança em todas as respostas.
 */
class CabecalhosSeguranca
{
    /** Servidor do Vite em desenvolvimento (npm run dev). Ver vite.config.js. */
    private const VITE_DEV_SERVIDOR = 'http://localhost:5173';

    private const VITE_DEV_SOCKET = 'ws://localhost:5173';

    public function handle(Request $request, Closure $next): Response
    {
        // Nonce por requisição: o Vite (@vite) e o Livewire (@livewireScripts)
        // aplicam o nonce automaticamente nas tags <script> e <link> que geram.
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set(
            'Permissions-Policy',
            'camera=(), microphone=(), geolocation=(), payment=(), usb=(), magnetometer=(), gyroscope=(), accelerometer=()'
        );
        $response->headers->set('Content-Security-Policy', $this->politicaConteudo($nonce));

        // HSTS só tem efeito em HTTPS; em produção o .htaccess força HTTPS (S-09).
        if ($request->isSecure() || app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function politicaConteudo(string $nonce): string
    {
        $dev = app()->isLocal() ? ' '.self::VITE_DEV_SERVIDOR : '';
        $devSocket = app()->isLocal() ? ' '.self::VITE_DEV_SOCKET : '';

        $diretivas = [
            "default-src 'self'",
            "img-src 'self' data:",
            // 'unsafe-inline' em estilos: o Alpine (x-show, x-transition) e o
            // Livewire aplicam estilos inline. Estilo inline não executa código.
            "style-src 'self' 'unsafe-inline'{$dev}",
            // EXCEÇÃO APROVADA AO S-11 (26/11/2026): 'unsafe-eval'.
            // Nenhuma versão do Livewire (3.8 ou 4.4) traz build compatível com
            // CSP: o Alpine embutido avalia as expressões (wire:click, x-data)
            // com new Function(). Scripts inline continuam bloqueados (só rodam
            // com o nonce desta requisição) e scripts externos só do próprio domínio.
            "script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'{$dev}",
            "connect-src 'self'{$dev}{$devSocket}",
            "font-src 'self'",
            "object-src 'none'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ];

        return implode('; ', $diretivas);
    }
}
