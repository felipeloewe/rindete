<?php

declare(strict_types=1);

use App\Libraries\ArchivoHoja;
use App\Libraries\Comprobante;
use App\Libraries\PdfRendicion;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class PdfRendicionTest extends CIUnitTestCase
{
    /** @var list<string> */
    private array $archivos = [];

    protected function tearDown(): void
    {
        $comprobantes = new Comprobante();
        foreach ($this->archivos as $nombre) {
            $comprobantes->borrar($nombre);
        }
        parent::tearDown();
    }

    public function testLaCaratulaYLosCuadrosCopianJpgYPdf(): void
    {
        $jpg = (new Comprobante())->guardarBytes(1, $this->jpeg(), 'jpg');
        $this->assertTrue($jpg['ok']);
        $this->archivos[] = $jpg['nombre'];
        $boleta = (new Comprobante())->guardarBytes(1, ArchivoHoja::pdf('Boleta interna', [[
            'titulo'  => '',
            'headers' => ['Detalle'],
            'filas'   => [['Boleta 99']],
        ]]), 'pdf');
        $this->assertTrue($boleta['ok']);
        $this->archivos[] = $boleta['nombre'];

        $pdf = (new PdfRendicion())->armar(
            [
                'titulo'   => 'Terreno norte',
                'nota'     => 'Marzo',
                'estado'   => 'lista',
                'lista_en' => '2026-12-16 15:00:00',
            ],
            ['nombre' => 'Fundación del Norte'],
            'Ana Pérez',
            [
                $this->gasto('Peaje del consultor', 'Ruta Cinco', '2026-12-10', 15000, $jpg['nombre']),
                $this->gasto('Colación', 'Local Sur', '2026-12-11', 3500, ''),
                $this->gasto('Boleta adjunta', 'Emisor', '2026-12-12', 2000, $boleta['nombre']),
            ],
            'CLP',
        );

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('DCTDecode', $pdf);
        $this->assertStringContainsString('/Width 30', $pdf);
        $this->assertStringContainsString('Peaje del consultor', $pdf);
        $this->assertStringContainsString('Este gasto no tiene respaldo', $pdf);
        $this->assertStringContainsString('Boleta 99', $pdf);
        $this->assertStringContainsString(' re S', $pdf);
    }

    /**
     * @return array<string, mixed>
     */
    private function gasto(string $concepto, string $proveedor, string $fecha, float $monto, string $comprobante): array
    {
        return [
            'concepto'    => $concepto,
            'proveedor'   => $proveedor,
            'fecha'       => $fecha,
            'monto'       => $monto,
            'moneda'      => 'CLP',
            'comprobante' => $comprobante,
        ];
    }

    private function jpeg(): string
    {
        $imagen = imagecreatetruecolor(30, 12);
        $color  = imagecolorallocate($imagen, 180, 40, 40);
        imagefilledrectangle($imagen, 0, 0, 29, 11, $color === false ? 0 : $color);
        ob_start();
        imagejpeg($imagen, null, 90);
        $bytes = ob_get_clean();
        imagedestroy($imagen);

        return is_string($bytes) ? $bytes : '';
    }
}
