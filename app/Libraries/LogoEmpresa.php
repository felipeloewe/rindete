<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Logo chico de la empresa. Sale en la cabecera del PDF de la rendición.
 */
class LogoEmpresa
{
    public function ruta(int $empresaId): ?string
    {
        if ($empresaId < 1) {
            return null;
        }
        $ruta = $this->archivo($empresaId);

        return is_file($ruta) ? $ruta : null;
    }

    public function bytes(int $empresaId): ?string
    {
        $ruta = $this->ruta($empresaId);
        if ($ruta === null) {
            return null;
        }
        $bytes = file_get_contents($ruta);

        return is_string($bytes) && str_starts_with($bytes, "\xFF\xD8") ? $bytes : null;
    }

    /**
     * @return array{ok: bool, errores: list<string>}
     */
    public function revisar(UploadedFile $archivo): array
    {
        $origen = $archivo->getTempName();
        $enPrueba = ENVIRONMENT === 'testing' && is_file($origen);
        if ($archivo->getError() !== UPLOAD_ERR_OK || (! is_uploaded_file($origen) && ! $enPrueba)) {
            return ['ok' => false, 'errores' => ['No se pudo leer el logo.']];
        }
        if ($archivo->getSize() > 800 * 1024) {
            return ['ok' => false, 'errores' => ['El logo no puede pasar de 800 KB.']];
        }
        if ($this->tipo($archivo) === null) {
            return ['ok' => false, 'errores' => ['El logo tiene que ser JPG, PNG o WEBP.']];
        }

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @return array{ok: bool, errores: list<string>}
     */
    public function guardar(int $empresaId, UploadedFile $archivo): array
    {
        $revision = $this->revisar($archivo);
        if (! $revision['ok'] || $empresaId < 1) {
            return $revision['ok'] ? ['ok' => false, 'errores' => ['No se pudo guardar el logo.']] : $revision;
        }
        $tipo = $this->tipo($archivo);
        $jpeg = $tipo === null ? null : $this->aJpeg($archivo->getTempName(), $tipo);
        if ($jpeg === null) {
            return ['ok' => false, 'errores' => ['No se pudo leer el logo.']];
        }
        $dir = dirname($this->archivo($empresaId));
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return ['ok' => false, 'errores' => ['No se pudo guardar el logo.']];
        }
        if (file_put_contents($this->archivo($empresaId), $jpeg) === false) {
            return ['ok' => false, 'errores' => ['No se pudo guardar el logo.']];
        }

        return ['ok' => true, 'errores' => []];
    }

    public function borrar(int $empresaId): void
    {
        $ruta = $this->ruta($empresaId);
        if ($ruta !== null) {
            unlink($ruta);
        }
    }

    private function archivo(int $empresaId): string
    {
        return WRITEPATH . 'uploads/logos/' . $empresaId . '.jpg';
    }

    private function tipo(UploadedFile $archivo): ?string
    {
        return [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ][(string) $archivo->getMimeType()] ?? null;
    }

    private function aJpeg(string $ruta, string $tipo): ?string
    {
        if (! function_exists('imagejpeg') || ! function_exists('imagecreatetruecolor')) {
            return null;
        }
        if ($tipo === 'jpg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($ruta);
            $giro = (int) (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1);
            if ($giro > 1 && function_exists('imagecreatefromjpeg')) {
                $girado = $this->girar($ruta, $giro);
                if ($girado !== null) {
                    return $girado;
                }
            }
        }
        $origen = match ($tipo) {
            'jpg'   => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($ruta) : false,
            'png'   => function_exists('imagecreatefrompng') ? @imagecreatefrompng($ruta) : false,
            'webp'  => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($ruta) : false,
            default => false,
        };
        if ($origen === false) {
            return null;
        }
        $ancho  = imagesx($origen);
        $alto   = imagesy($origen);
        $escala = min(1, 512 / max($ancho, $alto, 1));
        $nuevoW = max(1, (int) round($ancho * $escala));
        $nuevoH = max(1, (int) round($alto * $escala));
        $fondo  = imagecreatetruecolor($nuevoW, $nuevoH);
        if ($fondo === false) {
            imagedestroy($origen);

            return null;
        }
        $blanco = imagecolorallocate($fondo, 255, 255, 255);
        imagefilledrectangle($fondo, 0, 0, $nuevoW, $nuevoH, $blanco === false ? 0 : $blanco);
        imagecopyresampled($fondo, $origen, 0, 0, 0, 0, $nuevoW, $nuevoH, $ancho, $alto);
        ob_start();
        imagejpeg($fondo, null, 85);
        $jpeg = ob_get_clean();
        imagedestroy($origen);
        imagedestroy($fondo);

        return is_string($jpeg) && str_starts_with($jpeg, "\xFF\xD8") ? $jpeg : null;
    }

    private function girar(string $ruta, int $giro): ?string
    {
        $origen = @imagecreatefromjpeg($ruta);
        if ($origen === false) {
            return null;
        }
        $angulo = match ($giro) {
            3       => 180,
            6       => -90,
            8       => 90,
            default => 0,
        };
        $girada = $angulo === 0 ? $origen : imagerotate($origen, $angulo, 0);
        if ($girada === false) {
            imagedestroy($origen);

            return null;
        }
        ob_start();
        imagejpeg($girada, null, 85);
        $jpeg = ob_get_clean();
        imagedestroy($origen);
        if ($girada !== $origen) {
            imagedestroy($girada);
        }

        return is_string($jpeg) ? $jpeg : null;
    }
}
