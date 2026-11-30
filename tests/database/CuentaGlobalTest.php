<?php

declare(strict_types=1);

use App\Libraries\NominaFondos;
use App\Libraries\PersonaServicio;
use App\Models\CategoriaModel;
use App\Models\EmpresaModel;
use App\Models\FondoModel;
use App\Models\MedioModel;
use App\Models\RendicionModel;
use App\Models\SolicitudModel;
use App\Models\TarjetaModel;
use App\Models\UsuarioModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class CuentaGlobalTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate   = true;
    protected $namespace = 'App';
    protected $refresh   = true;

    public function testCadaRendidorTieneSuCuentaYElAbonoConfirmaLaNomina(): void
    {
        $seguridad = service('security');
        $this->post('registro', [
            'pais'      => 'CL',
            'empresa'   => 'Acme SpA',
            'id_fiscal' => '12.345.678-5',
            'nombre'    => 'Ana Pérez',
            'email'     => 'ana@acme.test',
            'password'  => 'clave-segura',
            'acepta_politica' => '1',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $ana = model(UsuarioModel::class)->porEmail('ana@acme.test');
        $empresa = model(EmpresaModel::class)->find($ana['empresa_id']);
        $alta = (new PersonaServicio())->crear($empresa, [
            'nombre'          => 'Luis Soto',
            'email'           => 'luis@acme.test',
            'password'        => 'clave-segura',
            'acepta_politica' => '1',
            'id_fiscal'       => '11.111.111-1',
            'cuenta_banco'    => '12345678',
            'banco_destino'   => '016',
        ]);
        $this->assertTrue($alta['ok'], implode(' ', $alta['errores']));
        $luis = model(UsuarioModel::class)->porEmail('luis@acme.test');

        $this->withSession(['usuario_id' => $ana['id']]);
        $seguridad = service('security');
        $this->post('personas/' . $ana['id'], [
            'id_fiscal'        => '12.345.678-5',
            'cuenta_banco'     => '99887766',
            'banco_destino'    => '016',
            'global_cliente'   => '2000000584',
            'global_billetera' => '111',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Datos de la persona guardados.');
        $seguridad = service('security');
        $this->post('personas/' . $luis['id'], [
            'id_fiscal'        => '11.111.111-1',
            'cuenta_banco'     => '12345678',
            'banco_destino'    => '016',
            'activo'           => '1',
            'global_cliente'   => '2000000999',
            'global_billetera' => '222',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Datos de la persona guardados.');

        $seguridad = service('security');
        $repetida = $this->post('personas/' . $luis['id'], [
            'id_fiscal'        => '11.111.111-1',
            'cuenta_banco'     => '12345678',
            'banco_destino'    => '016',
            'activo'           => '1',
            'global_cliente'   => '2000000584',
            'global_billetera' => '333',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $repetida->assertSessionHas('errores', ['Esa cuenta Global66 ya es de otra persona.']);
        $this->assertSame(2, model(TarjetaModel::class)->where('emisor', 'global66')->countAllResults());

        $pagina = $this->get('personas');
        $pagina->assertSee('Cuenta Global66 2000000584');
        $pagina->assertSee('Cuenta Global66 2000000999');

        $categoria = model(CategoriaModel::class)->where('empresa_id', $empresa['id'])->first();
        $ahora = date('Y-m-d H:i:s');
        model(SolicitudModel::class)->insert([
            'empresa_id'   => $empresa['id'],
            'usuario_id'   => $ana['id'],
            'categoria_id' => $categoria['id'],
            'motivo'       => 'Viático de noviembre',
            'monto'        => 15000,
            'moneda'       => 'CLP',
            'estado'       => 'aceptada',
            'detalle'      => '',
            'turno_orden'  => 0,
            'creada'       => $ahora,
            'resuelta'     => $ahora,
        ]);
        $nomina = (new NominaFondos())->cerrar((int) $empresa['id'], (int) date('Y'), (int) date('n'));
        $this->assertTrue($nomina['ok'], implode(' ', $nomina['errores']));
        $fondo = model(FondoModel::class)->where('usuario_id', $ana['id'])->where('origen', '')->first();
        $this->assertSame(0, (int) $fondo['en_cuenta']);

        $seguridad = service('security');
        $this->post('parametros/medios', [
            'proveedor' => 'global66',
            'secreto'   => 'clave-global',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $medio = model(MedioModel::class)->where('proveedor', 'global66')->first();

        $abono = $this->withBodyFormat('json')
            ->withHeaders(['x-api-key' => 'clave-global'])
            ->post('webhooks/global66/' . $medio['clave'], [
                'event' => 'WALLET - Founding status',
                'data'  => [
                    'transactionId'        => 34567687,
                    'status'               => 'COMPLETED',
                    'originAmount'         => 15000,
                    'originCurrencyCode'   => 'CLP',
                    'thirdPartyClientName' => 'Acme S.A.',
                    'customerId'           => '2000000584',
                    'type'                 => 'DEPOSIT',
                ],
            ]);
        $abono->assertOK();
        $this->assertSame(1, (int) model(FondoModel::class)->find($fondo['id'])['en_cuenta']);
        $this->assertSame('34567687', (string) model(FondoModel::class)->find($fondo['id'])['track_id']);
        $this->assertSame('en_cuenta', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-abono-34567687')->get()->getRowArray()['estado']);

        $ajeno = $this->withBodyFormat('json')
            ->withHeaders(['x-api-key' => 'clave-global'])
            ->post('webhooks/global66/' . $medio['clave'], [
                'event' => 'WALLET - Founding status',
                'data'  => [
                    'transactionId'        => 34567688,
                    'status'               => 'COMPLETED',
                    'originAmount'         => 8000,
                    'originCurrencyCode'   => 'CLP',
                    'thirdPartyClientName' => 'Otra',
                    'customerId'           => '2000000999',
                    'type'                 => 'DEPOSIT',
                ],
            ]);
        $ajeno->assertOK();
        $this->assertSame('sin_nomina', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-abono-34567688')->get()->getRowArray()['estado']);
        $this->assertSame(0, model(FondoModel::class)->where('usuario_id', $luis['id'])->where('en_cuenta', 1)->countAllResults());

        $egreso = $this->withBodyFormat('json')
            ->withHeaders(['x-api-key' => 'clave-global'])
            ->post('webhooks/global66/' . $medio['clave'], [
                'event'   => 'RMT - Transaction',
                'payload' => [
                    'transactionId'       => 88,
                    'status'              => 'successful',
                    'destinyAmount'       => 4990,
                    'destinyCurrencyCode' => 'CLP',
                    'customerId'          => '2000000584',
                    'purpose'             => 'Viático',
                    'createdAt'           => date('c'),
                ],
            ]);
        $egreso->assertOK();
        $this->assertSame('por_rendir', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-remesa-88')->get()->getRowArray()['estado']);
        $this->assertSame(0, model(RendicionModel::class)->where('origen', 'tarjeta')->countAllResults());

        $otro = $this->withBodyFormat('json')
            ->withHeaders(['x-api-key' => 'clave-global'])
            ->post('webhooks/global66/' . $medio['clave'], [
                'event'   => 'RMT - Transaction',
                'payload' => [
                    'transactionId'       => 90,
                    'status'              => 'successful',
                    'destinyAmount'       => 1000,
                    'destinyCurrencyCode' => 'CLP',
                    'customerId'          => '2000000999',
                    'purpose'             => 'Taxi',
                    'createdAt'           => date('c'),
                ],
            ]);
        $otro->assertOK();
        $this->assertSame('por_rendir', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-remesa-90')->get()->getRowArray()['estado']);
        $this->assertSame(0, model(RendicionModel::class)->where('usuario_id', $luis['id'])->countAllResults());
    }

    public function testElTraspasoEntregaLaSolicitudYElCargoDescuentaElFondo(): void
    {
        $seguridad = service('security');
        $this->post('registro', [
            'pais'      => 'CL',
            'empresa'   => 'Acme SpA',
            'id_fiscal' => '12.345.678-5',
            'nombre'    => 'Ana Pérez',
            'email'     => 'ana@acme.test',
            'password'  => 'clave-segura',
            'acepta_politica' => '1',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $ana = model(UsuarioModel::class)->porEmail('ana@acme.test');
        $empresa = model(EmpresaModel::class)->find($ana['empresa_id']);
        $this->withSession(['usuario_id' => $ana['id']]);
        $seguridad = service('security');
        $this->post('personas/' . $ana['id'], [
            'id_fiscal'        => '12.345.678-5',
            'cuenta_banco'     => '99887766',
            'banco_destino'    => '016',
            'global_cliente'   => '2000000584',
            'global_billetera' => '111',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Datos de la persona guardados.');

        $categoria = model(CategoriaModel::class)->where('empresa_id', $empresa['id'])->where('activa', 1)->first();
        $ahora = date('Y-m-d H:i:s');
        $solicitudId = model(SolicitudModel::class)->insert([
            'empresa_id'   => $empresa['id'],
            'usuario_id'   => $ana['id'],
            'categoria_id' => $categoria['id'],
            'motivo'       => 'Fondo de noviembre',
            'monto'        => 15000,
            'moneda'       => 'CLP',
            'estado'       => 'aceptada',
            'detalle'      => '',
            'turno_orden'  => 0,
            'creada'       => $ahora,
            'resuelta'     => $ahora,
        ], true);
        $seguridad = service('security');
        $this->post('parametros/medios', [
            'proveedor' => 'global66',
            'secreto'   => 'clave-global',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $medio = model(MedioModel::class)->where('proveedor', 'global66')->first();
        $abono = $this->withBodyFormat('json')
            ->withHeaders(['x-api-key' => 'clave-global'])
            ->post('webhooks/global66/' . $medio['clave'], [
                'event' => 'WALLET - Founding status',
                'data'  => [
                    'transactionId'        => 555,
                    'trackId'              => 'TRK-99',
                    'status'               => 'COMPLETED',
                    'originAmount'         => 15000,
                    'originCurrencyCode'   => 'CLP',
                    'thirdPartyClientName' => 'Acme S.A.',
                    'customerId'           => '2000000584',
                    'type'                 => 'DEPOSIT',
                ],
            ]);
        $abono->assertOK();
        $solicitud = model(SolicitudModel::class)->find($solicitudId);
        $this->assertSame('entregada', $solicitud['estado']);
        $fondo = model(FondoModel::class)->where('solicitud_id', $solicitudId)->first();
        $this->assertSame('abierto', $fondo['estado']);
        $this->assertSame(1, (int) $fondo['en_cuenta']);
        $this->assertSame('TRK-99', (string) $fondo['track_id']);
        $this->assertEquals(15000, $fondo['saldo']);
        $this->assertSame(0, model(FondoModel::class)->where('origen', 'tarjeta')->countAllResults());

        $cargo = $this->withBodyFormat('json')
            ->withHeaders(['x-api-key' => 'clave-global'])
            ->post('webhooks/global66/' . $medio['clave'], [
                'event'   => 'RMT - Transaction',
                'payload' => [
                    'transactionId'       => 88,
                    'status'              => 'successful',
                    'destinyAmount'       => 4000,
                    'destinyCurrencyCode' => 'CLP',
                    'customerId'          => '2000000584',
                    'purpose'             => 'Almuerzo',
                    'createdAt'           => date('c'),
                ],
            ]);
        $cargo->assertOK();
        $movimiento = db_connect()->table('movimientos_medio')->where('externo_id', 'g66-remesa-88')->get()->getRowArray();
        $this->assertSame('por_rendir', $movimiento['estado']);
        $this->assertSame(0, model(RendicionModel::class)->where('fondo_id', $fondo['id'])->countAllResults());

        $anio = (int) date('Y');
        $mes = (int) date('n');
        $pagina = $this->withSession(['usuario_id' => $ana['id']])->get('informes/medios?anio=' . $anio . '&mes=' . $mes);
        $pagina->assertOK();
        $pagina->assertSee('Rendir en el fondo');
        $pagina->assertSee('Llegó a la cuenta');
        $pagina->assertSee('Almuerzo');

        $seguridad = service('security');
        $rendir = $this->withSession(['usuario_id' => $ana['id']])->post('informes/medios/' . $movimiento['id'] . '/rendir', [
            'anio'         => (string) $anio,
            'mes'          => (string) $mes,
            'categoria_id' => (string) $categoria['id'],
            'fondo_id'     => (string) $fondo['id'],
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $rendir->assertRedirect();
        $rendir->assertSessionHas('ok', 'El cargo quedó en el fondo de esa persona.');
        $this->assertSame('en_rendicion', db_connect()->table('movimientos_medio')->where('id', $movimiento['id'])->get()->getRowArray()['estado']);
        $this->assertEquals(11000, model(FondoModel::class)->find($fondo['id'])['saldo']);
        $rendicion = model(RendicionModel::class)->where('fondo_id', $fondo['id'])->first();
        $this->assertSame('abierta', $rendicion['estado']);
        $this->assertEquals(15000, $rendicion['monto_por_rendir']);
        $gasto = model(\App\Models\GastoModel::class)->where('rendicion_id', $rendicion['id'])->first();
        $this->assertSame('Almuerzo', $gasto['concepto']);
        $this->assertEquals(4000, $gasto['monto']);
        $this->assertSame('en_rendicion', $gasto['estado']);

        $grande = $this->withBodyFormat('json')
            ->withHeaders(['x-api-key' => 'clave-global'])
            ->post('webhooks/global66/' . $medio['clave'], [
                'event'   => 'RMT - Transaction',
                'payload' => [
                    'transactionId'       => 91,
                    'status'              => 'successful',
                    'destinyAmount'       => 20000,
                    'destinyCurrencyCode' => 'CLP',
                    'customerId'          => '2000000584',
                    'purpose'             => 'Demasiado',
                    'createdAt'           => date('c'),
                ],
            ]);
        $grande->assertOK();
        $exceso = db_connect()->table('movimientos_medio')->where('externo_id', 'g66-remesa-91')->get()->getRowArray();
        $seguridad = service('security');
        $rechazo = $this->withSession(['usuario_id' => $ana['id']])->post('informes/medios/' . $exceso['id'] . '/rendir', [
            'anio'         => (string) $anio,
            'mes'          => (string) $mes,
            'categoria_id' => (string) $categoria['id'],
            'fondo_id'     => (string) $fondo['id'],
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $rechazo->assertSessionHas('error', 'Elige un fondo abierto con saldo para este cargo.');
        $this->assertEquals(11000, model(FondoModel::class)->find($fondo['id'])['saldo']);
        $this->assertSame('por_rendir', db_connect()->table('movimientos_medio')->where('id', $exceso['id'])->get()->getRowArray()['estado']);
    }
}
