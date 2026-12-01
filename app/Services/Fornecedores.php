<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocio;
use App\Models\Fornecedor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Fornecedores e modelo de fluxo de entrega (ESCOPO seção 4).
 *
 * Todo fluxo tem exatamente uma etapa "Entregue ao colaborador" (obrigatória,
 * sem renomear nem remover), em qualquer posição: ex. voucher entregue antes
 * da emissão da nota (decisão de 28/11/2026). Mudar o modelo não altera
 * resgates já aprovados: a aprovação copia as etapas.
 */
class Fornecedores
{
    public const MAX_ETAPAS = 15;

    /**
     * @param  array<string, mixed>  $dados  nome, contato_nome, telefone, email
     * @param  array<int, string>  $etapas  todas as etapas, na ordem, incluindo "Entregue ao colaborador"
     */
    public function salvar(?Fornecedor $fornecedor, array $dados, array $etapas): Fornecedor
    {
        $dados = $this->validar($dados, $fornecedor);
        $etapas = $this->validarEtapas($etapas);

        return DB::transaction(function () use ($fornecedor, $dados, $etapas) {
            $antes = $fornecedor ? $this->instantaneo($fornecedor) : null;

            if ($fornecedor === null) {
                $fornecedor = Fornecedor::create($dados + ['ativo' => true]);
            } else {
                $fornecedor->update($dados);
            }

            $fornecedor->etapas()->delete();
            foreach ($etapas as $indice => $nome) {
                $fornecedor->etapas()->create([
                    'ordem' => $indice + 1,
                    'nome' => $nome,
                    'e_entrega' => $nome === Fornecedor::ETAPA_ENTREGA,
                ]);
            }

            $depois = $this->instantaneo($fornecedor->fresh());

            if ($antes === null) {
                Auditoria::registrar('fornecedor_criado', $fornecedor, depois: $depois);
            } elseif ($antes !== $depois) {
                Auditoria::registrar('fornecedor_alterado', $fornecedor, $antes, $depois);
            }

            return $fornecedor;
        });
    }

    public function definirAtivo(Fornecedor $fornecedor, bool $ativo): void
    {
        if ($fornecedor->ativo === $ativo) {
            return;
        }

        $fornecedor->update(['ativo' => $ativo]);
        Auditoria::registrar($ativo ? 'fornecedor_ativado' : 'fornecedor_inativado', $fornecedor, ['ativo' => ! $ativo], ['ativo' => $ativo]);
    }

    /** Só fornecedor sem produtos (ex.: cadastrado por engano). Com produtos, inative. */
    public function excluir(Fornecedor $fornecedor): void
    {
        DB::transaction(function () use ($fornecedor) {
            if ($fornecedor->produtos()->exists()) {
                throw new RegraDeNegocio('Este fornecedor tem produtos e não pode ser excluído. Você pode inativá-lo.');
            }

            Auditoria::registrar('fornecedor_excluido', $fornecedor, $this->instantaneo($fornecedor));
            $fornecedor->delete();
        });
    }

    /**
     * Valida a lista completa: exatamente uma "Entregue ao colaborador" (em
     * qualquer posição), as demais com nome, sem repetir.
     *
     * @param  array<int, mixed>  $etapas
     * @return array<int, string>
     */
    public function validarEtapas(array $etapas): array
    {
        $limpas = [];
        $entregas = 0;

        foreach ($etapas as $etapa) {
            $nome = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $etapa)));

            if ($this->chave($nome) === $this->chave(Fornecedor::ETAPA_ENTREGA)) {
                $entregas++;
                $limpas[] = Fornecedor::ETAPA_ENTREGA;

                continue;
            }

            if ($nome === '') {
                throw new RegraDeNegocio('Uma das etapas está sem nome.');
            }
            if (mb_strlen($nome) > 100) {
                throw new RegraDeNegocio('O nome da etapa pode ter no máximo 100 caracteres.');
            }
            if (in_array($this->chave($nome), array_map(fn ($n) => $this->chave($n), $limpas), true)) {
                throw new RegraDeNegocio("A etapa \"{$nome}\" está repetida.");
            }

            $limpas[] = $nome;
        }

        if ($entregas === 0) {
            throw new RegraDeNegocio('O fluxo precisa ter a etapa "'.Fornecedor::ETAPA_ENTREGA.'".');
        }
        if ($entregas > 1) {
            throw new RegraDeNegocio('A etapa "'.Fornecedor::ETAPA_ENTREGA.'" só pode aparecer uma vez.');
        }
        if (count($limpas) > self::MAX_ETAPAS + 1) {
            throw new RegraDeNegocio('O fluxo pode ter no máximo '.self::MAX_ETAPAS.' etapas além da entrega.');
        }

        return $limpas;
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function validar(array $dados, ?Fornecedor $fornecedor): array
    {
        $dados['nome'] = trim(preg_replace('/\s+/u', ' ', (string) ($dados['nome'] ?? '')));
        $dados['contato_nome'] = trim((string) ($dados['contato_nome'] ?? '')) ?: null;
        $dados['telefone'] = preg_replace('/\D/', '', (string) ($dados['telefone'] ?? '')) ?: null;
        $dados['email'] = mb_strtolower(trim((string) ($dados['email'] ?? ''))) ?: null;

        return Validator::make($dados, [
            'nome' => ['required', 'string', 'max:150', Rule::unique('fornecedores', 'nome')->ignore($fornecedor?->getKey())],
            'contato_nome' => ['nullable', 'string', 'max:150'],
            'telefone' => ['nullable', 'regex:/^\d{10,11}$/'],
            'email' => ['nullable', 'email', 'max:255'],
        ], [
            'nome.unique' => 'Já existe um fornecedor com esse nome.',
            'telefone.regex' => 'O telefone precisa ter DDD + número (10 ou 11 dígitos).',
        ])->validate();
    }

    /** @return array<string, mixed> */
    private function instantaneo(Fornecedor $fornecedor): array
    {
        return $fornecedor->only('nome', 'contato_nome', 'telefone', 'email') + [
            'etapas' => $fornecedor->fluxoCompleto(),
        ];
    }

    private function chave(string $nome): string
    {
        return Str::ascii(mb_strtolower($nome));
    }
}
