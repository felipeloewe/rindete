<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * PDF de una rendición de reembolso, con la cabecera crema y la marquita del frente.
 */
class PdfRendicion
{
    /** @var ?array{w: int, h: int, space: string, bytes: string} */
    private ?array $logo = null;

    private string $empresaNombre = '';

    /**
     * @param array<string, mixed>       $reembolso
     * @param array<string, mixed>       $institucion
     * @param list<array<string, mixed>> $gastos
     */
    public function armar(
        array $reembolso,
        array $institucion,
        string $persona,
        array $gastos,
        string $moneda,
        string $empresa = '',
        ?string $logoJpeg = null,
    ): string {
        $this->empresaNombre = trim($empresa);
        $listo               = is_string($logoJpeg) && $logoJpeg !== '' ? $this->jpegListo($logoJpeg, null) : null;
        $this->logo          = $listo !== null && ! str_contains($listo['bytes'], 'endstream') ? $listo : null;
        $paginas = $this->caratula($reembolso, $institucion, $persona, $gastos, $moneda);
        $total   = count($gastos);
        foreach ($gastos as $i => $gasto) {
            foreach ($this->paginasGasto($gasto, $i + 1, $total, $moneda) as $pagina) {
                $paginas[] = $pagina;
            }
        }
        if ($paginas === []) {
            $paginas[] = ['stream' => $this->fondo() . $this->cabecera(), 'imagenes' => $this->imagenes(null)];
        }
        $cuantas = count($paginas);
        foreach ($paginas as $i => $pagina) {
            $paginas[$i]['stream'] .= $this->texto(520, 26, ($i + 1) . ' / ' . $cuantas, 'F1', 8, '3d5c60');
        }

        return $this->compilar($paginas);
    }

    /**
     * @param array<string, mixed>       $reembolso
     * @param array<string, mixed>       $institucion
     * @param list<array<string, mixed>> $gastos
     *
     * @return list<array{stream: string, imagenes: list<array{nombre: string, w: int, h: int, space: string, bytes: string}>}>
     */
    private function caratula(array $reembolso, array $institucion, string $persona, array $gastos, string $moneda): array
    {
        $filas = [];
        $suma  = 0.0;
        foreach ($gastos as $i => $gasto) {
            $suma += (float) $gasto['monto'];
            $fecha = strtotime((string) ($gasto['fecha'] ?? ''));
            $filas[] = [
                (string) ($i + 1),
                $fecha === false ? (string) ($gasto['fecha'] ?? '') : date('d/m/Y', $fecha),
                $this->corto((string) ($gasto['concepto'] ?? ''), 34),
                $this->corto((string) ($gasto['proveedor'] ?? ''), 18),
                Montos::formato((float) ($gasto['monto'] ?? 0), (string) ($gasto['moneda'] ?? $moneda)),
            ];
        }
        $cuando  = (string) ($reembolso['lista_en'] ?? $reembolso['creada'] ?? '');
        $momento = $cuando === '' ? false : strtotime($cuando);
        $bloques = array_chunk($filas, 16);
        if ($bloques === []) {
            $bloques = [[]];
        }
        $paginas = [];
        $ultimo  = count($bloques) - 1;
        foreach ($bloques as $indice => $bloque) {
            $stream = $this->fondo() . $this->cabecera();
            if ($indice === 0) {
                $stream .= $this->texto(40, 724, 'Rendición', 'F2', 22, '014149');
                $stream .= $this->pastilla(470, 724, Estados::reembolso((string) ($reembolso['estado'] ?? '')));
                $stream .= $this->texto(40, 704, $this->corto((string) ($institucion['nombre'] ?? '') . ' · ' . (string) ($reembolso['titulo'] ?? ''), 70), 'F1', 11, '3d5c60');
                $nota = trim((string) ($reembolso['nota'] ?? ''));
                $stream .= $this->ficha(
                    (string) ($institucion['nombre'] ?? ''),
                    (string) ($reembolso['titulo'] ?? ''),
                    $persona,
                    $momento === false ? '' : date('d/m/Y', $momento),
                    $nota,
                );
                $tope = $nota === '' ? 576 : 548;
            } else {
                $stream .= $this->texto(40, 724, 'Rendición · ' . $this->corto((string) ($reembolso['titulo'] ?? ''), 48), 'F2', 14, '014149');
                $tope = 690;
            }
            $stream .= $this->tabla($bloque, $tope, $indice === $ultimo ? Montos::formato($suma, $moneda) : null);
            if ($indice === $ultimo) {
                $stream .= $this->texto(40, 42, 'Cada respaldo va en el cuadro de la página siguiente.', 'F1', 9, '3d5c60');
            }
            $paginas[] = ['stream' => $stream, 'imagenes' => $this->imagenes(null)];
        }

        return $paginas;
    }

