<?php

namespace App\Livewire\Gestor\Colaboradores;

use App\Livewire\Concerns\ExigeAdmin;
use App\Models\Cargo;
use App\Models\Setor;
use App\Models\User;
use App\Services\Colaboradores;
use App\Support\Cpf;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Cadastro e edição de colaborador. As regras ficam no serviço Colaboradores.
 */
class Formulario extends Component
{
    use ExigeAdmin;

    #[Locked]
    public ?int $userId = null;

    public string $nome = '';

    public string $cpf = '';

    public string $data_nascimento = '';

    public string $data_admissao = '';

    public string $cargo_id = '';

    public string $setor_id = '';

    public string $celular = '';

    public string $email = '';

    public function mount(?User $user = null): void
    {
        if ($user?->exists) {
            $this->userId = $user->id;
            $this->nome = $user->nome;
            $this->cpf = Cpf::formatar($user->cpf);
            $this->data_nascimento = $user->data_nascimento->toDateString();
            $this->data_admissao = $user->data_admissao->toDateString();
            $this->cargo_id = (string) ($user->cargo_id ?? '');
            $this->setor_id = (string) ($user->setor_id ?? '');
            $this->celular = (string) ($user->celular ?? '');
            $this->email = (string) ($user->email ?? '');
        }
    }

    public function salvar(Colaboradores $servico)
    {
        $dados = [
            'nome' => $this->nome,
            'cpf' => $this->cpf,
            'data_nascimento' => $this->data_nascimento,
            'data_admissao' => $this->data_admissao,
            'cargo_id' => $this->cargo_id === '' ? null : (int) $this->cargo_id,
            'setor_id' => $this->setor_id === '' ? null : (int) $this->setor_id,
            'celular' => $this->celular,
            'email' => $this->email,
        ];

        if ($this->userId === null) {
            $user = $servico->cadastrar($dados);
            session()->flash('aviso', 'Colaborador cadastrado. A senha de acesso é @ seguido dos números do CPF.');
        } else {
            $user = User::findOrFail($this->userId);
            $servico->editar($user, $dados);
            session()->flash('aviso', 'Cadastro atualizado.');
        }

        return $this->redirectRoute('gestor.colaboradores.ficha', ['user' => $user->id]);
    }

    public function render(): View
    {
        return view('livewire.gestor.colaboradores.formulario', [
            'cargos' => Cargo::orderBy('nome')->get(),
            'setores' => Setor::orderBy('nome')->get(),
            'editando' => $this->userId !== null,
            'exigeEmail' => $this->userId !== null && User::whereKey($this->userId)->value('is_admin'),
        ]);
    }
}
