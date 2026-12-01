<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Movimentacoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\MontaResgates;
use Tests\TestCase;

/**
 * Linguagem simples no painel do colaborador (ESCOPO seção 5):
 * nenhuma página pode mostrar "resgate", "pendente", "débito", "crédito" nem "estorno".
 * Confere só o TEXTO visível (sem as tags e os atributos internos do Livewire).
 */
class LinguagemSimplesTest extends TestCase
{
    use MontaResgates, RefreshDatabase;

    private const PROIBIDAS = ['resgate', 'pendente', 'debito', 'credito', 'estorno'];

    public function test_nenhuma_pagina_do_colaborador_usa_termos_tecnicos(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $colaborador = $this->comSaldo(1000);

        // Cenário com tudo o que pode aparecer: pedido esperando, aprovado com etapas,
        // não aprovado, cancelado, comentários, correção (estorno) e avisos.
        $fornecedor = $this->fornecedor(['Solicitado ao fornecedor']);
        $aprovado = $this->pedidoAprovado($colaborador, $this->produto(100, fornecedor: $fornecedor), $admin);
        $this->servico()->comentar($aprovado, $admin, 'Já pedimos ao fornecedor.');
        $this->servico()->concluirEtapa($aprovado, $aprovado->etapas()->first(), $admin);

        $this->travel(4)->months();
        $reprovado = $this->servico()->pedir($colaborador, $this->produto(50));
        $this->servico()->reprovar($reprovado, $admin, 'Produto fora de linha');
        $cancelado = $this->servico()->pedir($colaborador, $this->produto(50));
        $this->servico()->cancelarPeloColaborador($cancelado, $colaborador);
        $esperando = $this->servico()->pedir($colaborador, $this->produto(50));

        $mov = app(Movimentacoes::class);
        $engano = $mov->lancar($colaborador, ['tipo' => 'debito', 'valor' => '10', 'motivo' => 'Atraso'], $admin);
        $mov->estornar($engano, 'Engano', $admin);
        $this->produto(5000); // bloqueado por saldo

        $this->entrarComo($colaborador);

        $paginas = ['/', '/loja', '/pedidos', '/pedidos/'.$aprovado->id, '/pedidos/'.$reprovado->id,
            '/pedidos/'.$cancelado->id, '/pedidos/'.$esperando->id, '/minha-conta', '/avisos', '/parceiros'];

        foreach ($paginas as $pagina) {
            $html = $this->get($pagina)->assertOk()->getContent();
            $texto = Str::lower(Str::ascii(html_entity_decode(strip_tags(preg_replace('#<(script|style)\b.*?</\1>#is', '', $html)))));

            foreach (self::PROIBIDAS as $palavra) {
                $this->assertStringNotContainsString($palavra, $texto, "A página {$pagina} mostra a palavra \"{$palavra}\".");
            }
        }
    }
}