    private function ficha(string $institucion, string $proyecto, string $persona, string $fecha, string $nota): string
    {
        $alto = $nota === '' ? 92.0 : 116.0;
        $y    = $nota === '' ? 596.0 : 568.0;
        $stream = "1 1 1 rg\n" . $this->redondo(36, $y, 523, $alto, 10) . " f\n"
            . "0.894 0.933 0.925 RG\n0.8 w\n" . $this->redondo(36, $y, 523, $alto, 10) . " S\n";
        $base = $y + $alto - 22;
        $stream .= $this->texto(52, $base, 'Institución', 'F1', 8, '3d5c60');
        $stream .= $this->texto(300, $base, 'Proyecto', 'F1', 8, '3d5c60');
        $stream .= $this->texto(52, $base - 16, $this->corto($institucion, 32), 'F2', 11, '014149');
        $stream .= $this->texto(300, $base - 16, $this->corto($proyecto, 24), 'F2', 11, '014149');
        $stream .= $this->texto(52, $base - 40, 'Persona', 'F1', 8, '3d5c60');
        $stream .= $this->texto(300, $base - 40, 'Fecha', 'F1', 8, '3d5c60');
        $stream .= $this->texto(52, $base - 56, $this->corto($persona, 32), 'F2', 11, '014149');
        $stream .= $this->texto(300, $base - 56, $fecha, 'F2', 11, '014149');
        if ($nota !== '') {
            $stream .= $this->texto(52, $y + 14, 'Nota  ' . $this->corto($nota, 78), 'F1', 9, '3d5c60');
        }

        return $stream;
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: string, 4: string}> $filas
     */
    private function tabla(array $filas, float $tope, ?string $total): string
    {
        $x = 36.0;
        $w = 523.0;
        $altoFila = 20.0;
        $alto = 28 + count($filas) * $altoFila + ($total === null ? 0 : 26);
        $y = $tope - $alto;
        $stream = "q\n" . $this->redondo($x, $y, $w, $alto, 10) . " W n\n1 1 1 rg\n" . $x . ' ' . $y . ' ' . $w . ' ' . $alto . " re f\n";
        $cabeza = $y + $alto - 28;
        $stream .= "0.906 0.965 0.953 rg\n" . $x . ' ' . $cabeza . ' ' . $w . " 28 re f\n";
        $stream .= $this->texto(48, $cabeza + 9, '#', 'F2', 8, '014149');
        $stream .= $this->texto(72, $cabeza + 9, 'Fecha', 'F2', 8, '014149');
        $stream .= $this->texto(150, $cabeza + 9, 'Concepto', 'F2', 8, '014149');
        $stream .= $this->texto(340, $cabeza + 9, 'Proveedor', 'F2', 8, '014149');
        $stream .= $this->texto(470, $cabeza + 9, 'Monto', 'F2', 8, '014149');
        $cursor = $cabeza - $altoFila;
        foreach ($filas as $fila) {
            $stream .= "0.894 0.933 0.925 rg\n" . ($x + 12) . ' ' . ($cursor + $altoFila - 1) . ' ' . ($w - 24) . " 0.6 re f\n";
            $stream .= $this->texto(48, $cursor + 6, $fila[0], 'F1', 9, '014149');
            $stream .= $this->texto(72, $cursor + 6, $fila[1], 'F1', 9, '014149');
            $stream .= $this->texto(150, $cursor + 6, $fila[2], 'F1', 9, '014149');
            $stream .= $this->texto(340, $cursor + 6, $fila[3], 'F1', 9, '3d5c60');
            $stream .= $this->texto(548 - $this->ancho($fila[4], 9), $cursor + 6, $fila[4], 'F2', 9, '014149');
            $cursor -= $altoFila;
        }
        if ($total !== null) {
            $stream .= "0.847 0.953 0.933 rg\n" . $x . ' ' . $y . ' ' . $w . " 26 re f\n";
            $stream .= $this->texto(48, $y + 8, 'Total a reembolsar', 'F2', 10, '014149');
            $stream .= $this->texto(548 - $this->ancho($total, 11), $y + 8, $total, 'F2', 11, '014149');
        }
        $stream .= "Q\n0.894 0.933 0.925 RG\n0.8 w\n" . $this->redondo($x, $y, $w, $alto, 10) . " S\n";

        return $stream;
    }

