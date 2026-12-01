<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Fotos dos produtos (S-49, S-50; ESCOPO seção 8).
 *
 * - Só JPEG, PNG ou WebP, até 5 MB, conferidos pelo CONTEÚDO (tipo real do
 *   arquivo), nunca pela extensão.
 * - Gira conforme a orientação do celular (EXIF) e reprocessa para JPEG de até
 *   1200 px e 500 KB. A recodificação descarta metadados e qualquer conteúdo
 *   embutido.
 * - Nome aleatório, em storage/app/private/produtos, servida só pela rota
 *   autenticada fotos.produto.
 */
class Fotos
{
    public const PASTA = 'produtos';

    public const TAMANHO_MAXIMO_KB = 5120;

    public const LADO_MAXIMO = 1200;

    public const BYTES_MAXIMOS_SAIDA = 500 * 1024;

    private const TIPOS_ACEITOS = ['image/jpeg', 'image/png', 'image/webp'];

    /** Formato do nome gerado (usado também na rota). */
    public const PADRAO_NOME = '[a-f0-9]{40}\.jpg';

    /** Processa o envio e devolve o nome do arquivo gravado. */
    public function salvar(UploadedFile $arquivo): string
    {
        $caminho = $arquivo->getRealPath();

        if ($caminho === false || ! is_file($caminho)) {
            throw new RegraDeNegocio('Não foi possível ler a foto. Tente enviar de novo.');
        }
        if (filesize($caminho) > self::TAMANHO_MAXIMO_KB * 1024) {
            throw new RegraDeNegocio('A foto pode ter no máximo 5 MB.');
        }

        // Tipo real pelo conteúdo do arquivo (não confia na extensão nem no navegador).
        $tipo = (new \finfo(FILEINFO_MIME_TYPE))->file($caminho);
        if (! in_array($tipo, self::TIPOS_ACEITOS, true) || @getimagesize($caminho) === false) {
            throw new RegraDeNegocio('A foto precisa ser uma imagem JPEG, PNG ou WebP.');
        }

        try {
            $imagem = (new ImageManager(new Driver, autoOrientation: true, strip: true))->read($caminho);
            $imagem->scaleDown(width: self::LADO_MAXIMO, height: self::LADO_MAXIMO);

            $qualidade = 85;
            $jpeg = (string) $imagem->toJpeg(quality: $qualidade);

            // Reduz a qualidade (e, se preciso, o tamanho) até caber em 500 KB.
            while (strlen($jpeg) > self::BYTES_MAXIMOS_SAIDA) {
                if ($qualidade > 50) {
                    $qualidade -= 10;
                } else {
                    $imagem->scaleDown(width: (int) ($imagem->width() * 0.8), height: (int) ($imagem->height() * 0.8));
                }
                $jpeg = (string) $imagem->toJpeg(quality: $qualidade);
            }
        } catch (Throwable) {
            throw new RegraDeNegocio('Não foi possível processar a foto. Envie outra imagem.');
        }

        $nome = bin2hex(random_bytes(20)).'.jpg';
        Storage::disk('local')->put(self::PASTA.'/'.$nome, $jpeg);

        return $nome;
    }

    public function apagar(?string $nome): void
    {
        if ($nome && preg_match('/^'.self::PADRAO_NOME.'$/', $nome)) {
            Storage::disk('local')->delete(self::PASTA.'/'.$nome);
        }
    }

    public function caminho(string $nome): ?string
    {
        if (! preg_match('/^'.self::PADRAO_NOME.'$/', $nome) || ! Storage::disk('local')->exists(self::PASTA.'/'.$nome)) {
            return null;
        }

        return Storage::disk('local')->path(self::PASTA.'/'.$nome);
    }
}
