<?php

use App\Models\Configuracao;
use App\Services\Status;
use Illuminate\Support\Facades\Schedule;

/*
| Agendamentos. Em produção não há SSH: o Cron do cPanel roda
| "php artisan schedule:run" a cada minuto (docs/DEPLOY.md).
*/

// S-67: registra que o Cron está rodando (mostrado na página de status).
Schedule::call(fn () => Configuracao::updateOrCreate(['chave' => Status::CHAVE_CRON], ['valor' => now()->toIso8601String()]))
    ->name('registrar-cron')
    ->everyMinute();

// Fila (importação, e-mails): processa o que houver e encerra. Sem processo permanente (S-66).
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=55')
    ->everyMinute()
    ->withoutOverlapping(15);

// S-47: prévias de importação abandonadas há mais de 24 h.
Schedule::command('moedas:limpar-importacoes')->dailyAt('02:30');

// S-63: backup do banco e das fotos, com retenção de 30 dias.
Schedule::command('moedas:backup')->dailyAt('03:00')->withoutOverlapping(60);

// ESCOPO 2.3: Aniversário e Tempo de empresa (recupera até 7 dias de atraso).
Schedule::command('moedas:creditos-automaticos')->dailyAt('06:00')->withoutOverlapping(60);