    /**
     * @param array<string, mixed> $gasto
     *
     * @return list<array{stream: string, imagen: ?array{w: int, h: int, space: string, bytes: string}}>
     */
    private function paginasGasto(array $gasto, int $numero, int $total, string $moneda): array
    {
        $fecha   = strtotime((string) ($gasto['fecha'] ?? ''));
        $caption = 'Gasto ' . $numero . ' de ' . $total . ' · '
            . ($fecha === false ? (string) ($gasto['fecha'] ?? '') : date('d/m/Y', $fecha))
            . ' · ' . (string) ($gasto['concepto'] ?? '')
            . ' · ' . (string) ($gasto['proveedor'] ?? '')
            . ' · ' . Montos::formato((float) ($gasto['monto'] ?? 0), (string) ($gasto['moneda'] ?? $moneda));
        $ruta    = (new Comprobante())->ruta((string) ($gasto['comprobante'] ?? ''));
        if ($ruta === null) {
            return [$this->cuadro($caption, null, ['Este gasto no tiene respaldo.'])];
        }
        $ext = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        if ($ext === 'pdf') {
            return $this->paginasDelPdf($caption, (string) file_get_contents($ruta));
        }
        $imagen = $this->imagenDeArchivo($ruta);
        if ($imagen === null) {
            return [$this->cuadro($caption, null, ['No se pudo copiar este respaldo dentro del cuadro.'])];
        }

        return [$this->cuadro($caption, $imagen, [])];
    }

    /**
     * @param ?array{w: int, h: int, space: string, bytes: string} $imagen
     *
     * @return list<array{nombre: string, w: int, h: int, space: string, bytes: string}>
     */
    private function imagenes(?array $imagen): array
    {
        $lista = [];
        if ($this->logo !== null) {
            $lista[] = ['nombre' => 'ImL'] + $this->logo;
        }
        if ($imagen !== null) {
            $lista[] = ['nombre' => 'Im1'] + $imagen;
        }

        return $lista;
    }

    /**
     * @return list<array{stream: string, imagen: ?array{w: int, h: int, space: string, bytes: string}}>
     */
    private function paginasDelPdf(string $caption, string $bytes): array
    {
        $flujos  = $this->flujos($bytes);
        $paginas = [];
        foreach (array_slice($flujos['imagenes'], 0, 4) as $jpeg) {
            $imagen = $this->jpegListo($jpeg, null);
            if ($imagen !== null && ! str_contains($imagen['bytes'], 'endstream')) {
                $paginas[] = $this->cuadro($caption, $imagen, []);
            }
        }
        if ($paginas !== []) {
            return $paginas;
        }
        $lineas = [];
        foreach ($flujos['textos'] as $plano) {
            foreach ($this->lineasDe($plano) as $linea) {
                $linea = trim((string) preg_replace('/\s+/', ' ', $linea));
                if ($linea !== '') {
                    $lineas[] = $linea;
                }
            }
        }
        $lineas = array_slice($lineas, 0, 34);
        if ($lineas === []) {
            $lineas = ['No se pudo copiar este respaldo PDF dentro del cuadro.'];
        }

        return [$this->cuadro($caption, null, $lineas)];
    }

