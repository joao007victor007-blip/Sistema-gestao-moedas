<?php

namespace App\Http\Controllers;

use App\Services\Fotos;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * S-50: fotos dos produtos servidas só para quem está logado e ativo, a partir
 * de storage/app/private (nunca de uma pasta pública com listagem).
 */
class FotoProdutoController extends Controller
{
    public function __invoke(string $arquivo, Fotos $fotos): BinaryFileResponse
    {
        $caminho = $fotos->caminho($arquivo);
        abort_if($caminho === null, 404);

        return response()->file($caminho, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'Content-Disposition' => 'inline',
        ]);
    }
}
