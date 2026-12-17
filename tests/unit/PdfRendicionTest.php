<?php

declare(strict_types=1);

use App\Libraries\ArchivoHoja;
use App\Libraries\Comprobante;
use App\Libraries\LogoEmpresa;
use App\Libraries\PdfRendicion;
use CodeIgniter\HTTP\Files\UploadedFile;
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
        $jpg = (new Comprobante())->guardarBytes(1, $this->jpeg(30, 12, 180, 40, 40), 'jpg');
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
            'Acme SpA',
            $this->jpeg(16, 10, 200, 80, 40),
        );

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('Rindete', $pdf);
        $this->assertStringContainsString('0.561 0.839 0.812', $pdf);
        $this->assertStringContainsString('0.024 0.875 0.780', $pdf);
        $this->assertStringContainsString('/ImL Do', $pdf);
        $this->assertStringContainsString('/Width 16', $pdf);
        $this->assertStringContainsString('DCTDecode', $pdf);
        $this->assertStringContainsString('/Width 30', $pdf);
        $this->assertStringContainsString('Peaje del consultor', $pdf);
        $this->assertStringContainsString('Este gasto no tiene respaldo', $pdf);
        $this->assertStringContainsString('Boleta 99', $pdf);
    }

    public function testElLogoSubidoQuedaEnElPdf(): void
    {
        $ruta = WRITEPATH . 'logo-prueba.jpg';
        file_put_contents($ruta, $this->jpeg(20, 20, 10, 80, 90));
        $archivo  = new UploadedFile($ruta, 'logo.jpg', 'image/jpeg', (int) filesize($ruta), UPLOAD_ERR_OK);
        $guardado = (new LogoEmpresa())->guardar(4242, $archivo);
        $this->assertTrue($guardado['ok'], implode(' ', $guardado['errores']));
        $bytes = (new LogoEmpresa())->bytes(4242);
        $this->assertNotNull($bytes);
        $pdf = (new PdfRendicion())->armar(
            ['titulo' => 'Marzo', 'nota' => '', 'estado' => 'lista', 'lista_en' => '2026-12-16 12:00:00'],
            ['nombre' => 'Cliente'],
            'Ana',
            [$this->gasto('Taxi', 'Radio', '2026-12-12', 8000, '')],
            'CLP',
            'Acme',
            $bytes,
        );
        (new LogoEmpresa())->borrar(4242);
        @unlink($ruta);

        $this->assertStringContainsString('/ImL Do', $pdf);
        $this->assertStringNotContainsString('Acme', $pdf);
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

    private function jpeg(int $ancho, int $alto, int $rojo, int $verde, int $azul): string
    {
        $imagen = imagecreatetruecolor($ancho, $alto);
        $color  = imagecolorallocate($imagen, $rojo, $verde, $azul);
        imagefilledrectangle($imagen, 0, 0, $ancho - 1, $alto - 1, $color === false ? 0 : $color);
        ob_start();
        imagejpeg($imagen, null, 90);
        $bytes = ob_get_clean();
        imagedestroy($imagen);

        return is_string($bytes) ? $bytes : '';
    }
}
