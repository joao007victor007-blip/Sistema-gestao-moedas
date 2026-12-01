<?php

namespace App\Jobs;

use App\Models\Importacao;
use App\Services\ImportacaoColaboradores;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Processa a importação em lotes de 100 linhas. Ao fim de cada lote, se ainda
 * restam linhas, coloca o próximo lote na fila. Se for interrompido, a nova
 * tentativa continua de onde parou (as linhas já gravadas não se repetem).
 *
 * Em produção a fila roda pelo Cron (queue:work --stop-when-empty a cada minuto).
 */
class ProcessarImportacao implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(public readonly int $importacaoId) {}

    public function handle(ImportacaoColaboradores $servico): void
    {
        $importacao = Importacao::find($this->importacaoId);

        if ($importacao === null) {
            return;
        }

        if ($servico->processarLote($importacao)) {
            self::dispatch($this->importacaoId);
        }
    }
}