    /**
     * @param ?array{w: int, h: int, space: string, bytes: string} $imagen
     * @param list<string>                                         $lineas
     *
     * @return array{stream: string, imagenes: list<array{nombre: string, w: int, h: int, space: string, bytes: string}>}
     */
    private function cuadro(string $caption, ?array $imagen, array $lineas): array
    {
        $boxX = 36.0;
        $boxY = 48.0;
        $boxW = 523.0;
        $boxH = 650.0;
        $stream = $this->fondo() . $this->cabecera();
        $stream .= $this->texto(40, 728, $this->corto($caption, 90), 'F2', 11, '014149');
        $stream .= "q\n" . $this->redondo($boxX, $boxY, $boxW, $boxH, 12) . " W n\n"
            . "1 1 1 rg\n" . $boxX . ' ' . $boxY . ' ' . $boxW . ' ' . $boxH . " re f\n"
            . "0.024 0.875 0.780 rg\n" . $boxX . ' ' . ($boxY + $boxH - 6) . ' ' . $boxW . " 6 re f\nQ\n"
            . "0.894 0.933 0.925 RG\n0.8 w\n" . $this->redondo($boxX, $boxY, $boxW, $boxH, 12) . " S\n";
        if ($imagen !== null && $imagen['w'] > 0 && $imagen['h'] > 0) {
            $stream .= $this->colocar($imagen, $boxX + 16, $boxY + 16, $boxW - 32, $boxH - 36, 'Im1');
        }
        $y = $boxY + $boxH - 36;
        foreach ($lineas as $linea) {
            if ($y < $boxY + 24) {
                break;
            }
            $stream .= $this->texto(56, $y, $this->corto($linea, 88), 'F1', 10, '014149');
            $y -= 16;
        }

        return ['stream' => $stream, 'imagenes' => $this->imagenes($imagen)];
    }

    private function fondo(): string
    {
        return "0.965 0.961 0.945 rg\n0 0 595 842 re f\n"
            . "0.953 0.949 0.918 rg\n0 828 595 14 re f\n";
    }

    private function cabecera(): string
    {
        $stream = "1 1 1 rg\n0 762 595 66 re f\n"
            . "0.894 0.933 0.925 rg\n0 762 595 1 re f\n"
            . $this->marca(40, 778, 26)
            . $this->texto(74, 786, 'Rindete', 'F2', 16, '014149')
            . "0.024 0.875 0.780 rg\n74 778 64 3 re f\n";
        if ($this->logo !== null) {
            $stream .= $this->colocar($this->logo, 524, 774, 32, 32, 'ImL');
        } elseif ($this->empresaNombre !== '') {
            $nombre = $this->corto($this->empresaNombre, 24);
            $stream .= $this->texto(555 - $this->ancho($nombre, 9), 788, $nombre, 'F1', 9, '3d5c60');
        }

        return $stream;
    }

    private function marca(float $x, float $y, float $tam): string
    {
        $u = $tam / 32;

        return "0.561 0.839 0.812 rg\n" . $this->redondo($x + 3 * $u, $y + 6 * $u, 16 * $u, 18 * $u, 4 * $u) . " f\n"
            . "0.055 0.361 0.384 rg\n" . $this->redondo($x + 13 * $u, $y + 10 * $u, 16 * $u, 18 * $u, 4 * $u) . " f\n";
    }

    /**
     * @param array{w: int, h: int, space: string, bytes: string} $imagen
     */
    private function colocar(array $imagen, float $boxX, float $boxY, float $boxW, float $boxH, string $nombre): string
    {
        $escala = min($boxW / $imagen['w'], $boxH / $imagen['h']);
        $dw     = $imagen['w'] * $escala;
        $dh     = $imagen['h'] * $escala;
        $x      = $boxX + ($boxW - $dw) / 2;
        $y      = $boxY + ($boxH - $dh) / 2;

        return 'q ' . $this->num($dw) . ' 0 0 ' . $this->num($dh) . ' ' . $this->num($x) . ' ' . $this->num($y) . ' cm /' . $nombre . " Do Q\n";
    }

