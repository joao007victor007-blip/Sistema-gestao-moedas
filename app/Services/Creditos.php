<?php

namespace App\Services;

use App\Models\Acao;
use App\Models\Configuracao;
use App\Models\FaixaTempoEmpresa;
use App\Models\Movimentacao;
use App\Models\User;
use App\Support\Datas;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Créditos de entrada (ESCOPO 2.2) e créditos automáticos (2.3).
 *
 * A trava anual é garantida pelo índice único (user_id, chave_automatica,
 * ano_referencia) no banco (S-37), não só pelo código.
 * Todo crédito gera auditoria e um aviso para o colaborador.
 */
class Creditos
{
    public function __construct(private readonly Avisos $avisos) {}

    /**
     * Boas-vindas: uma vez na vida, no cadastro (manual ou importação).
     * A reativação não chama este método.
     */
    public function boasVindas(User $user): ?Movimentacao
    {
        $acao = Acao::sistema(Acao::BOAS_VINDAS);

        return $this->pagarAutomatico($user, Acao::BOAS_VINDAS, Movimentacao::ANO_BOAS_VINDAS, $acao->valor, $acao);
    }

    /**
     * Aniversário no cadastro: se o aniversário do ano da data do cadastro já
     * passou (o próprio dia conta como passado), paga na hora. Senão, o
     * crédito automático paga no dia. Com o interruptor do Aniversário
     * desligado, não paga.
     */
    public function aniversarioNoCadastro(User $user, CarbonInterface $dataCadastro): ?Movimentacao
    {
        if (! Configuracao::ligada(Configuracao::CREDITO_ANIVERSARIO)) {
            return null;
        }

        $ano = (int) $dataCadastro->format('Y');
        $aniversario = Datas::aniversarioNoAno($user->data_nascimento, $ano);

        if ($aniversario->gt($dataCadastro->copy()->startOfDay())) {
            return null;
        }

        return $this->aniversario($user, $ano);
    }

    /** Paga o Aniversário de um ano (respeitando a trava anual). */
    public function aniversario(User $user, int $ano): ?Movimentacao
    {
        $acao = Acao::sistema(Acao::ANIVERSARIO);

        return $this->pagarAutomatico($user, Acao::ANIVERSARIO, $ano, $acao->valor, $acao);
    }

    /**
     * Paga o Tempo de empresa de um ano, pelo valor da maior faixa com
     * N ≤ anos completos. Sem faixa aplicável (ou 0 anos), nada é pago.
     */
    public function tempoDeEmpresa(User $user, int $ano, int $anosCompletos): ?Movimentacao
    {
        if ($anosCompletos < 1) {
            return null;
        }

        $faixa = FaixaTempoEmpresa::paraAnos($anosCompletos);
        if ($faixa === null) {
            return null;
        }

        $descricao = 'Tempo de empresa: '.$anosCompletos.' '.($anosCompletos === 1 ? 'ano' : 'anos');

        return $this->pagarAutomatico($user, Acao::TEMPO_EMPRESA, $ano, $faixa->valor, Acao::sistema(Acao::TEMPO_EMPRESA), $descricao);
    }

    /**
     * Grava um crédito automático. Devolve null (sem erro) se a pessoa está
     * inativa, se o valor é zero ou se o crédito daquele ano já foi pago.
     */
    public function pagarAutomatico(User $user, string $chave, int $ano, int $valor, Acao $acao, ?string $descricao = null): ?Movimentacao
    {
        if (! $user->estaAtivo() || $valor <= 0) {
            return null;
        }

        $jaPago = Movimentacao::where('user_id', $user->getKey())
            ->where('chave_automatica', $chave)
            ->where('ano_referencia', $ano)
            ->exists();

        if ($jaPago) {
            return null;
        }

        try {
            $movimentacao = Movimentacao::create([
                'user_id' => $user->getKey(),
                'valor' => $valor,
                'origem' => Movimentacao::ORIGEM_SISTEMA,
                'acao_id' => $acao->getKey(),
                'descricao' => $descricao ?? $acao->nome,
                'autor_id' => null, // Sistema
                'chave_automatica' => $chave,
                'ano_referencia' => $ano,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Outra execução pagou ao mesmo tempo: o índice único impediu a duplicidade.
            return null;
        }

        Auditoria::registrar('credito_automatico', $movimentacao, depois: [
            'colaborador_id' => $user->getKey(),
            'cpf' => $user->cpf,
            'chave' => $chave,
            'ano' => $ano,
            'valor' => $valor,
        ]);

        $this->avisos->deMovimentacao($user->getKey(), $valor, $movimentacao->descricao);

        return $movimentacao;
    }
}
