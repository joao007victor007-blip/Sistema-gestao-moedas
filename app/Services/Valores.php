<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocio;
use App\Models\Acao;
use App\Models\Configuracao;
use App\Models\FaixaTempoEmpresa;
use Illuminate\Support\Facades\DB;

/**
 * Tabela de valores, faixas de Tempo de empresa e interruptores dos créditos
 * automáticos (ESCOPO 2.4). Toda alteração vai para a auditoria com antes/depois.
 */
class Valores
{
    public const VALOR_MAXIMO = 100000;

    public function criarAcao(string $nome, string $tipo, int $valor): Acao
    {
        $nome = $this->validarNome($nome);
        $this->validarValor($valor);

        if (! in_array($tipo, [Acao::CREDITO, Acao::DEBITO], true)) {
            throw new RegraDeNegocio('Escolha se a ação é crédito ou débito.');
        }
        if (Acao::where('nome', $nome)->exists()) {
            throw new RegraDeNegocio('Já existe uma ação com esse nome.');
        }

        $acao = Acao::create(['nome' => $nome, 'tipo' => $tipo, 'valor' => $valor, 'ativa' => true]);
        Auditoria::registrar('acao_criada', $acao, depois: $acao->only('nome', 'tipo', 'valor'));

        return $acao;
    }

    /**
     * Muda nome e valor. O valor novo vale dali em diante: movimentações
     * antigas guardam o valor da época.
     */
    public function atualizarAcao(Acao $acao, string $nome, int $valor): void
    {
        $nome = $this->validarNome($nome);

        if ($acao->chave_sistema === Acao::TEMPO_EMPRESA) {
            // O valor de Tempo de empresa vem das faixas.
            $valor = 0;
        } else {
            $this->validarValor($valor);
        }

        if ($acao->eDoSistema() && $nome !== $acao->nome) {
            throw new RegraDeNegocio('O nome das ações do sistema não pode ser alterado.');
        }
        if (Acao::where('nome', $nome)->whereKeyNot($acao->getKey())->exists()) {
            throw new RegraDeNegocio('Já existe uma ação com esse nome.');
        }

        $antes = $acao->only('nome', 'valor');
        $acao->update(['nome' => $nome, 'valor' => $valor]);

        if ($antes !== $acao->only('nome', 'valor')) {
            Auditoria::registrar('acao_alterada', $acao, $antes, $acao->only('nome', 'valor'));
        }
    }

    public function definirAtiva(Acao $acao, bool $ativa): void
    {
        if ($acao->eDoSistema() && ! $ativa) {
            throw new RegraDeNegocio('As ações do sistema não podem ser inativadas.');
        }

        if ($acao->ativa === $ativa) {
            return;
        }

        $acao->update(['ativa' => $ativa]);
        Auditoria::registrar($ativa ? 'acao_ativada' : 'acao_inativada', $acao, ['ativa' => ! $ativa], ['ativa' => $ativa]);
    }

    public function excluirAcao(Acao $acao): void
    {
        DB::transaction(function () use ($acao) {
            if ($acao->eDoSistema()) {
                throw new RegraDeNegocio('As ações do sistema não podem ser excluídas.');
            }
            if ($acao->movimentacoes()->exists()) {
                throw new RegraDeNegocio('Esta ação já foi usada em movimentações e não pode ser excluída. Você pode inativá-la.');
            }

            Auditoria::registrar('acao_excluida', $acao, $acao->only('nome', 'tipo', 'valor'));
            $acao->delete();
        });
    }

    public function salvarFaixa(int $anosMinimos, int $valor, ?FaixaTempoEmpresa $faixa = null): FaixaTempoEmpresa
    {
        if ($anosMinimos < 1 || $anosMinimos > 80) {
            throw new RegraDeNegocio('Informe a quantidade de anos (de 1 a 80).');
        }
        $this->validarValor($valor);

        $repetida = FaixaTempoEmpresa::where('anos_minimos', $anosMinimos)
            ->when($faixa, fn ($q) => $q->whereKeyNot($faixa->getKey()))
            ->exists();
        if ($repetida) {
            throw new RegraDeNegocio("Já existe uma faixa para {$anosMinimos} ano(s).");
        }

        if ($faixa === null) {
            $faixa = FaixaTempoEmpresa::create(['anos_minimos' => $anosMinimos, 'valor' => $valor]);
            Auditoria::registrar('faixa_criada', $faixa, depois: $faixa->only('anos_minimos', 'valor'));

            return $faixa;
        }

        $antes = $faixa->only('anos_minimos', 'valor');
        $faixa->update(['anos_minimos' => $anosMinimos, 'valor' => $valor]);
        Auditoria::registrar('faixa_alterada', $faixa, $antes, $faixa->only('anos_minimos', 'valor'));

        return $faixa;
    }

    public function excluirFaixa(FaixaTempoEmpresa $faixa): void
    {
        Auditoria::registrar('faixa_excluida', $faixa, $faixa->only('anos_minimos', 'valor'));
        $faixa->delete();
    }

    /** Liga ou desliga um crédito automático (credito_aniversario, credito_tempo_empresa). */
    public function definirAutomacao(string $chave, bool $ligada): void
    {
        if (! in_array($chave, [Configuracao::CREDITO_ANIVERSARIO, Configuracao::CREDITO_TEMPO_EMPRESA], true)) {
            throw new RegraDeNegocio('Automação desconhecida.');
        }

        $config = Configuracao::firstOrCreate(['chave' => $chave], ['valor' => '1']);
        $antes = $config->valor === '1';

        if ($antes === $ligada) {
            return;
        }

        $config->update(['valor' => $ligada ? '1' : '0']);
        Auditoria::registrar($ligada ? 'automacao_ligada' : 'automacao_desligada', $config, ['ligada' => $antes], ['ligada' => $ligada]);
    }

    private function validarNome(string $nome): string
    {
        $nome = trim(preg_replace('/\s+/u', ' ', $nome));

        if ($nome === '' || mb_strlen($nome) > 100) {
            throw new RegraDeNegocio('Informe um nome com até 100 caracteres.');
        }

        return $nome;
    }

    private function validarValor(int $valor): void
    {
        if ($valor < 1 || $valor > self::VALOR_MAXIMO) {
            throw new RegraDeNegocio('O valor precisa ser um número inteiro entre 1 e '.number_format(self::VALOR_MAXIMO, 0, ',', '.').'.');
        }
    }
}