    private function pastilla(float $x, float $y, string $texto): string
    {
        $ancho = $this->ancho($texto, 8) + 16;

        return "0.906 0.965 0.953 rg\n" . $this->redondo($x, $y, $ancho, 16, 8) . " f\n"
            . $this->texto($x + 8, $y + 4, $texto, 'F2', 8, '014149');
    }

    private function redondo(float $x, float $y, float $w, float $h, float $r): string
    {
        $r = min($r, $w / 2, $h / 2);
        $k = 0.5522847498 * $r;
        $x2 = $x + $w;
        $y2 = $y + $h;
        $n = fn (float $v): string => $this->num($v);

        return $n($x + $r) . ' ' . $n($y) . ' m ' . $n($x2 - $r) . ' ' . $n($y) . ' l '
            . $n($x2 - $r + $k) . ' ' . $n($y) . ' ' . $n($x2) . ' ' . $n($y + $r - $k) . ' ' . $n($x2) . ' ' . $n($y + $r) . ' c '
            . $n($x2) . ' ' . $n($y2 - $r) . ' l '
            . $n($x2) . ' ' . $n($y2 - $r + $k) . ' ' . $n($x2 - $r + $k) . ' ' . $n($y2) . ' ' . $n($x2 - $r) . ' ' . $n($y2) . ' c '
            . $n($x + $r) . ' ' . $n($y2) . ' l '
            . $n($x + $r - $k) . ' ' . $n($y2) . ' ' . $n($x) . ' ' . $n($y2 - $r + $k) . ' ' . $n($x) . ' ' . $n($y2 - $r) . ' c '
            . $n($x) . ' ' . $n($y + $r) . ' l '
            . $n($x) . ' ' . $n($y + $r - $k) . ' ' . $n($x + $r - $k) . ' ' . $n($y) . ' ' . $n($x + $r) . ' ' . $n($y) . ' c h';
    }

    private function texto(float $x, float $y, string $texto, string $fuente, float $tam, string $hex): string
    {
        return $this->rgb($hex) . " rg\nBT\n/" . $fuente . ' ' . $this->num($tam) . " Tf\n1 0 0 1 "
            . $this->num($x) . ' ' . $this->num($y) . ' Tm (' . $this->win($texto) . ") Tj\nET\n";
    }

    private function rgb(string $hex): string
    {
        return sprintf(
            '%.3f %.3f %.3f',
            hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255,
            hexdec(substr($hex, 4, 2)) / 255,
        );
    }

    private function ancho(string $texto, float $tam): float
    {
        $plano = iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto);

