<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * S-02: páginas de erro próprias, em português, sem detalhes técnicos.
 */
class PaginasErroTest extends TestCase
{
    public function test_pagina_404_propria_em_portugues(): void
    {
        $resposta = $this->get('/endereco-que-nao-existe');

        $resposta->assertNotFound();
        $resposta->assertSee('Página não encontrada');
        $resposta->assertSee('Voltar ao início');
        $resposta->assertDontSee('Not Found');
    }

    public function test_pagina_404_tambem_tem_cabecalhos_de_seguranca(): void
    {
        $resposta = $this->get('/endereco-que-nao-existe');

        $resposta->assertHeader('X-Frame-Options', 'DENY');
        $this->assertNotNull($resposta->headers->get('Content-Security-Policy'));
    }

    public function test_erro_500_nao_mostra_detalhes_tecnicos(): void
    {
        config(['app.debug' => false]);
        Route::get('/teste-erro-interno', fn () => throw new RuntimeException('detalhe-interno-secreto'));

        $resposta = $this->get('/teste-erro-interno');

        $resposta->assertStatus(500);
        $resposta->assertSee('Algo deu errado');
        $resposta->assertDontSee('detalhe-interno-secreto');
        $resposta->assertDontSee('RuntimeException');
    }

    public function test_todas_as_paginas_de_erro_existem(): void
    {
        foreach (['403', '404', '419', '429', '500', '503'] as $codigo) {
            $this->assertFileExists(resource_path("views/errors/{$codigo}.blade.php"));
        }
    }
}
