<?php

declare(strict_types=1);

use App\Libraries\Comprobante;
use App\Libraries\InformeServicio;
use App\Libraries\PoliticaDatos;
use App\Libraries\ReembolsoServicio;
use App\Models\EmpresaModel;
use App\Models\GastoModel;
use App\Models\GastoReembolsoModel;
use App\Models\InstitucionModel;
use App\Models\ReembolsoModel;
use App\Models\RendicionModel;
use App\Models\UsuarioModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class ReembolsosTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate   = true;
    protected $namespace = 'App';
    protected $refresh   = true;

    /** @var list<string> */
    private array $archivos = [];

    /** @var list<string> */
    private array $temporales = [];

    protected function tearDown(): void
    {
        $comprobantes = new Comprobante();
        foreach ($this->archivos as $nombre) {
            $comprobantes->borrar($nombre);
        }
        foreach ($this->temporales as $ruta) {
            if (is_file($ruta)) {
                unlink($ruta);
            }
        }
        parent::tearDown();
    }

    public function testElReembolsoQuedaDelUsuarioYFueraDeLaEmpresa(): void
    {
        $this->postForm('registro', $this->cuenta());
        $ana     = model(UsuarioModel::class)->porEmail('ana@acme.test');
        $empresa = model(EmpresaModel::class)->find($ana['empresa_id']);
        $this->assertSame(0, (int) $ana['rinde']);

        $this->withSession(['usuario_id' => $ana['id']]);
        $vacio = $this->get('reembolsos');
        $vacio->assertOK();
        $vacio->assertSee('Reembolsos');
        $vacio->assertSee('Todavía no hay instituciones.');
        $panel = $this->get('panel');
        $panel->assertOK();
        $panel->assertSee('Gastos para otras instituciones.');

        $sinNombre = $this->postForm('reembolsos/instituciones', ['nombre' => '', 'nota' => '']);
        $sinNombre->assertSessionHas('errores', ['Escribe el nombre de la institución.']);

        $this->postForm('reembolsos/instituciones', [
            'nombre' => 'Fundación del Norte',
            'nota'   => 'Convenio de terreno',
        ]);
        $institucion = model(InstitucionModel::class)->where('usuario_id', $ana['id'])->first();
        $this->assertSame('Fundación del Norte', $institucion['nombre']);

        $huerfana = $this->postForm('reembolsos/instituciones', ['nombre' => 'Sin uso', 'nota' => '']);
        $huerfana->assertRedirect();
        $sinUso = model(InstitucionModel::class)->where('nombre', 'Sin uso')->first();
        $this->postForm('reembolsos/instituciones/' . $sinUso['id'] . '/eliminar', []);
        $this->assertNull(model(InstitucionModel::class)->find($sinUso['id']));

        $this->postForm('reembolsos', [
            'institucion_id' => $institucion['id'],
            'titulo'         => 'Terreno norte',
            'nota'           => 'Marzo',
        ]);
        $reembolso = model(ReembolsoModel::class)->where('usuario_id', $ana['id'])->first();
        $this->assertSame('abierta', $reembolso['estado']);
        $this->assertSame((int) $institucion['id'], (int) $reembolso['institucion_id']);

        $temprano = $this->postForm('reembolsos/' . $reembolso['id'] . '/lista', []);
        $temprano->assertSessionHas('errores', ['Agrega al menos un gasto antes de dejarlo lista.']);
        $this->assertSame('abierta', model(ReembolsoModel::class)->find($reembolso['id'])['estado']);

        $this->postForm('reembolsos/' . $reembolso['id'] . '/gastos', [
            'concepto'  => 'Peaje del consultor',
            'proveedor' => 'Ruta Cinco',
            'fecha'     => '2026-12-10',
            'monto'     => '15000',
            'nota'      => 'Ida al predio',
        ]);
        $gasto = model(GastoReembolsoModel::class)->where('reembolso_id', $reembolso['id'])->first();
        $this->assertSame('Peaje del consultor', $gasto['concepto']);
        $this->assertEquals(15000, (float) $gasto['monto']);

        $archivo = (new ReembolsoServicio())->gasto($ana, $empresa, $reembolso, [
            'concepto'  => 'Colación',
            'proveedor' => 'Local Sur',
            'fecha'     => '2026-12-11',
            'monto'     => '3500',
            'nota'      => '',
        ], $this->pdf());
        $this->assertTrue($archivo['ok']);
        $conArchivo = model(GastoReembolsoModel::class)->find($archivo['id']);
        $this->archivos[] = (string) $conArchivo['comprobante'];
        $this->assertGreaterThan(0, (new Comprobante())->usado((int) $empresa['id']));

        $this->assertSame(0, model(GastoModel::class)->countAllResults());
        $this->assertSame(0, model(RendicionModel::class)->countAllResults());
        $this->assertSame(0, db_connect()->table('pre_asientos')->countAllResults());
        $informe = (new InformeServicio())->gastos((int) $empresa['id'], 2026, 12, null);
        $this->assertSame([], $informe['filas']);

        $pagina = $this->get('reembolsos/' . $reembolso['id']);
        $pagina->assertOK();
        $pagina->assertSee('Terreno norte');
        $pagina->assertSee('Fundación del Norte');
        $pagina->assertSee('Peaje del consultor');
        $pagina->assertSee('CLP 18.500');
        $pagina->assertSee('Agregar gasto');

        $empresaLista = $this->get('gastos');
        $empresaLista->assertOK();
        $empresaLista->assertDontSee('Peaje del consultor');
        $rendiciones = $this->get('rendiciones');
        $rendiciones->assertOK();
        $rendiciones->assertDontSee('Terreno norte');

        $this->postForm('reembolsos/' . $reembolso['id'] . '/gastos/' . $gasto['id'], [
            'concepto'  => 'Peaje corregido',
            'proveedor' => 'Ruta Cinco',
            'fecha'     => '2026-12-10',
            'monto'     => '16000',
            'nota'      => 'Ida y vuelta',
        ]);
        $this->assertSame('Peaje corregido', model(GastoReembolsoModel::class)->find($gasto['id'])['concepto']);

        $this->postForm('reembolsos/' . $reembolso['id'] . '/lista', []);
        $this->assertSame('lista', model(ReembolsoModel::class)->find($reembolso['id'])['estado']);
        $cerrado = $this->get('reembolsos/' . $reembolso['id']);
        $cerrado->assertOK();
        $cerrado->assertSee('Lista');
        $cerrado->assertDontSee('Agregar gasto');
        $cerrado->assertSee('Marcar reembolsada');

        $tarde = $this->postForm('reembolsos/' . $reembolso['id'] . '/gastos', [
            'concepto'  => 'No debe entrar',
            'proveedor' => 'Kiosco',
            'fecha'     => '2026-12-12',
            'monto'     => '1000',
            'nota'      => '',
        ]);
        $tarde->assertSessionHas('errores', ['Este reembolso ya no está abierto.']);
        $this->assertNull(model(GastoReembolsoModel::class)->where('concepto', 'No debe entrar')->first());

        $ocupada = $this->postForm('reembolsos/instituciones/' . $institucion['id'] . '/eliminar', []);
        $ocupada->assertSessionHas('errores', ['Esta institución tiene reembolsos. No se puede quitar.']);

        $this->postForm('reembolsos/' . $reembolso['id'] . '/reembolsada', []);
        $pagada = $this->get('reembolsos/' . $reembolso['id']);
        $pagada->assertOK();
        $pagada->assertSee('Reembolsada');
        $pagada->assertSee('La marcaste reembolsada.');
        $pagada->assertDontSee('Volver a abrir');
        $reabierta = $this->postForm('reembolsos/' . $reembolso['id'] . '/abrir', []);
        $reabierta->assertSessionHas('errores', ['Solo puedes volver a abrir una rendición lista.']);

        $lista = $this->get('reembolsos?institucion=' . $institucion['id']);
        $lista->assertOK();
        $lista->assertSee('Terreno norte');
        $lista->assertSee('CLP 19.500');

        $luis = model(UsuarioModel::class)->insert([
            'empresa_id' => $ana['empresa_id'],
            'nombre'     => 'Luis Soto',
            'email'      => 'luis@acme.test',
            'password'   => password_hash('clave-segura', PASSWORD_DEFAULT),
            'rol'        => 'rendidor',
            'activo'     => 1,
            'rinde'      => 1,
            'creado'     => date('Y-m-d H:i:s'),
        ] + PoliticaDatos::marca(), true);
        $this->withSession(['usuario_id' => $luis]);
        $ajeno = $this->get('reembolsos/' . $reembolso['id']);
        $ajeno->assertRedirectTo(site_url('reembolsos'));
        $ajeno->assertSessionHas('error', 'No encontramos ese reembolso.');
        $suyo = $this->get('reembolsos');
        $suyo->assertOK();
        $suyo->assertDontSee('Fundación del Norte');
        $suyo->assertDontSee('Terreno norte');
        $intruso = $this->postForm('reembolsos', [
            'institucion_id' => $institucion['id'],
            'titulo'         => 'Intento ajeno',
            'nota'           => '',
        ]);
        $intruso->assertSessionHas('errores', ['Elige una institución.']);
        $this->assertNull(model(ReembolsoModel::class)->where('titulo', 'Intento ajeno')->first());
    }

    public function testElPdfSeDescargaYElEnvioQuedaRegistrado(): void
    {
        $this->postForm('registro', $this->cuenta());
        $ana = model(UsuarioModel::class)->porEmail('ana@acme.test');
        $this->withSession(['usuario_id' => $ana['id']]);
        $this->postForm('reembolsos/instituciones', ['nombre' => 'Fundación del Norte', 'nota' => '']);
        $institucion = model(InstitucionModel::class)->where('usuario_id', $ana['id'])->first();
        $this->postForm('reembolsos', [
            'institucion_id' => $institucion['id'],
            'titulo'         => 'Terreno norte',
            'nota'           => '',
        ]);
        $reembolso = model(ReembolsoModel::class)->where('usuario_id', $ana['id'])->first();
        $this->postForm('reembolsos/' . $reembolso['id'] . '/gastos', [
            'concepto'  => 'Peaje del consultor',
            'proveedor' => 'Ruta Cinco',
            'fecha'     => '2026-12-10',
            'monto'     => '15000',
            'nota'      => '',
        ]);

        $pdf = $this->get('reembolsos/' . $reembolso['id'] . '/pdf');
        $pdf->assertOK();
        $pdf->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->response()->getBody());
        $this->assertStringContainsString('Peaje del consultor', $pdf->response()->getBody());

        $this->postForm('reembolsos/' . $reembolso['id'] . '/lista', []);
        $correo = $this->postForm('reembolsos/' . $reembolso['id'] . '/enviar', ['destino' => 'institucion@norte.cl']);
        $correo->assertSessionHas('errores', ['El correo de salida de Rindete no está configurado. Descarga el PDF y envíalo tú.']);
        $this->assertSame('lista', model(ReembolsoModel::class)->find($reembolso['id'])['estado']);

        $this->postForm('reembolsos/' . $reembolso['id'] . '/whatsapp', []);
        $marcada = model(ReembolsoModel::class)->find($reembolso['id']);
        $this->assertSame('enviada', $marcada['estado']);
        $this->assertSame('whatsapp', $marcada['canal']);
        $pagina = $this->get('reembolsos/' . $reembolso['id']);
        $pagina->assertOK();
        $pagina->assertSee('Enviada');
        $pagina->assertSee('por WhatsApp');
        $pagina->assertSee('Descargar PDF');

        $luis = model(UsuarioModel::class)->insert([
            'empresa_id' => $ana['empresa_id'],
            'nombre'     => 'Luis Soto',
            'email'      => 'luis@acme.test',
            'password'   => password_hash('clave-segura', PASSWORD_DEFAULT),
            'rol'        => 'rendidor',
            'activo'     => 1,
            'rinde'      => 1,
            'creado'     => date('Y-m-d H:i:s'),
        ] + PoliticaDatos::marca(), true);
        $ajeno = $this->withSession(['usuario_id' => $luis])->get('reembolsos/' . $reembolso['id'] . '/pdf');
        $ajeno->assertRedirectTo(site_url('reembolsos'));
    }

    public function testElComprobanteNoEntraSiSuperaElEspacio(): void
    {
        $this->postForm('registro', $this->cuenta());
        $ana     = model(UsuarioModel::class)->porEmail('ana@acme.test');
        $empresa = model(EmpresaModel::class)->find($ana['empresa_id']);
        model(EmpresaModel::class)->update($empresa['id'], ['cupo_bytes' => 10]);
        $empresa = model(EmpresaModel::class)->find($empresa['id']);
        $antes   = (new Comprobante())->usado((int) $empresa['id']);
        $servicio = new ReembolsoServicio();
        $institucion = $servicio->institucion($ana, 'Cliente Sur', '');
        $reembolso   = $servicio->crear($ana, $institucion['id'], 'Visita', '');
        $fila        = model(ReembolsoModel::class)->find($reembolso['id']);
        $resultado   = $servicio->gasto($ana, $empresa, $fila, [
            'concepto'  => 'Taxi',
            'proveedor' => 'Radio taxi',
            'fecha'     => '2026-12-12',
            'monto'     => '8000',
            'nota'      => '',
        ], $this->pdf());

        $this->assertFalse($resultado['ok']);
        $this->assertSame(['Ese comprobante supera el espacio del plan Free (2 GB).'], $resultado['errores']);
        $this->assertSame(0, model(GastoReembolsoModel::class)->countAllResults());
        $this->assertSame($antes, (new Comprobante())->usado((int) $empresa['id']));
    }

    private function pdf(): UploadedFile
    {
        $ruta = WRITEPATH . 'reembolso-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($ruta, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");
        $this->temporales[] = $ruta;

        return new UploadedFile($ruta, 'nota.pdf', 'application/pdf', (int) filesize($ruta), UPLOAD_ERR_OK);
    }

    /**
     * @return array<string, string>
     */
    private function cuenta(): array
    {
        return [
            'pais'            => 'CL',
            'empresa'         => 'Acme SpA',
            'id_fiscal'       => '12.345.678-5',
            'nombre'          => 'Ana Pérez',
            'email'           => 'ana@acme.test',
            'password'        => 'clave-segura',
            'acepta_politica' => '1',
        ];
    }

    /**
     * @param array<string, string> $data
     */
    private function postForm(string $path, array $data)
    {
        $security = service('security');
        $data[$security->getTokenName()] = $security->getHash();

        return $this->post($path, $data);
    }
}
