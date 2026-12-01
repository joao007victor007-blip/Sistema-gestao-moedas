<?php

namespace App\Livewire\Gestor\Auditoria;

use App\Livewire\Concerns\ExigeAdmin;
use App\Services\Auditoria;
use App\Services\Backups;
use Illuminate\View\View;
use Livewire\Component;
use Throwable;

/**
 * Backups (S-63): lista, gerar agora e baixar (só admin).
 */
class ListaBackups extends Component
{
    use ExigeAdmin;

    public function gerarAgora(Backups $backups): void
    {
        $this->aviso = null;
        $this->erro = null;

        try {
            $nome = $backups->gerar();
            $apagados = $backups->limpar();
            Auditoria::registrar('backup_gerado', 'backups', depois: ['arquivo' => $nome, 'antigos_apagados' => $apagados, 'origem' => 'manual']);
            $this->aviso = "Backup gerado: {$nome}.";
        } catch (Throwable $e) {
            report($e);
            $this->erro = 'Não foi possível gerar o backup. Detalhes no log do sistema.';
        }
    }

    public function render(Backups $backups): View
    {
        return view('livewire.gestor.auditoria.backups', ['backups' => $backups->listar(), 'dias' => Backups::DIAS_RETENCAO]);
    }
}
