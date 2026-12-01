<?php

namespace Tests\Feature;

use App\Livewire\Gestor\Auditoria\ListaBackups;
use App\Models\User;
use App\Services\Backups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/**
 * Backup (S-63): gera o zip com banco e fotos, apaga os de mais de 30 dias e
 * só admin baixa.
 */
class BackupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-11-20 03:00');
        $this->admin = User::factory()->admin()->create();
    }

    public function test_comando_gera_zip_com_banco_e_fotos(): void
    {
        Storage::disk('local')->put('produtos/'.str_repeat('a', 40).'.jpg', 'foto-ficticia');

        $this->artisan('moedas:backup')->assertSuccessful();

        $backup = app(Backups::class)->listar()->sole();
        $this->assertSame('moedas-2026-11-20-0300.zip', $backup['nome']);

        $zip = new ZipArchive;
        $zip->open(app(Backups::class)->caminho($backup['nome']));
        $sql = $zip->getFromName('banco.sql');
        $this->assertStringContainsString('CREATE TABLE `users`', $sql);
        $this->assertStringContainsString('INSERT INTO `users`', $sql);
        $this->assertStringNotContainsString('INSERT INTO `sessions`', $sql);
        $this->assertSame('foto-ficticia', $zip->getFromName('fotos/'.str_repeat('a', 40).'.jpg'));
        $zip->close();

        $this->assertDatabaseHas('auditoria', ['acao' => 'backup_gerado']);
        $this->assertNotNull(\App\Models\Configuracao::where('chave', Backups::CHAVE_ULTIMA_EXECUCAO)->value('valor'));
    }

    public function test_apaga_os_backups_com_mais_de_30_dias(): void
    {
        $this->travelTo('2026-10-15 03:00');
        app(Backups::class)->gerar();
        $this->travelTo('2026-10-25 03:00');
        app(Backups::class)->gerar();

        $this->travelTo('2026-11-20 03:00');
        $this->artisan('moedas:backup')->assertSuccessful();

        $this->assertSame(['moedas-2026-11-20-0300.zip', 'moedas-2026-10-25-0300.zip'], app(Backups::class)->listar()->pluck('nome')->all());
    }

    public function test_so_admin_baixa_e_o_download_fica_na_auditoria(): void
    {
        $nome = app(Backups::class)->gerar();
        $url = route('gestor.auditoria.backups.baixar', ['arquivo' => $nome]);

        $this->get($url)->assertRedirect(route('login'));

        $this->entrarComo(User::factory()->create());
        $this->get($url)->assertForbidden();

        $this->entrarComo($this->admin);
        $this->get($url)->assertOk()->assertDownload($nome);
        $this->assertDatabaseHas('auditoria', ['acao' => 'backup_baixado', 'user_id' => $this->admin->id]);
    }

    public function test_nome_de_arquivo_inventado_nao_baixa(): void
    {
        $this->entrarComo($this->admin);

        $this->get('/gestor/auditoria/backups/moedas-2020-01-01-0000.zip')->assertNotFound();
        $this->get('/gestor/auditoria/backups/..%2F..%2F.env')->assertNotFound();
    }

    public function test_gerar_agora_pela_tela(): void
    {
        $this->entrarComo($this->admin);

        Livewire::test(ListaBackups::class)
            ->call('gerarAgora')
            ->assertSet('erro', null)
            ->assertSee('moedas-2026-11-20-0300.zip');
    }

    public function test_backup_esta_agendado_as_3h(): void
    {
        $evento = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command ?? '', 'moedas:backup'));

        $this->assertSame('0 3 * * *', $evento->expression);
    }
}
