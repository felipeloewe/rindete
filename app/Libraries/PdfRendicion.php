<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * PDF de una rendición de reembolso: carátula y un cuadro por respaldo.
 */
class PdfRendicion
{
    /**
     * @param array<string, mixed>       $reembolso
     * @param array<string, mixed>       $institucion
     * @param list<array<string, mixed>> $gastos
     */
    public function armar(array $reembolso, array $institucion, string $persona, array $gastos, string $moneda): string
    {
        $paginas = $this->caratula($reembolso, $institucion, $persona, $gastos, $moneda);
        $total   = count($gastos);
        foreach ($gastos as $i => $gasto) {
            foreach ($this->paginasGasto($gasto, $i + 1, $total, $moneda) as $pagina) {
                $paginas[] = $pagina;
            }
        }
        if ($paginas === []) {
            $paginas[] = ['stream' => "BT\n/F1 12 Tf\n40 800 Td\n(Rendicion) Tj\nET\n", 'imagen' => null];
        }

        return $this->compilar($paginas);
    }

    /**
     * @param array<string, mixed>       $reembolso
     * @param array<string, mixed>       $institucion
     * @param list<array<string, mixed>> $gastos
     *
     * @return list<array{stream: string, imagen: ?array{w: int, h: int, space: string, bytes: string}}>
     */
    private function caratula(array $reembolso, array $institucion, string $persona, array $gastos, string $moneda): array
    {
        $lineas = [
            'Institución: ' . (string) ($institucion['nombre'] ?? ''),
            'Proyecto: ' . (string) ($reembolso['titulo'] ?? ''),
        ];
        $nota = trim((string) ($reembolso['nota'] ?? ''));
        if ($nota !== '') {
            $lineas[] = 'Nota: ' . $nota;
        }
        $lineas[] = 'Persona: ' . $persona;
        $lineas[] = 'Estado: ' . Estados::reembolso((string) ($reembolso['estado'] ?? ''));
        $cuando = (string) ($reembolso['lista_en'] ?? $reembolso['creada'] ?? '');
        if ($cuando !== '') {
            $momento = strtotime($cuando);
            $lineas[] = 'Fecha: ' . ($momento === false ? $cuando : date('d/m/Y', $momento));
        }
        $lineas[] = '';
        $lineas[] = 'Gastos';
        $suma = 0.0;
        foreach ($gastos as $i => $gasto) {
            $suma += (float) $gasto['monto'];
            $lineas[] = ($i + 1) . '. ' . $this->fila($gasto, $moneda);
        }
        $lineas[] = '';
        $lineas[] = 'Total ' . Montos::formato($suma, $moneda);
        $lineas[] = 'Cada respaldo va en el cuadro de la página siguiente.';

        $paginas = [];
        foreach (array_chunk($lineas, 40) as $indice => $bloque) {
            $stream = "BT\n";
            if ($indice === 0) {
                $stream .= "/F1 18 Tf\n40 800 Td\n(" . $this->win('Rendición') . ") Tj\n/F1 11 Tf\n";
                $y = 770;
            } else {
                $stream .= "/F1 11 Tf\n";
                $y = 800;
            }
            foreach ($bloque as $linea) {
                $stream .= '1 0 0 1 40 ' . $y . ' Tm (' . $this->win($linea) . ") Tj\n";
                $y -= 16;
            }
            $stream .= "ET\n";
            $paginas[] = ['stream' => $stream, 'imagen' => null];
        }

        return $paginas;
    }

    /**
     * @param array<string, mixed> $gasto
     *
     * @return list<array{stream: string, imagen: ?array{w: int, h: int, space: string, bytes: string}}>
     */
    private function paginasGasto(array $gasto, int $numero, int $total, string $moneda): array
    {
        $caption = 'Gasto ' . $numero . ' de ' . $total . ' · ' . $this->fila($gasto, $moneda);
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
     * @param array<string, mixed> $gasto
     */
    private function fila(array $gasto, string $moneda): string
    {
        $fecha = strtotime((string) ($gasto['fecha'] ?? ''));

        return ($fecha === false ? (string) ($gasto['fecha'] ?? '') : date('d/m/Y', $fecha))
            . ' · ' . (string) ($gasto['concepto'] ?? '')
            . ' · ' . (string) ($gasto['proveedor'] ?? '')
            . ' · ' . Montos::formato((float) ($gasto['monto'] ?? 0), (string) ($gasto['moneda'] ?? $moneda));
    }

    /**
     * @param ?array{w: int, h: int, space: string, bytes: string} $imagen
     * @param list<string>                                         $lineas
     *
     * @return array{stream: string, imagen: ?array{w: int, h: int, space: string, bytes: string}}
     */
    private function cuadro(string $caption, ?array $imagen, array $lineas): array
    {
        $boxX = 40.0;
        $boxY = 48.0;
        $boxW = 515.0;
        $boxH = 690.0;
        $stream = "0.96 0.97 0.96 rg\n"
            . $boxX . ' ' . $boxY . ' ' . $boxW . ' ' . $boxH . " re f\n"
            . "0.05 0.32 0.35 RG\n1.2 w\n"
            . $boxX . ' ' . $boxY . ' ' . $boxW . ' ' . $boxH . " re S\n";
        if ($imagen !== null && $imagen['w'] > 0 && $imagen['h'] > 0) {
            $margen = 18.0;
            $escala = min(($boxW - 2 * $margen) / $imagen['w'], ($boxH - 2 * $margen) / $imagen['h']);
            $dw     = $imagen['w'] * $escala;
            $dh     = $imagen['h'] * $escala;
            $x      = $boxX + ($boxW - $dw) / 2;
            $y      = $boxY + ($boxH - $dh) / 2;
            $stream .= 'q ' . $this->num($dw) . ' 0 0 ' . $this->num($dh) . ' ' . $this->num($x) . ' ' . $this->num($y) . " cm /Im1 Do Q\n";
        }
        $stream .= "0 0.08 0.16 rg\nBT\n/F1 11 Tf\n1 0 0 1 40 790 Tm (" . $this->win(mb_substr($caption, 0, 110)) . ") Tj\n";
        $y = $boxY + $boxH - 28;
        foreach ($lineas as $linea) {
            if ($y < $boxY + 20) {
                break;
            }
            $stream .= '1 0 0 1 56 ' . $y . ' Tm (' . $this->win($linea) . ") Tj\n";
            $y -= 15;
        }
        $stream .= "ET\n";

        return ['stream' => $stream, 'imagen' => $imagen];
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
     * @param list<array{stream: string, imagen: ?array{w: int, h: int, space: string, bytes: string}}> $paginas
     */
    private function compilar(array $paginas): string
    {
        $objetos = [];
        $objetos[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objetos[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $kids       = [];
        $siguiente  = 4;
        foreach ($paginas as $pagina) {
            $recursos = '/Font << /F1 3 0 R >>';
            $imagen   = $pagina['imagen'];
            if ($imagen !== null) {
                $idImagen = $siguiente++;
                $objetos[$idImagen] = '<< /Type /XObject /Subtype /Image /Width ' . $imagen['w']
                    . ' /Height ' . $imagen['h']
                    . ' /ColorSpace ' . $imagen['space']
                    . ' /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($imagen['bytes']) . " >>\nstream\n"
                    . $imagen['bytes'] . "\nendstream";
                $recursos .= ' /XObject << /Im1 ' . $idImagen . ' 0 R >>';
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
