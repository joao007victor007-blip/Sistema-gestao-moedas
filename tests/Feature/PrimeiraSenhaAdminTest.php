<?php

namespace Tests\Feature;

use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Notifications\LinkPrimeiraSenha;
use App\Services\Senhas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Primeiro acesso do admin (S-20, S-21) e comando moedas:criar-admin.
 */
class PrimeiraSenhaAdminTest extends TestCase
{
    use RefreshDatabase;

    private const SENHA_FORTE = 'NovaSenhaForte2026';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** Envia o link e devolve o endereço que foi no e-mail. */
    private function enviarLink(User $admin): string
    {
        app(Senhas::class)->enviarLinkPrimeiraSenha($admin);

        $url = null;
        Notification::assertSentTo($admin, LinkPrimeiraSenha::class, function (LinkPrimeiraSenha $n) use ($admin, &$url) {
            $url = $n->toMail($admin)->actionUrl;

            return true;
        });

        return $url;
    }

    /** O último link enviado (quando há mais de um). */
    private function ultimoLink(User $admin): string
    {
        return collect(Notification::sent($admin, LinkPrimeiraSenha::class))
            ->map(fn (LinkPrimeiraSenha $n) => $n->toMail($admin)->actionUrl)
            ->last();
    }

    public function test_link_funciona_uma_vez_e_ja_entra_no_gestor(): void
    {
        $admin = User::factory()->adminSemSenha()->create();
        $url = $this->enviarLink($admin);

        $this->get($url)->assertOk()->assertSee('Criar minha senha');

        $this->post($url, ['password' => self::SENHA_FORTE, 'password_confirmation' => self::SENHA_FORTE])
            ->assertRedirect(route('gestor.dashboard'));
        $this->assertAuthenticatedAs($admin);

        // Segunda vez: link inválido.
        $this->post('/sair');
        $this->get($url)->assertStatus(410)->assertSee('Este link não vale mais');
        $this->post($url, ['password' => 'OutraSenhaForte2026', 'password_confirmation' => 'OutraSenhaForte2026'])
            ->assertStatus(410);

        // A senha criada vale para entrar.
        $this->post('/entrar', ['cpf' => $admin->cpf, 'senha' => self::SENHA_FORTE])
            ->assertRedirect(route('gestor.dashboard'));
    }

    public function test_link_expira_em_7_dias(): void
    {
        $admin = User::factory()->adminSemSenha()->create();
        $url = $this->enviarLink($admin);

        $this->travel(7)->days();
        $this->travel(-1)->minutes();
        $this->get($url)->assertOk();

        $this->travel(2)->minutes();
        $this->get($url)->assertStatus(410);
    }

    public function test_reenviar_invalida_o_link_anterior(): void
    {
        $admin = User::factory()->adminSemSenha()->create();
        $primeiro = $this->enviarLink($admin);

        app(Senhas::class)->enviarLinkPrimeiraSenha($admin);
        $segundo = $this->ultimoLink($admin);

        $this->assertNotSame($primeiro, $segundo);
        $this->get($primeiro)->assertStatus(410);
        $this->get($segundo)->assertOk();
    }

    public function test_link_inventado_e_invalido(): void
    {
        $this->get('/criar-senha/'.str_repeat('a', 64))->assertStatus(410);
    }

    public function test_senha_curta_e_recusada_com_a_regra_explicada(): void
    {
        $admin = User::factory()->adminSemSenha()->create();
        $url = $this->enviarLink($admin);

        $this->from($url)->post($url, ['password' => 'Curta123', 'password_confirmation' => 'Curta123'])
            ->assertSessionHasErrors(['password' => 'O campo senha precisa ter pelo menos 12 caracteres.']);
        $this->assertGuest();
    }

    public function test_senha_sem_numeros_ou_sem_letras_e_recusada(): void
    {
        $admin = User::factory()->adminSemSenha()->create();
        $url = $this->enviarLink($admin);

        $this->from($url)->post($url, ['password' => 'SomenteLetrasAqui', 'password_confirmation' => 'SomenteLetrasAqui'])
            ->assertSessionHasErrors(['password' => 'A senha precisa ter pelo menos um número.']);

        $this->from($url)->post($url, ['password' => '123456789012345', 'password_confirmation' => '123456789012345'])
            ->assertSessionHasErrors(['password' => 'A senha precisa ter pelo menos uma letra.']);
    }

