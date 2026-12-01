<?php

namespace App\Console\Commands;

use App\Services\ImportacaoColaboradores;
use Illuminate\Console\Command;

/**
 * S-47: apaga os arquivos de importação abandonados na prévia há mais de 24 h.
 */
class LimparImportacoes extends Command
{
    protected $signature = 'moedas:limpar-importacoes';

    protected $description = 'Cancela prévias de importação abandonadas há mais de 24 h e apaga os arquivos';

    public function handle(ImportacaoColaboradores $servico): int
    {
        $total = $servico->limparAbandonadas();
        $this->info("Prévias canceladas: {$total}.");

        return self::SUCCESS;
    }
}
