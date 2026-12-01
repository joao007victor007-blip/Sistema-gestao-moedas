<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocio;
use App\Models\Fornecedor;
use App\Models\Produto;
use App\Support\Dinheiro;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Produtos da loja (ESCOPO seção 4). Toda alteração vai para a auditoria,
 * inclusive mudança de preço (valor antes e depois).
 */
class Produtos
{
    public const MAX_MOEDAS = 100000;

    public const MAX_CENTAVOS = 99999999; // R$ 999.999,99

    public function __construct(private readonly Fotos $fotos) {}

    /**
     * @param  array<string, mixed>  $dados  nome, descricao, fornecedor_id, valor_real (texto "1.234,56"),
     *                                       valor_moedas, controla_estoque, estoque
     */
    public function salvar(?Produto $produto, array $dados, ?UploadedFile $foto = null, bool $removerFoto = false): Produto
    {
        $dados = $this->validar($dados, $produto);
        $novaFoto = $foto ? $this->fotos->salvar($foto) : null;

        try {
            return DB::transaction(function () use ($produto, $dados, $novaFoto, $removerFoto) {
                $antes = $produto ? $this->instantaneo($produto) : null;
                $fotoAntiga = $produto?->foto;

                if ($novaFoto) {
                    $dados['foto'] = $novaFoto;
                } elseif ($removerFoto) {
                    $dados['foto'] = null;
                }

                if ($produto === null) {
                    $produto = Produto::create($dados + ['ativo' => true]);
                    Auditoria::registrar('produto_criado', $produto, depois: $this->instantaneo($produto));
                } else {
                    $produto->update($dados);
                    $depois = $this->instantaneo($produto);
                    $mudou = array_keys(array_diff_assoc(array_map('strval', $depois), array_map('strval', $antes)));
                    if ($mudou !== []) {
                        Auditoria::registrar(
                            'produto_alterado',
                            $produto,
                            array_intersect_key($antes, array_flip($mudou)),
                            array_intersect_key($depois, array_flip($mudou)),
                        );
                    }
                }

                if (($novaFoto || $removerFoto) && $fotoAntiga) {
                    DB::afterCommit(fn () => $this->fotos->apagar($fotoAntiga));
                }

                return $produto;
            });
        } catch (\Throwable $e) {
            // Se a gravação falhar, a foto recém-processada não fica órfã.
            $this->fotos->apagar($novaFoto);
            throw $e;
        }
    }

    public function definirAtivo(Produto $produto, bool $ativo): void
    {
        if ($produto->ativo === $ativo) {
            return;
        }

        $produto->update(['ativo' => $ativo]);
        Auditoria::registrar($ativo ? 'produto_ativado' : 'produto_inativado', $produto, ['ativo' => ! $ativo], ['ativo' => $ativo]);
    }

    /** Produto com pedidos não pode ser excluído, só inativado. */
    public function excluir(Produto $produto): void
    {
        if ($produto->possuiPedidos()) {
            throw new RegraDeNegocio('Este produto já tem pedidos e não pode ser excluído. Você pode inativá-lo.');
        }

        DB::transaction(function () use ($produto) {
            Auditoria::registrar('produto_excluido', $produto, $this->instantaneo($produto));
            $produto->delete();
        });

        $this->fotos->apagar($produto->foto);
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function validar(array $dados, ?Produto $produto): array
    {
        $nome = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($dados['nome'] ?? ''))));
        $descricao = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($dados['descricao'] ?? '')))) ?: null;
        $centavos = Dinheiro::paraCentavos((string) ($dados['valor_real'] ?? ''));
        $controla = (bool) ($dados['controla_estoque'] ?? false);

        $validados = Validator::make([
            'nome' => $nome,
            'descricao' => $descricao,
            'fornecedor_id' => $dados['fornecedor_id'] ?? null,
            'valor_real' => $centavos,
            'valor_moedas' => $dados['valor_moedas'] ?? null,
            'estoque' => $controla ? ($dados['estoque'] ?? null) : 0,
        ], [
            'nome' => ['required', 'string', 'max:150'],
            'descricao' => ['nullable', 'string', 'max:300'],
            'fornecedor_id' => ['required', 'integer', 'exists:fornecedores,id'],
            'valor_real' => ['required', 'integer', 'min:1', 'max:'.self::MAX_CENTAVOS],
            'valor_moedas' => ['required', 'integer', 'min:1', 'max:'.self::MAX_MOEDAS],
            'estoque' => ['required', 'integer', 'min:0', 'max:100000'],
        ], [
            'valor_real.required' => 'Informe o valor real em R$ (ex.: 1.234,56).',
            'valor_real.integer' => 'Informe o valor real em R$ (ex.: 1.234,56).',
            'valor_real.min' => 'O valor real precisa ser maior que zero.',
            'valor_real.max' => 'O valor real é alto demais.',
            'valor_moedas.min' => 'O valor em moedas precisa ser maior que zero.',
            'fornecedor_id.required' => 'Escolha o fornecedor.',
        ], [
            'valor_moedas' => 'valor em moedas',
            'fornecedor_id' => 'fornecedor',
        ])->validate();

        // Fornecedor inativo não serve para produto novo nem para trocar de fornecedor.
        $fornecedor = Fornecedor::find($validados['fornecedor_id']);
        $trocouFornecedor = $produto === null || (int) $produto->fornecedor_id !== (int) $fornecedor->id;
        if ($trocouFornecedor && ! $fornecedor->ativo) {
            throw new RegraDeNegocio('Este fornecedor está inativo. Escolha um fornecedor ativo.');
        }

        return [
            'nome' => $validados['nome'],
            'descricao' => $validados['descricao'],
            'fornecedor_id' => (int) $validados['fornecedor_id'],
            'valor_real' => Dinheiro::paraDecimal($validados['valor_real']),
            'valor_moedas' => (int) $validados['valor_moedas'],
            'controla_estoque' => $controla,
            'estoque' => (int) $validados['estoque'],
        ];
    }

    /** @return array<string, mixed> */
    private function instantaneo(Produto $produto): array
    {
        return [
            'nome' => $produto->nome,
            'descricao' => $produto->descricao,
            'fornecedor_id' => (int) $produto->fornecedor_id,
            'valor_real' => (string) $produto->valor_real,
            'valor_moedas' => (int) $produto->valor_moedas,
            'controla_estoque' => (bool) $produto->controla_estoque,
            'estoque' => (int) $produto->estoque,
            'foto' => $produto->foto ? 'sim' : 'não',
        ];
    }
}
