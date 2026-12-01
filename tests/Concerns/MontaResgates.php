<?php

namespace Tests\Concerns;

use App\Models\Fornecedor;
use App\Models\Movimentacao;
use App\Models\Orcamento as ModeloOrcamento;
use App\Models\Produto;
use App\Models\Resgate;
use App\Models\User;
use App\Services\Resgates;
use App\Services\Saldo;

/**
 * Montagem de cenários de resgate para os testes (dados fictícios).
 */
trait MontaResgates
{
    /**
     * Fornecedor com o fluxo informado. Se a lista não tiver "Entregue ao
     * colaborador", ela é acrescentada no fim (o caso mais comum).
     */
    protected function fornecedor(array $etapas = ['Solicitado ao fornecedor'], string $nome = 'Fornecedor Teste'): Fornecedor
    {
        $fornecedor = Fornecedor::create(['nome' => $nome.' '.uniqid()]);

        if (! in_array(Fornecedor::ETAPA_ENTREGA, $etapas, true)) {
            $etapas[] = Fornecedor::ETAPA_ENTREGA;
        }

        foreach ($etapas as $i => $etapa) {
            $fornecedor->etapas()->create(['ordem' => $i + 1, 'nome' => $etapa, 'e_entrega' => $etapa === Fornecedor::ETAPA_ENTREGA]);
        }

        return $fornecedor;
    }

    protected function produto(int $moedas = 300, string $valorReal = '100.00', ?int $estoque = null, ?Fornecedor $fornecedor = null): Produto
    {
        return Produto::create([
            'nome' => 'Produto '.uniqid(),
            'fornecedor_id' => ($fornecedor ?? $this->fornecedor())->id,
            'valor_real' => $valorReal,
            'valor_moedas' => $moedas,
            'controla_estoque' => $estoque !== null,
            'estoque' => $estoque ?? 0,
        ]);
    }

    protected function comSaldo(int $saldo, ?User $user = null): User
    {
        $user ??= User::factory()->create();
        Movimentacao::create(['user_id' => $user->id, 'valor' => $saldo, 'origem' => 'outro_motivo', 'descricao' => 'Saldo de teste']);

        return $user;
    }

    /** Orçamento do mês em R$ (texto no formato decimal do banco, ex.: "1000.00"). */
    protected function orcamento(string $valor, ?int $ano = null, ?int $mes = null): void
    {
        ModeloOrcamento::updateOrCreate(
            ['ano' => $ano ?? (int) now()->format('Y'), 'mes' => $mes ?? (int) now()->format('n')],
            ['valor' => $valor],
        );
    }

    protected function servico(): Resgates
    {
        return app(Resgates::class);
    }

    protected function resumo(User $user): \App\Services\ResumoSaldo
    {
        return app(Saldo::class)->de($user);
    }

    /** Pedido + aprovação em um passo (orçamento folgado criado se preciso). */
    protected function pedidoAprovado(User $colaborador, Produto $produto, User $admin): Resgate
    {
        if (ModeloOrcamento::where('ano', (int) now()->format('Y'))->where('mes', (int) now()->format('n'))->doesntExist()) {
            $this->orcamento('100000.00');
        }

        $resgate = $this->servico()->pedir($colaborador, $produto);
        $this->servico()->aprovar($resgate, $admin);

        return $resgate->fresh();
    }
}
