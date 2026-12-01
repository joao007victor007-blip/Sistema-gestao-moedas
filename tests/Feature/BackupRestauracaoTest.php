<?php

namespace Tests\Feature;

use App\Models\Movimentacao;
use App\Models\User;
use App\Services\Backups;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * S-64: o backup restaura o banco com os mesmos dados.
 * (Usa DatabaseMigrations porque a restauração recria as tabelas, o que não
 * cabe dentro de uma transação de teste.)
 */
class BackupRestauracaoTest extends TestCase
{
    use DatabaseMigrations;

    public function test_restaurar_o_backup_devolve_os_mesmos_dados(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['nome' => "D'Ávila \"Aspas\" Fictício"]);
        Movimentacao::create(['user_id' => $user->id, 'valor' => 70, 'origem' => 'sistema', 'descricao' => 'Saldo importado']);
        Movimentacao::create(['user_id' => $user->id, 'valor' => -15, 'origem' => 'outro_motivo', 'descricao' => "Linha com ; e \\ barra"]);

        $antes = [
            'users' => DB::table('users')->orderBy('id')->get()->toArray(),
            'movimentacoes' => DB::table('movimentacoes')->orderBy('id')->get()->toArray(),
            'acoes' => DB::table('acoes')->orderBy('id')->get()->toArray(),
        ];

        $nome = app(Backups::class)->gerar();
        $zip = new ZipArchive;
        $zip->open(app(Backups::class)->caminho($nome));
        $sql = $zip->getFromName('banco.sql');
        $zip->close();

        // Simula a perda total: apaga todas as tabelas.
        Schema::disableForeignKeyConstraints();
        foreach (array_map(fn ($t) => array_values((array) $t)[0], DB::select('SHOW TABLES')) as $tabela) {
            Schema::drop($tabela);
        }
        Schema::enableForeignKeyConstraints();
        $this->assertFalse(Schema::hasTable('users'));

        DB::unprepared($sql);

        $this->assertEquals($antes['users'], DB::table('users')->orderBy('id')->get()->toArray());
        $this->assertEquals($antes['movimentacoes'], DB::table('movimentacoes')->orderBy('id')->get()->toArray());
        $this->assertEquals($antes['acoes'], DB::table('acoes')->orderBy('id')->get()->toArray());
    }
}
