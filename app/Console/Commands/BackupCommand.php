<?php

namespace App\Console\Commands;

use App\Services\Auditoria;
use App\Services\Backups;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Backup diário (S-63). Agendado às 03:00 em routes/console.php.
 */
class BackupCommand extends Command
{
    protected $signature = 'moedas:backup';

    protected $description = 'Gera o backup (banco + fotos) e apaga os de mais de 30 dias';

    public function handle(Backups $backups): int
    {
        try {
            $nome = $backups->gerar();
        } catch (Throwable $e) {
            Log::error('Falha ao gerar o backup: '.$e->getMessage());
            $this->error('Falha ao gerar o backup. Detalhes no log do sistema.');

            return self::FAILURE;
        }

        $apagados = $backups->limpar();
        Auditoria::registrar('backup_gerado', 'backups', depois: ['arquivo' => $nome, 'antigos_apagados' => $apagados]);
        $this->info("Backup gerado: {$nome}. Backups antigos apagados: {$apagados}.");

        return self::SUCCESS;
    }
}
