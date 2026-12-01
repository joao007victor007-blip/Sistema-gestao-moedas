<?php

namespace App\Services;

use App\Models\Parceiro;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Cadastro de parceiros (só informativo). Toda alteração vai para a auditoria.
 * Textos sem HTML (S-53); as informações podem ter várias linhas.
 */
class Parceiros
{
    public const TAMANHO_BENEFICIO = 100;

    public const TAMANHO_INFORMACOES = 2000;

    /**
     * @param  array<string, mixed>  $dados  nome, beneficio, informacoes (opcional)
     */
    public function salvar(?Parceiro $parceiro, array $dados): Parceiro
    {
        $dados = $this->validar($dados, $parceiro);

        return DB::transaction(function () use ($parceiro, $dados) {
            if ($parceiro === null) {
                $parceiro = Parceiro::create($dados + ['ativo' => true]);
                Auditoria::registrar('parceiro_criado', $parceiro, depois: $dados);

                return $parceiro;
            }

            $antes = $parceiro->only('nome', 'beneficio', 'informacoes');
            $parceiro->update($dados);
            $depois = $parceiro->only('nome', 'beneficio', 'informacoes');

            if ($antes !== $depois) {
                Auditoria::registrar('parceiro_alterado', $parceiro, $antes, $depois);
            }

            return $parceiro;
        });
    }

    public function definirAtivo(Parceiro $parceiro, bool $ativo): void
    {
        if ($parceiro->ativo === $ativo) {
            return;
        }

        $parceiro->update(['ativo' => $ativo]);
        Auditoria::registrar($ativo ? 'parceiro_ativado' : 'parceiro_inativado', $parceiro, ['ativo' => ! $ativo], ['ativo' => $ativo]);
    }

    public function excluir(Parceiro $parceiro): void
    {
        DB::transaction(function () use ($parceiro) {
            Auditoria::registrar('parceiro_excluido', $parceiro, $parceiro->only('nome', 'beneficio', 'informacoes'));
            $parceiro->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{nome: string, beneficio: string, informacoes: ?string}
     */
    private function validar(array $dados, ?Parceiro $parceiro): array
    {
        $linha = fn ($v) => trim(preg_replace('/\s+/u', ' ', strip_tags((string) $v)));
        // Informações: mantém as quebras de linha, sem HTML e sem linhas em branco repetidas.
        $informacoes = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', strip_tags((string) ($dados['informacoes'] ?? '')))));

        $limpos = [
            'nome' => $linha($dados['nome'] ?? ''),
            'beneficio' => $linha($dados['beneficio'] ?? ''),
            'informacoes' => $informacoes !== '' ? $informacoes : null,
        ];

        Validator::make($limpos, [
            'nome' => ['required', 'string', 'max:150', Rule::unique('parceiros', 'nome')->ignore($parceiro?->getKey())],
            'beneficio' => ['required', 'string', 'max:'.self::TAMANHO_BENEFICIO],
            'informacoes' => ['nullable', 'string', 'max:'.self::TAMANHO_INFORMACOES],
        ], [
            'nome.required' => 'Informe o nome do parceiro.',
            'nome.unique' => 'Já existe um parceiro com esse nome.',
            'beneficio.required' => 'Informe a frase curta do benefício.',
            'beneficio.max' => 'A frase curta pode ter no máximo '.self::TAMANHO_BENEFICIO.' caracteres.',
            'informacoes.max' => 'As informações podem ter no máximo '.self::TAMANHO_INFORMACOES.' caracteres.',
        ])->validate();

        return $limpos;
    }
}
