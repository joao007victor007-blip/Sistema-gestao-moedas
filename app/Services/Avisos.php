<?php

namespace App\Services;

use App\Models\Aviso;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Avisos do painel do colaborador (ESCOPO seção 5). Linguagem simples:
 * "Você ganhou 20 moedas: Aniversário" / "Foram descontadas 15 moedas: Advertência verbal".
 */
class Avisos
{
    public function criar(User|int $user, string $texto, string $tipo = Aviso::MOEDAS, ?string $link = null): Aviso
    {
        return Aviso::create([
            'user_id' => $user instanceof User ? $user->getKey() : $user,
            'tipo' => $tipo,
            'texto' => mb_substr($texto, 0, 255),
            'link' => $link,
        ]);
    }

    /** Aviso de moedas recebidas ou descontadas. */
    public function deMovimentacao(int $userId, int $valor, string $descricao): Aviso
    {
        // Leva ao Início (onde está o extrato). Link relativo: vale em qualquer endereço.
        return $this->criar($userId, self::textoMovimentacao($valor, $descricao), Aviso::MOEDAS, route('inicio', absolute: false));
    }

    public static function textoMovimentacao(int $valor, string $descricao): string
    {
        $quantidade = abs($valor);
        $moedas = $quantidade === 1 ? 'moeda' : 'moedas';

        return $valor >= 0
            ? "Você ganhou {$quantidade} {$moedas}: {$descricao}"
            : ($quantidade === 1 ? "Foi descontada 1 moeda: {$descricao}" : "Foram descontadas {$quantidade} moedas: {$descricao}");
    }

    public function naoLidos(User $user): int
    {
        return Aviso::where('user_id', $user->getKey())->naoLidos()->count();
    }

    /** @return Collection<int, Aviso> */
    public function listar(User $user, int $limite = 30): Collection
    {
        return Aviso::where('user_id', $user->getKey())->latest('id')->limit($limite)->get();
    }

    /** Abrir a lista marca tudo como lido (ESCOPO seção 5). */
    public function marcarTodosComoLidos(User $user): int
    {
        return Aviso::where('user_id', $user->getKey())->naoLidos()->update(['lido_em' => now()]);
    }
}
