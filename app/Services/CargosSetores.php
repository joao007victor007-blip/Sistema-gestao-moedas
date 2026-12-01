<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocio;
use App\Models\Cargo;
use App\Models\Setor;
use Illuminate\Support\Facades\DB;

/**
 * Listas de cargos e setores (ESCOPO seção 4). Item em uso não pode ser excluído.
 */
class CargosSetores
{
    public function criar(string $tipo, string $nome): Cargo|Setor
    {
        $classe = $this->classe($tipo);
        $nome = $this->limparNome($nome);

        if ($classe::where('nome', $nome)->exists()) {
            throw new RegraDeNegocio("Já existe um {$this->rotulo($tipo)} com esse nome.");
        }

        $item = $classe::create(['nome' => $nome]);
        Auditoria::registrar("{$tipo}_criado", $item, depois: ['nome' => $nome]);

        return $item;
    }

    public function renomear(Cargo|Setor $item, string $nome): void
    {
        $nome = $this->limparNome($nome);
        $tipo = $item instanceof Cargo ? 'cargo' : 'setor';

        if ($item::where('nome', $nome)->whereKeyNot($item->getKey())->exists()) {
            throw new RegraDeNegocio("Já existe um {$this->rotulo($tipo)} com esse nome.");
        }

        $antes = $item->nome;
        $item->update(['nome' => $nome]);
        Auditoria::registrar("{$tipo}_renomeado", $item, ['nome' => $antes], ['nome' => $nome]);
    }

    public function excluir(Cargo|Setor $item): void
    {
        $tipo = $item instanceof Cargo ? 'cargo' : 'setor';

        DB::transaction(function () use ($item, $tipo) {
            if ($item->users()->exists()) {
                throw new RegraDeNegocio("Este {$this->rotulo($tipo)} está em uso por colaboradores e não pode ser excluído.");
            }

            Auditoria::registrar("{$tipo}_excluido", $item, ['nome' => $item->nome]);
            $item->delete();
        });
    }

    /** @return class-string<Cargo|Setor> */
    private function classe(string $tipo): string
    {
        return match ($tipo) {
            'cargo' => Cargo::class,
            'setor' => Setor::class,
        };
    }

    private function rotulo(string $tipo): string
    {
        return $tipo === 'cargo' ? 'cargo' : 'setor';
    }

    private function limparNome(string $nome): string
    {
        $nome = trim(preg_replace('/\s+/u', ' ', $nome));

        if ($nome === '' || mb_strlen($nome) > 100) {
            throw new RegraDeNegocio('Informe um nome com até 100 caracteres.');
        }

        return $nome;
    }
}