        return strlen($plano === false ? $texto : $plano) * $tam * 0.5;
    }

    private function corto(string $texto, int $maximo): string
    {
        $texto = trim(str_replace(["\r", "\n"], ' ', $texto));
        if (mb_strlen($texto) <= $maximo) {
            return $texto;
        }

        return mb_substr($texto, 0, $maximo - 1) . '…';
    }

    /**
     * @return ?array{w: int, h: int, space: string, bytes: string}
     */
    private function imagenDeArchivo(string $ruta): ?array
    {
        $ext = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg'], true)) {
            $bytes = file_get_contents($ruta);

            return is_string($bytes) ? $this->jpegListo($bytes, $ruta) : null;
        }
        if (in_array($ext, ['png', 'webp'], true)) {
            return $this->desdeGd($ruta, $ext);
        }

        return null;
    }

    /**
     * @return ?array{w: int, h: int, space: string, bytes: string}
     */
    private function jpegListo(string $bytes, ?string $ruta): ?array
    {
        if ($ruta !== null && function_exists('imagecreatefromjpeg') && function_exists('exif_read_data')) {
            $exif = @exif_read_data($ruta);
            $giro = (int) (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1);
            if ($giro > 1) {
                $girado = $this->girarJpeg($ruta, $giro);
                if ($girado !== null) {
                    $bytes = $girado;
                }
            }
        }
        $medidas = $this->medidasJpeg($bytes);
        if ($medidas === null || str_contains($bytes, 'endstream')) {
            return null;
        }

        return $medidas + ['bytes' => $bytes];
    }

    /**
     * @return ?array{w: int, h: int, space: string, bytes: string}
     */
    private function desdeGd(string $ruta, string $ext): ?array
    {
        if (! function_exists('imagejpeg') || ! function_exists('imagecreatetruecolor')) {
            return null;
        }
        $origen = match ($ext) {
            'png'  => function_exists('imagecreatefrompng') ? @imagecreatefrompng($ruta) : false,
            'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($ruta) : false,
            default => false,
        };
        if ($origen === false) {
            return null;
        }
        $ancho = imagesx($origen);
        $alto  = imagesy($origen);
        $fondo = imagecreatetruecolor($ancho, $alto);
        if ($fondo === false) {
            imagedestroy($origen);

            return null;
        }
        $blanco = imagecolorallocate($fondo, 255, 255, 255);
        imagefilledrectangle($fondo, 0, 0, $ancho, $alto, $blanco === false ? 0 : $blanco);
        imagecopy($fondo, $origen, 0, 0, 0, 0, $ancho, $alto);
        ob_start();
        imagejpeg($fondo, null, 85);
        $jpeg = ob_get_clean();
        imagedestroy($origen);
        imagedestroy($fondo);
        if (! is_string($jpeg)) {
            return null;
        }

        return $this->jpegListo($jpeg, null);
    }

    private function girarJpeg(string $ruta, int $giro): ?string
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

    /**
     * @return ?array{w: int, h: int, space: string}
     */
    private function medidasJpeg(string $bytes): ?array
    {
        if (strlen($bytes) < 4 || ! str_starts_with($bytes, "\xFF\xD8")) {
            return null;
        }
        $offset = 2;
        $largo  = strlen($bytes);
        while ($offset + 3 < $largo) {
            if ($bytes[$offset] !== "\xFF") {
                return null;
            }
            $marca = ord($bytes[$offset + 1]);
            $offset += 2;
            if ($marca === 0xD9 || ($marca >= 0xD0 && $marca <= 0xD7) || $marca === 0x01) {
                continue;
            }
            if ($offset + 1 >= $largo) {
                return null;
            }
            $segmento = unpack('n', substr($bytes, $offset, 2))[1];
            if (in_array($marca, [0xC0, 0xC1, 0xC2], true) && $offset + 8 < $largo) {
                $alto        = unpack('n', substr($bytes, $offset + 3, 2))[1];
                $ancho       = unpack('n', substr($bytes, $offset + 5, 2))[1];
                $componentes = ord($bytes[$offset + 7]);
                $espacio     = match ($componentes) {
                    1       => '/DeviceGray',
                    4       => '/DeviceCMYK',
                    default => '/DeviceRGB',
                };
                if ($ancho < 1 || $alto < 1) {
                    return null;
                }

                return ['w' => $ancho, 'h' => $alto, 'space' => $espacio];
            }
            $offset += $segmento;
        }

        return null;
    }

    /**
     * @return array{imagenes: list<string>, textos: list<string>}
     */
    private function flujos(string $bytes): array
    {
        $imagenes = [];
        $textos   = [];
        $offset   = 0;
        $largo    = strlen($bytes);
        while (($dictPos = strpos($bytes, '<<', $offset)) !== false) {
            $dictEnd = strpos($bytes, '>>', $dictPos);
            if ($dictEnd === false) {
                break;
            }
            $dict      = substr($bytes, $dictPos, $dictEnd - $dictPos);
            $streamKey = strpos($bytes, 'stream', $dictEnd);
            if ($streamKey === false || $streamKey > $dictEnd + 30 || ! preg_match('/\/Length\s+(\d+)/', $dict, $medida)) {
                $offset = $dictEnd + 2;
                continue;
            }
            $inicio = $streamKey + 6;
            if (($bytes[$inicio] ?? '') === "\r") {
                $inicio++;
            }
            if (($bytes[$inicio] ?? '') === "\n") {
                $inicio++;
            }
            $len = (int) $medida[1];
            if ($len <= 0 || $inicio + $len > $largo) {
                $offset = $dictEnd + 2;
                continue;
            }
            $stream = substr($bytes, $inicio, $len);
            if (str_contains($dict, 'DCTDecode') && str_starts_with($stream, "\xFF\xD8")) {
                $imagenes[] = $stream;
            } elseif (! str_contains($dict, '/Image') && ! str_contains($dict, 'DCTDecode')) {
                $plano = str_contains($dict, 'FlateDecode') ? $this->inflar($stream) : $stream;
                if ($plano !== '') {
                    $textos[] = $plano;
                }
            }
            $offset = $inicio + $len;
        }

        return ['imagenes' => $imagenes, 'textos' => $textos];
    }

    private function inflar(string $stream): string
    {
        $plano = @gzuncompress($stream);
        if (! is_string($plano)) {
            $plano = @gzinflate($stream);
        }

        return is_string($plano) ? $plano : '';
    }

    /**
     * @return list<string>
     */
    private function lineasDe(string $plano): array
    {
        $lineas = [];
        if (preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)\s*(?:Tj|\')/', $plano, $hallados) !== 1 && $hallados[1] === []) {
            return [];
        }
        foreach ($hallados[1] as $raw) {
            $lineas[] = $this->desescapar($raw);
        }

        return $lineas;
    }

    private function desescapar(string $raw): string
    {
        $texto = preg_replace_callback('/\\\\(?:([nrtbf()\\\\])|([0-7]{1,3}))/', static function (array $m): string {
            if (($m[1] ?? '') !== '') {
                return match ($m[1]) {
                    'n'     => "\n",
                    'r'     => "\r",
                    't'     => "\t",
                    'b'     => "\x08",
                    'f'     => "\f",
                    default => $m[1],
                };
            }

            return chr(octdec($m[2]));
        }, $raw);

        return is_string($texto) ? $texto : $raw;
    }

    /**
     * @param list<array{stream: string, imagenes: list<array{nombre: string, w: int, h: int, space: string, bytes: string}>}> $paginas
     */
    private function compilar(array $paginas): string
    {
        $objetos = [];
        $objetos[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objetos[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objetos[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $kids       = [];
        $siguiente  = 5;
        foreach ($paginas as $pagina) {
            $recursos = '/Font << /F1 3 0 R /F2 4 0 R >>';
            $nombres  = [];
            foreach ($pagina['imagenes'] as $imagen) {
                $idImagen = $siguiente++;
                $objetos[$idImagen] = '<< /Type /XObject /Subtype /Image /Width ' . $imagen['w']
                    . ' /Height ' . $imagen['h']
                    . ' /ColorSpace ' . $imagen['space']
                    . ' /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($imagen['bytes']) . " >>\nstream\n"
                    . $imagen['bytes'] . "\nendstream";
                $nombres[] = '/' . $imagen['nombre'] . ' ' . $idImagen . ' 0 R';
            }
            if ($nombres !== []) {
                $recursos .= ' /XObject << ' . implode(' ', $nombres) . ' >>';
            }
            $idContenido = $siguiente++;
            $idPagina    = $siguiente++;
            $objetos[$idContenido] = '<< /Length ' . strlen($pagina['stream']) . " >>\nstream\n" . $pagina['stream'] . 'endstream';
            $objetos[$idPagina] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents ' . $idContenido
                . ' 0 R /Resources << ' . $recursos . ' >> >>';
            $kids[] = $idPagina . ' 0 R';
        }
        $objetos[2] = '<< /Type /Pages /Count ' . count($kids) . ' /Kids [' . implode(' ', $kids) . '] >>';
        ksort($objetos);

        $pdf     = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objetos as $id => $cuerpo) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $cuerpo . "\nendobj\n";
        }
        $xref  = strlen($pdf);
        $total = max(array_keys($objetos)) + 1;
        $pdf .= "xref\n0 $total\n0000000000 65535 f \n";
        for ($i = 1; $i < $total; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size $total /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";

        return $pdf;
    }

    private function num(float $valor): string
    {
        return rtrim(rtrim(sprintf('%.2f', $valor), '0'), '.');
    }

    private function win(string $texto): string
    {
        $texto = str_replace(["\r", "\n"], ' ', $texto);
        $plano = iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto);
        if ($plano === false) {
            $plano = preg_replace('/[^\x20-\x7E]/', ' ', $texto) ?? '';
        }

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $plano);
    }
}
