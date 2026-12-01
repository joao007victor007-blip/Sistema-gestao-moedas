<?php

namespace App\Logging;

use App\Support\Cpf;
use Illuminate\Log\Logger;
use Monolog\LogRecord;

/**
 * S-58: os logs nunca guardam CPF completo nem senhas.
 *
 * Erros de banco costumam trazer os valores na mensagem (ex.: "Duplicate entry
 * '21994816465' for key 'users_cpf_unique'"). Este filtro mascara qualquer
 * sequência com cara de CPF (11 dígitos, com ou sem pontuação) antes de gravar,
 * e troca campos de senha por "***".
 */
class MascararDadosPessoais
{
    private const CAMPOS_SENSIVEIS = ['password', 'senha', 'senha_atual', 'password_confirmation', 'token', 'remember_token'];

    public function __invoke(Logger $logger): void
    {
        foreach ($logger->getHandlers() as $handler) {
            $handler->pushProcessor(fn (LogRecord $registro) => $registro->with(
                message: self::mascarar($registro->message),
                context: self::limpar($registro->context),
                extra: self::limpar($registro->extra),
            ));
        }
    }

    public static function mascarar(string $texto): string
    {
        // 11 dígitos isolados (não parte de um número maior) ou no formato 000.000.000-00.
        return preg_replace_callback(
            '/(?<![\d.\-])(\d{3}\.?\d{3}\.?\d{3}-?\d{2})(?![\d.\-]?\d)/',
            fn (array $m) => Cpf::mascarar($m[1]),
            $texto,
        );
    }

    /**
     * @param  array<mixed>  $dados
     * @return array<mixed>
     */
    private static function limpar(array $dados): array
    {
        foreach ($dados as $chave => $valor) {
            if (is_string($chave) && in_array(strtolower($chave), self::CAMPOS_SENSIVEIS, true)) {
                $dados[$chave] = '***';
            } elseif (is_string($valor)) {
                $dados[$chave] = self::mascarar($valor);
            } elseif (is_array($valor)) {
                $dados[$chave] = self::limpar($valor);
            } elseif ($valor instanceof \Throwable) {
                // A exceção vira texto (mensagem + pilha) já mascarado: a mensagem de
                // um erro de banco pode conter o CPF que causou o erro.
                $dados[$chave] = self::mascarar(get_class($valor).': '.$valor->getMessage()."\n".$valor->getTraceAsString());
            }
        }

        return $dados;
    }
}
