<?php

namespace App\Services;

/**
 * Os números de saldo de um colaborador (ESCOPO 2.1).
 */
final readonly class ResumoSaldo
{
    public function __construct(
        /** Soma das entradas, sem contar pares estornados. */
        public int $acumulado = 0,
        /** Soma das saídas (em módulo), sem contar pares estornados. */
        public int $usado = 0,
        /** Preço dos pedidos abertos e ainda não aprovados (etapa 05). */
        public int $reservado = 0,
        /** Soma de tudo. */
        public int $atual = 0,
    ) {}

    /** Disponível para trocar = atual − reservado. */
    public function disponivel(): int
    {
        return $this->atual - $this->reservado;
    }
}
