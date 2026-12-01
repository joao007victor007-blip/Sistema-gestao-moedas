<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Importacao;
use App\Models\Aviso;
use App\Models\Cargo;
use App\Models\FaixaTempoEmpresa;
use App\Models\Importacao as ModeloImportacao;
use App\Models\Movimentacao;
use App\Models\Setor;
use App\Models\User;
use App\Services\Saldo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Migração da planilha antiga (decisão de 27/11/2026, ESCOPO seção 6):
 * entra com o saldo informado, sem créditos de entrada, e o comando diário
 * não paga de novo o que aconteceu antes da importação.
 *
 * Usa tests/fixtures/migracao-ficticia.xlsx: 9 linhas, 6 prontas e 3 recusadas.
 */
class MigracaoTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRACAO = __DIR__.'/../fixtures/migracao-ficticia.xlsx';

    private const NOVOS = __DIR__.'/../fixtures/importacao-ficticia.xlsx';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-11-27 10:00');
        $this->entrarComo(User::factory()->admin()->create());
        Cargo::create(['nome' => 'Pedreiro']);
        Setor::create(['nome' => 'Obras']);
    }

    private function arquivo(string $caminho): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(basename($caminho), file_get_contents($caminho));
    }

    private function enviar(string $tipo, string $caminho = self::MIGRACAO)
    {
        return Livewire::test(Importacao::class)->set('tipo', $tipo)->set('arquivo', $this->arquivo($caminho))->call('enviar');
    }

    private function importarMigracao(): void
    {
        $this->enviar('migracao')->assertSet('erro', null);
        Livewire::test(Importacao::class)->call('confirmar')->assertSet('erro', null);
    }

    private function pessoa(string $nome): User
    {
        return User::where('nome', $nome)->sole();
    }

    private function saldo(User $user): int
    {
        return app(Saldo::class)->de($user)->atual;
    }

    public function test_tipo_de_importacao_e_obrigatorio(): void
    {
        Livewire::test(Importacao::class)->set('arquivo', $this->arquivo(self::MIGRACAO))->call('enviar')
            ->assertHasErrors(['tipo']);

        $this->assertSame(0, ModeloImportacao::count());
    }

    public function test_previa_da_migracao_mostra_os_saldos_e_recusa_saldo_invalido(): void
    {
        $tela = $this->enviar('migracao');

        $importacao = ModeloImportacao::sole();
        $this->assertSame('migracao', $importacao->tipo);
        $this->assertSame(6, $importacao->totalProntos());
        $this->assertSame(3, $importacao->totalRecusadosPrevia());
        $this->assertSame(500 + 0 + 0 - 15 + 1200 + 300, $importacao->somaSaldos());

        foreach ($importacao->recusados as $recusa) {
            $this->assertSame(['Saldo inválido (use um número inteiro entre −100.000 e 100.000)'], $recusa['motivos']);
        }

        $tela->assertSee('Migração da planilha antiga')->assertSeeHtml('<strong>1985</strong> moedas');
    }

    public function test_jose_entra_com_500_sem_boas_vindas_nem_aniversario(): void
    {
        $this->importarMigracao();

        $jose = $this->pessoa('José Migrado Fictício');
        $this->assertSame(500, $this->saldo($jose));

        $mov = Movimentacao::where('user_id', $jose->id)->sole();
        $this->assertSame('Saldo importado', $mov->descricao);
        $this->assertSame('saldo_inicial', $mov->chave_automatica);
        $this->assertSame(0, Movimentacao::whereIn('chave_automatica', ['boas_vindas', 'aniversario'])->count());
    }

    public function test_saldo_zero_vazio_negativo_e_em_texto(): void
    {
        $this->importarMigracao();

        $zero = $this->pessoa('Saldo Zero Fictício');
        $vazio = $this->pessoa('Saldo Vazio Fictício');
        $this->assertSame(0, $this->saldo($zero));
        $this->assertSame(0, $this->saldo($vazio));
        $this->assertSame(0, Movimentacao::whereIn('user_id', [$zero->id, $vazio->id])->count(), 'Saldo zero não gera linha no extrato.');

        $this->assertSame(-15, $this->saldo($this->pessoa('Saldo Negativo Fictício')));
        $this->assertSame(1200, $this->saldo($this->pessoa('Saldo Em Texto Fictício')));
    }

    public function test_saldo_importado_conta_no_acumulado_ou_no_usado(): void
    {
        $this->importarMigracao();

        $jose = app(Saldo::class)->de($this->pessoa('José Migrado Fictício'));
        $negativo = app(Saldo::class)->de($this->pessoa('Saldo Negativo Fictício'));

        $this->assertSame([500, 0], [$jose->acumulado, $jose->usado]);
        $this->assertSame([0, 15], [$negativo->acumulado, $negativo->usado]);
    }

    public function test_saldo_importado_nao_gera_aviso(): void
    {
        $this->importarMigracao();

        $this->assertSame(0, Aviso::count());
    }

    public function test_comando_diario_nao_paga_o_que_aconteceu_antes_da_importacao(): void
    {
        FaixaTempoEmpresa::create(['anos_minimos' => 5, 'valor' => 50]);
        $this->importarMigracao();
        $recente = $this->pessoa('Aniversário Recente Fictício'); // aniversário 25/11, admissão 24/11/2020

        // Mesmo dia e dia seguinte: a janela de 7 dias inclui 24 e 25/11, mas são anteriores à entrada.
        $this->artisan('moedas:creditos-automaticos')->assertSuccessful();
        $this->travelTo('2026-11-28 06:00');
        $this->artisan('moedas:creditos-automaticos')->assertSuccessful();

        $this->assertSame(300, $this->saldo($recente));

        // No ano seguinte, os dois são pagos normalmente.
        $this->travelTo('2027-11-25 06:00');
        $this->artisan('moedas:creditos-automaticos')->assertSuccessful();
        $this->assertSame(300 + 20 + 50, $this->saldo($recente));
    }

    public function test_aniversario_depois_da_importacao_e_pago_no_mesmo_ano(): void
    {
        $this->importarMigracao();
        $jose = $this->pessoa('José Migrado Fictício');
        $jose->update(['data_nascimento' => '1985-12-03']);

        $this->travelTo('2026-12-03 06:00');
        $this->artisan('moedas:creditos-automaticos')->assertSuccessful();

        $this->assertSame(520, $this->saldo($jose));
    }

    public function test_novos_colaboradores_com_coluna_saldo_preenchida_e_recusado(): void
    {
        $this->enviar('novos', self::MIGRACAO)
            ->assertSet('erro', 'A planilha tem a coluna Saldo preenchida. Para trazer os saldos de quem já tem moedas, escolha "Migração da planilha antiga".');

        $this->assertSame(0, ModeloImportacao::count());
        $this->assertEmpty(Storage::disk('local')->files('importacoes'));
    }

    public function test_migracao_sem_coluna_saldo_entra_com_zero_e_sem_creditos(): void
    {
        $this->enviar('migracao', self::NOVOS);
        Livewire::test(Importacao::class)->call('confirmar');

        $importacao = ModeloImportacao::sole();
        // Aqui ninguém tem o CPF da linha "já cadastrado": as 21 linhas válidas entram.
        $this->assertSame(21, $importacao->criados);
        $this->assertSame(0, Movimentacao::count(), 'Sem saldo informado, ninguém recebe nada.');
    }

    public function test_banco_impede_dois_saldos_importados_para_a_mesma_pessoa(): void
    {
        $user = User::factory()->create();
        $dados = ['user_id' => $user->id, 'valor' => 10, 'origem' => 'sistema', 'descricao' => 'Saldo importado',
            'chave_automatica' => 'saldo_inicial', 'ano_referencia' => 0];
        Movimentacao::create($dados);

        $this->expectException(UniqueConstraintViolationException::class);
        Movimentacao::create($dados);
    }

    public function test_importacao_de_novos_continua_pagando_creditos_de_entrada(): void
    {
        $this->enviar('novos', self::NOVOS);
        Livewire::test(Importacao::class)->call('confirmar');

        $this->assertSame(21, Movimentacao::where('chave_automatica', 'boas_vindas')->count());
        $this->assertSame(0, Movimentacao::where('chave_automatica', 'saldo_inicial')->count());
    }
}
