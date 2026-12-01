<?php

namespace App\Http\Controllers\Gestor;

use App\Http\Controllers\Controller;
use App\Services\Auditoria;
use App\Services\Backups;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * S-63: download do backup, só para admin (rota dentro do grupo "admin"),
 * com registro na auditoria.
 */
class BackupDownloadController extends Controller
{
    public function __invoke(string $arquivo, Backups $backups): BinaryFileResponse
    {
        $caminho = $backups->caminho($arquivo);
        abort_if($caminho === null, 404);

        Auditoria::registrar('backup_baixado', 'backups', depois: ['arquivo' => $arquivo]);

        return response()->download($caminho, $arquivo, ['Content-Type' => 'application/zip']);
    }
}
