<?php

namespace App\Livewire\Gestor\Fornecedores;

use App\Exceptions\RegraDeNegocio;
use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Fornecedor;
use App\Services\Fornecedores;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Cadastro e edição de fornecedor, com o modelo de fluxo de entrega.
 * "Entregue ao colaborador" é obrigatória (sem renomear nem remover), mas
 * pode ficar em qualquer posição.
 */
class Formulario extends Component
{
    use ExigeAdmin;

    #[Locked]
    public ?int $fornecedorId = null;

    public string $nome = '';

    public string $contato_nome = '';

    public string $telefone = '';

    public string $email = '';

    /** @var array<int, string> todas as etapas, na ordem, incluindo "Entregue ao colaborador" */
    public array $etapas = [Fornecedor::ETAPA_ENTREGA];

    public string $novaEtapa = '';

    public function mount(?Fornecedor $fornecedor = null): void
    {
        if ($fornecedor?->exists) {
            $this->fornecedorId = $fornecedor->id;
            $this->nome = $fornecedor->nome;
            $this->contato_nome = (string) $fornecedor->contato_nome;
            $this->telefone = (string) $fornecedor->telefone;
            $this->email = (string) $fornecedor->email;
            $this->etapas = $fornecedor->fluxoCompleto();
        }
    }

    /** A nova etapa entra logo antes de "Entregue ao colaborador" (dá para mover depois). */
    public function adicionarEtapa(Fornecedores $servico): void
    {
        $this->erro = null;

        if (mb_strtolower(trim($this->novaEtapa)) === mb_strtolower(Fornecedor::ETAPA_ENTREGA)) {
            $this->erro = '"'.Fornecedor::ETAPA_ENTREGA.'" já faz parte do fluxo. Use as setas para mudar a posição.';

            return;
        }

        $posicao = array_search(Fornecedor::ETAPA_ENTREGA, $this->etapas, true);
        $nova = $this->etapas;
        array_splice($nova, $posicao === false ? count($nova) : $posicao, 0, [$this->novaEtapa]);

        try {
            $this->etapas = $servico->validarEtapas($nova);
            $this->novaEtapa = '';
        } catch (RegraDeNegocio $e) {
            $this->erro = $e->getMessage();
        }
    }

    public function removerEtapa(int $indice): void
    {
        if (($this->etapas[$indice] ?? null) === Fornecedor::ETAPA_ENTREGA) {
            $this->erro = 'A etapa "'.Fornecedor::ETAPA_ENTREGA.'" é obrigatória e não pode ser removida.';

            return;
        }

        unset($this->etapas[$indice]);
        $this->etapas = array_values($this->etapas);
    }

    public function subir(int $indice): void
    {
        if ($indice > 0 && isset($this->etapas[$indice])) {
            [$this->etapas[$indice - 1], $this->etapas[$indice]] = [$this->etapas[$indice], $this->etapas[$indice - 1]];
        }
    }

    public function descer(int $indice): void
    {
        if (isset($this->etapas[$indice], $this->etapas[$indice + 1])) {
            [$this->etapas[$indice + 1], $this->etapas[$indice]] = [$this->etapas[$indice], $this->etapas[$indice + 1]];
        }
    }

    public function salvar(Fornecedores $servico)
    {
        $fornecedor = $this->fornecedorId ? Fornecedor::findOrFail($this->fornecedorId) : null;
        $salvo = null;

        $ok = $this->executar(function () use ($servico, $fornecedor, &$salvo) {
            $salvo = $servico->salvar($fornecedor, [
                'nome' => $this->nome,
                'contato_nome' => $this->contato_nome,
                'telefone' => $this->telefone,
                'email' => $this->email,
            ], $this->etapas);
        }, 'Fornecedor salvo.');

        if ($ok) {
            session()->flash('aviso', $fornecedor ? 'Fornecedor atualizado. Resgates já aprovados mantêm as etapas que tinham.' : 'Fornecedor cadastrado.');

            return $this->redirectRoute('gestor.fornecedores.index');
        }
    }

    public function render(): View
    {
        return view('livewire.gestor.fornecedores.formulario', [
            'etapaEntrega' => Fornecedor::ETAPA_ENTREGA,
            'editando' => $this->fornecedorId !== null,
        ]);
    }
}
