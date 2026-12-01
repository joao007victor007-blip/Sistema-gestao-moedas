<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Configuração básica do ambiente (S-03, S-04, S-05).
 */
class AmbienteTest extends TestCase
{
    public function test_testes_rodam_no_banco_moedas_testing(): void
    {
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('moedas_testing', DB::connection()->getDatabaseName());
    }

    public function test_fuso_e_idioma_do_brasil(): void
    {
        $this->assertSame('America/Sao_Paulo', config('app.timezone'));
        $this->assertSame('America/Sao_Paulo', date_default_timezone_get());
        $this->assertSame('pt_BR', app()->getLocale());
    }

    public function test_banco_grava_no_mesmo_horario_da_aplicacao(): void
    {
        $agoraBanco = Carbon::parse(DB::selectOne('SELECT NOW() AS agora')->agora);

        $diferenca = abs(now()->diffInSeconds($agoraBanco));

        $this->assertLessThan(60, $diferenca, 'O horário do banco difere do horário da aplicação.');
    }

    public function test_composer_trava_a_plataforma_em_php_82(): void
    {
        $composer = json_decode(file_get_contents(base_path('composer.json')), true);

        $this->assertSame('8.2.0', $composer['config']['platform']['php'] ?? null);
    }

    public function test_mensagens_de_validacao_em_portugues(): void
    {
        $this->assertSame('O campo CPF é obrigatório.', __('validation.required', ['attribute' => 'CPF']));
        $this->assertSame('CPF ou senha incorretos.', __('auth.failed'));
    }
}
