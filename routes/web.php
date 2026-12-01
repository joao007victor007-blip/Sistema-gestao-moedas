<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PrimeiraSenhaController;
use App\Http\Controllers\Gestor\BackupDownloadController;
use App\Http\Controllers\Gestor\PaginasController;
use App\Http\Controllers\ColaboradorController;
use App\Http\Controllers\FotoProdutoController;
use App\Http\Controllers\MinhaContaController;
use App\Services\Fotos;
use Illuminate\Support\Facades\Route;

// Visitantes: login e primeira senha do admin.
Route::middleware('guest')->group(function () {
    Route::get('/entrar', [LoginController::class, 'mostrar'])->name('login');
    Route::post('/entrar', [LoginController::class, 'entrar'])->name('login.entrar');

    Route::get('/criar-senha/{token}', [PrimeiraSenhaController::class, 'mostrar'])->name('primeira-senha');
    Route::post('/criar-senha/{token}', [PrimeiraSenhaController::class, 'salvar'])
        ->middleware('throttle:10,1')
        ->name('primeira-senha.salvar');
});

// Logados e ativos (S-28). A sessão do admin expira com 30 min sem uso (S-24).
Route::middleware(['auth', 'ativo', 'sessao.admin'])->group(function () {
    Route::post('/sair', [LoginController::class, 'sair'])->name('logout');

    // Moedas Horizonte (painel do colaborador). Só os dados de quem está logado.
    Route::get('/', [ColaboradorController::class, 'inicio'])->name('inicio');
    Route::get('/loja', [ColaboradorController::class, 'loja'])->name('loja');
    Route::get('/pedidos', [ColaboradorController::class, 'pedidos'])->name('pedidos');
    Route::get('/pedidos/{resgate}', [ColaboradorController::class, 'pedido'])->whereNumber('resgate')->name('pedidos.detalhe');
    Route::get('/avisos', [ColaboradorController::class, 'avisos'])->name('avisos');
    Route::get('/parceiros', [ColaboradorController::class, 'parceiros'])->name('parceiros');
    Route::get('/minha-conta', [MinhaContaController::class, 'mostrar'])->name('minha-conta');
    Route::put('/minha-conta/senha', [MinhaContaController::class, 'trocarSenha'])->name('minha-conta.senha');

    // S-50: fotos dos produtos, só para quem está logado (colaboradores e admins).
    Route::get('/fotos/produtos/{arquivo}', FotoProdutoController::class)
        ->where('arquivo', Fotos::PADRAO_NOME)
        ->name('fotos.produto');

    // Gestor Moedas (só admins).
    Route::middleware('admin')->prefix('gestor')->name('gestor.')->group(function () {
        Route::view('/', 'gestor.dashboard')->name('dashboard');

        Route::get('/cargos-setores', [PaginasController::class, 'cargosSetores'])->name('cargos-setores');
        Route::get('/valores', [PaginasController::class, 'valores'])->name('valores');
        Route::get('/importacao', [PaginasController::class, 'importacao'])->name('importacao');
        Route::get('/movimentacoes', [PaginasController::class, 'movimentacoes'])->name('movimentacoes');
        Route::get('/saldos', [PaginasController::class, 'saldos'])->name('saldos.index');
        Route::get('/saldos/{user}', [PaginasController::class, 'historico'])->whereNumber('user')->name('saldos.historico');

        Route::get('/fornecedores', [PaginasController::class, 'fornecedores'])->name('fornecedores.index');
        Route::get('/fornecedores/novo', [PaginasController::class, 'novoFornecedor'])->name('fornecedores.novo');
        Route::get('/fornecedores/{fornecedor}/editar', [PaginasController::class, 'editarFornecedor'])->whereNumber('fornecedor')->name('fornecedores.editar');

        Route::get('/loja', [PaginasController::class, 'loja'])->name('loja.index');
        Route::get('/loja/novo', [PaginasController::class, 'novoProduto'])->name('loja.novo');
        Route::get('/loja/{produto}/editar', [PaginasController::class, 'editarProduto'])->whereNumber('produto')->name('loja.editar');

        Route::get('/parceiros', [PaginasController::class, 'parceiros'])->name('parceiros');
        Route::get('/orcamento', [PaginasController::class, 'orcamento'])->name('orcamento');
        Route::get('/resgates', [PaginasController::class, 'resgates'])->name('resgates');

        Route::get('/auditoria', [PaginasController::class, 'auditoria'])->name('auditoria.index');
        Route::get('/auditoria/status', [PaginasController::class, 'statusSistema'])->name('auditoria.status');
        Route::get('/auditoria/backups', [PaginasController::class, 'backups'])->name('auditoria.backups');
        Route::get('/auditoria/backups/{arquivo}', BackupDownloadController::class)
            ->where('arquivo', 'moedas-\d{4}-\d{2}-\d{2}-\d{4}\.zip')
            ->name('auditoria.backups.baixar');

        Route::get('/colaboradores', [PaginasController::class, 'colaboradores'])->name('colaboradores.index');
        Route::get('/colaboradores/novo', [PaginasController::class, 'novoColaborador'])->name('colaboradores.novo');
        Route::get('/colaboradores/{user}', [PaginasController::class, 'fichaColaborador'])->whereNumber('user')->name('colaboradores.ficha');
        Route::get('/colaboradores/{user}/editar', [PaginasController::class, 'editarColaborador'])->whereNumber('user')->name('colaboradores.editar');
    });
});
