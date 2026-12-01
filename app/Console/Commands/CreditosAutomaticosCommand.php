<?php

namespace App\Console\Commands;

use App\Services\CreditosAutomaticos;
use Illuminate\Console\Command;

/**
 * Créditos automáticos (ESCOPO 2.3). Agendado às 06:00 em routes/console.php.
 * Pode ser rodado à mão quantas vezes quiser: nunca paga duas vezes.
 */
class CreditosAutomaticosCommand extends Command
{
    protected $signature = 'moedas:creditos-automaticos';

    protected $description = 'Paga Aniversário e Tempo de empresa (recupera até 7 dias de atraso)';

    public function handle(CreditosAutomaticos $servico): int
    {
        $resultado = $servico->executar();

        $this->info('Período: '.$resultado['dias'][0].' a '.end($resultado['dias']).'.');
        $this->info("Aniversários pagos: {$resultado['aniversario']}.");
        $this->info("Tempos de empresa pagos: {$resultado['tempo_empresa']}.");

        return self::SUCCESS;
    }
}
