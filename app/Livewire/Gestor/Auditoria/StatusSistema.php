<?php

namespace App\Livewire\Gestor\Auditoria;

use App\Livewire\Concerns\ExigeAdmin;
use App\Services\Status;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Status do sistema (S-67): última execução do Cron, dos créditos e do backup.
 */
class StatusSistema extends Component
{
    use ExigeAdmin;

    public function render(Status $status): View
    {
        return view('livewire.gestor.auditoria.status', ['itens' => $status->verificacoes()]);
    }
}
