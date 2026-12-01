<?php

namespace App\Services;

use App\Models\Configuracao;
use Illuminate\Support\Carbon;

/**
 * Página de status (S-67): última execução do Cron, dos créditos automáticos
 * e do backup. Vermelho se algum passou de 26 horas; o Cron (que roda a cada
 * minuto) fica amarelo se passou de 10 minutos.
 */
class Status
{
    public const CHAVE_CRON = 'ultima_execucao_cron';

    public const HORAS_ALERTA = 26;

    public const MINUTOS_ATENCAO_CRON = 10;

    /**
     * @return array<string, array{rotulo: string, quando: ?Carbon, situacao: string, explicacao: string}>
     */
    public function verificacoes(): array
    {
        return [
            'cron' => $this->item('Cron (schedule:run, a cada minuto)', self::CHAVE_CRON, cron: true),
            'creditos' => $this->item('Créditos automáticos (06:00)', CreditosAutomaticos::CHAVE_ULTIMA_EXECUCAO),
            'backup' => $this->item('Backup (03:00)', Backups::CHAVE_ULTIMA_EXECUCAO),
        ];
    }

    /** Algum item em vermelho? */
    public function temAlerta(): bool
    {
        return collect($this->verificacoes())->contains(fn (array $i) => $i['situacao'] === 'alerta');
    }

    /** @return array{rotulo: string, quando: ?Carbon, situacao: string, explicacao: string} */
    private function item(string $rotulo, string $chave, bool $cron = false): array
    {
        $valor = Configuracao::where('chave', $chave)->value('valor');
        $quando = $valor ? Carbon::parse($valor)->setTimezone(config('app.timezone')) : null;

        if ($quando === null) {
            return ['rotulo' => $rotulo, 'quando' => null, 'situacao' => 'alerta', 'explicacao' => 'Nunca rodou.'];
        }

        $horas = $quando->diffInHours(now(), absolute: true);

        if ($horas > self::HORAS_ALERTA) {
            return ['rotulo' => $rotulo, 'quando' => $quando, 'situacao' => 'alerta',
                'explicacao' => 'Está atrasado: a última execução foi há mais de '.self::HORAS_ALERTA.' horas.'];
        }

        if ($cron && $quando->diffInMinutes(now(), absolute: true) > self::MINUTOS_ATENCAO_CRON) {
            return ['rotulo' => $rotulo, 'quando' => $quando, 'situacao' => 'atencao',
                'explicacao' => 'O Cron deveria rodar a cada minuto. Confira a tarefa no cPanel.'];
        }

        return ['rotulo' => $rotulo, 'quando' => $quando, 'situacao' => 'ok', 'explicacao' => 'Funcionando.'];
    }
}
