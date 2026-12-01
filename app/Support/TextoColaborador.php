<?php

namespace App\Support;

use App\Models\Movimentacao;
use App\Models\Resgate;

/**
 * Textos do painel do colaborador em linguagem simples (glossário do ESCOPO
 * seção 5). Nunca usar: resgate, pendente, débito, crédito, estorno.
 */
final class TextoColaborador
{
    /** Situação do pedido como o colaborador lê. "Aguardando orçamento" também é "Esperando o RH". */
    public static function situacao(string $status): string
    {
        return match ($status) {
            Resgate::PENDENTE => 'Esperando o RH',
            Resgate::APROVADO => 'Aprovado: o RH está providenciando',
            Resgate::ENTREGUE => 'Entregue',
            Resgate::REPROVADO => 'Não aprovado',
            Resgate::CANCELADO => 'Cancelado',
            default => '',
        };
    }

    /**
     * Situação de um pedido para o colaborador. Depois da etapa "Entregue ao
     * colaborador" ele já lê "Entregue", mesmo que falte etapa interna do RH.
     */
    public static function situacaoDoPedido(Resgate $resgate): string
    {
        return self::situacao(self::statusVisivel($resgate));
    }

    public static function corDoPedido(Resgate $resgate): string
    {
        return self::corSituacao(self::statusVisivel($resgate));
    }

    private static function statusVisivel(Resgate $resgate): string
    {
        return $resgate->status === Resgate::APROVADO && $resgate->foiEntregueAoColaborador()
            ? Resgate::ENTREGUE
            : $resgate->status;
    }

    /** Cor da etiqueta da situação (sempre junto do texto, nunca só a cor). */
    public static function corSituacao(string $status): string
    {
        return match ($status) {
            Resgate::PENDENTE => 'bg-amber-100 text-amber-900',
            Resgate::APROVADO => 'bg-blue-100 text-blue-900',
            Resgate::ENTREGUE => 'bg-green-100 text-green-900',
            Resgate::REPROVADO => 'bg-red-100 text-red-900',
            default => 'bg-zinc-200 text-zinc-800',
        };
    }

    /** Motivo de uma linha do extrato. Um estorno aparece como "Correção: ...". */
    public static function descricao(Movimentacao $movimentacao): string
    {
        if ($movimentacao->origem === Movimentacao::ORIGEM_ESTORNO) {
            return 'Correção: '.preg_replace('/^Estorno:\s*/u', '', $movimentacao->descricao);
        }

        return $movimentacao->descricao;
    }

    /** "+20" ou "−15" (sinal de menos tipográfico). */
    public static function valor(int $valor): string
    {
        return ($valor >= 0 ? '+' : '−').abs($valor);
    }

    public static function moedas(int $quantidade): string
    {
        return $quantidade.' '.(abs($quantidade) === 1 ? 'moeda' : 'moedas');
    }
}