    public function test_confirmacao_diferente_e_recusada(): void
    {
        $admin = User::factory()->adminSemSenha()->create();
        $url = $this->enviarLink($admin);

        $this->from($url)->post($url, ['password' => self::SENHA_FORTE, 'password_confirmation' => 'OutraCoisa2026x'])
            ->assertSessionHasErrors('password');
    }

    public function test_link_de_admin_inativado_nao_vale(): void
    {
        $admin = User::factory()->adminSemSenha()->create();
        $url = $this->enviarLink($admin);

        $admin->update(['ativo' => false]);

        $this->get($url)->assertStatus(410);
    }

    public function test_link_so_e_enviado_para_admin_com_email(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(Senhas::class)->enviarLinkPrimeiraSenha(User::factory()->create());
    }

    public function test_banco_guarda_so_o_hash_do_token(): void
    {
        $admin = User::factory()->adminSemSenha()->create();
        $url = $this->enviarLink($admin);
        $token = basename(parse_url($url, PHP_URL_PATH));

        $this->assertDatabaseMissing('tokens_primeira_senha', ['token_hash' => $token]);
        $this->assertDatabaseHas('tokens_primeira_senha', ['token_hash' => hash('sha256', $token)]);
    }

    public function test_comando_cria_admin_e_envia_o_link(): void
    {
        $this->artisan('moedas:criar-admin', [
            '--nome' => 'Admin Fictício da Silva',
            '--cpf' => '219.948.164-65',
            '--email' => 'admin.ficticio@exemplo.test',
            '--nascimento' => '15/03/1988',
            '--admissao' => '01/06/2018',
        ])->assertSuccessful();

        $admin = User::where('cpf', '21994816465')->sole();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->estaAtivo());
        $this->assertFalse($admin->usaSenhaPadrao());
        $this->assertSame('1988-03-15', $admin->data_nascimento->format('Y-m-d'));

        Notification::assertSentTo($admin, LinkPrimeiraSenha::class);

        $criacao = RegistroAuditoria::where('acao', 'admin_criado')->sole();
        $this->assertNull($criacao->user_id, 'Ação pelo comando deve ter autor "Sistema".');
        $this->assertSame('***.948.164-**', $criacao->depois['cpf']);
    }

    public function test_comando_pergunta_os_dados_quando_nao_informados(): void
    {
        $this->artisan('moedas:criar-admin')
            ->expectsQuestion('Nome completo', 'Admin Interativo')
            ->expectsQuestion('CPF', '62123627933')
            ->expectsQuestion('E-mail corporativo', 'interativo@exemplo.test')
            ->expectsQuestion('Data de nascimento (dd/mm/aaaa)', '02/11/1992')
            ->expectsQuestion('Data de admissão (dd/mm/aaaa)', '14/09/2020')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['cpf' => '62123627933', 'is_admin' => true]);
    }

    public function test_comando_recusa_cpf_invalido_ou_repetido(): void
    {
        $base = [
            '--nome' => 'Admin Teste',
            '--email' => 'a@exemplo.test',
            '--nascimento' => '01/01/1990',
            '--admissao' => '01/01/2020',
        ];

        $this->artisan('moedas:criar-admin', $base + ['--cpf' => '111.111.111-11'])
            ->expectsOutputToContain('O CPF informado não é válido.')
            ->assertFailed();

        User::factory()->create(['cpf' => '21994816465']);
        $this->artisan('moedas:criar-admin', $base + ['--cpf' => '21994816465'])
            ->expectsOutputToContain('Este CPF já está cadastrado.')
            ->assertFailed();

        $this->assertSame(0, User::where('is_admin', true)->count());
        Notification::assertNothingSent();
    }

    public function test_comando_recusa_admissao_antes_do_nascimento(): void
    {
        $this->artisan('moedas:criar-admin', [
            '--nome' => 'Admin Teste',
            '--cpf' => '21994816465',
            '--email' => 'a@exemplo.test',
            '--nascimento' => '01/01/1990',
            '--admissao' => '01/01/1980',
        ])->expectsOutputToContain('antes do nascimento')->assertFailed();
    }
}
