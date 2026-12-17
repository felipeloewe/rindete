<?php

declare(strict_types=1);

use App\Libraries\Global66Cuenta;
use App\Libraries\NominaFondos;
use App\Libraries\PersonaServicio;
use App\Libraries\SolicitudServicio;
use App\Libraries\TrazadorMedios;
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
        $this->apiValidada((int) $ana['id']);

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
        $this->assertSame(1, (int) model(TarjetaModel::class)->where('billetera', '111')->first()['validada']);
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
            'medio'        => 'global',
            'detalle'      => '',
            'turno_orden'  => 0,
            'creada'       => $ahora,
            'resuelta'     => $ahora,
        ]);
        $banco = (new NominaFondos())->cerrar((int) $empresa['id'], (int) date('Y'), (int) date('n'));
        $this->assertFalse($banco['ok']);
        $this->assertSame('Esas solicitudes tienen billetera Global66. Van a la nómina de Global, no al banco.', $banco['errores'][0]);

        $nomina = (new NominaFondos())->cerrarGlobal((int) $empresa['id'], (int) date('Y'), (int) date('n'));
        $this->assertTrue($nomina['ok'], implode(' ', $nomina['errores']));
        $solicitud = model(SolicitudModel::class)->where('usuario_id', $ana['id'])->first();
        $this->assertSame('aceptada', $solicitud['estado']);
        $this->assertSame(0, model(FondoModel::class)->where('usuario_id', $ana['id'])->countAllResults());
        $archivo = (new NominaFondos())->archivo((int) $empresa['id'], (int) $nomina['id']);
        $this->assertFalse($archivo['ok']);
        $this->assertSame('Esta nómina es de Global66. No se descarga para el banco.', $archivo['errores'][0]);

        $deAna = model(TarjetaModel::class)->where('billetera', '111')->first();
        $deLuisTarjeta = model(TarjetaModel::class)->where('billetera', '222')->first();
        $abono = [[
            'id'           => 34567687,
            'amount'       => 15000,
            'status'       => 'PAID',
            'type'         => 'PAY_IN',
            'typeMovement' => 'DEPOSIT',
            'comment'      => 'Acme S.A.',
            'currencyCode' => 'CLP',
            'date'         => date('c'),
        ]];
        $trazador = new TrazadorMedios();
        $trazador->incorporar((int) $empresa['id'], (int) $deAna['id'], $abono);
        $this->assertSame('trazado', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-mov-34567687')->get()->getRowArray()['estado']);
        $this->assertSame(0, model(FondoModel::class)->where('usuario_id', $ana['id'])->countAllResults());

        $validar = (new NominaFondos())->validar((int) $empresa['id'], (int) $nomina['id'], ['111' => $abono]);
        $this->assertSame(1, $validar['validadas']);
        $this->assertSame([], $validar['avisos']);
        $fondo = model(FondoModel::class)->where('usuario_id', $ana['id'])->first();
        $this->assertSame(1, (int) $fondo['en_cuenta']);
        $this->assertSame('34567687', (string) $fondo['track_id']);
        $this->assertSame('entregada', model(SolicitudModel::class)->find($solicitud['id'])['estado']);
        $this->assertSame('en_cuenta', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-mov-34567687')->get()->getRowArray()['estado']);
        $this->assertSame('validada', db_connect()->table('nominas')->where('id', $nomina['id'])->get()->getRowArray()['estado']);

        $trazador->incorporar((int) $empresa['id'], (int) $deLuisTarjeta['id'], [[
            'id'           => 34567688,
            'amount'       => 8000,
            'status'       => 'PAID',
            'type'         => 'PAY_IN',
            'typeMovement' => 'DEPOSIT',
            'comment'      => 'Otra',
            'currencyCode' => 'CLP',
            'date'         => date('c'),
        ]]);
        $this->assertSame('trazado', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-mov-34567688')->get()->getRowArray()['estado']);
        $this->assertSame(0, model(FondoModel::class)->where('usuario_id', $luis['id'])->countAllResults());

        $trazador->incorporar((int) $empresa['id'], (int) $deAna['id'], [[
            'id'           => 88,
            'amount'       => 4990,
            'status'       => 'PAID',
            'type'         => 'PURCHASE',
            'typeMovement' => 'WITHDRAWAL',
            'comment'      => 'Viático',
            'currencyCode' => 'CLP',
            'date'         => date('c'),
        ]]);
        $this->assertSame('por_rendir', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-mov-88')->get()->getRowArray()['estado']);
        $this->assertSame(0, model(RendicionModel::class)->where('origen', 'tarjeta')->countAllResults());

        $trazador->incorporar((int) $empresa['id'], (int) $deLuisTarjeta['id'], [[
            'id'           => 90,
            'amount'       => 1000,
            'status'       => 'PAID',
            'type'         => 'PURCHASE',
            'typeMovement' => 'WITHDRAWAL',
            'comment'      => 'Taxi',
            'currencyCode' => 'CLP',
            'date'         => date('c'),
        ]]);
        $this->assertSame('por_rendir', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-mov-90')->get()->getRowArray()['estado']);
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
        $this->apiValidada((int) $ana['id']);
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
            'medio'        => 'global',
            'detalle'      => '',
            'turno_orden'  => 0,
            'creada'       => $ahora,
            'resuelta'     => $ahora,
        ], true);
        $anio = (int) date('Y');
        $mes = (int) date('n');
        $lista = $this->get('fondos/nomina?anio=' . $anio . '&mes=' . $mes);
        $lista->assertOK();
        $lista->assertSee('Crear nómina Global');
        $lista->assertSee('111');
        $lista->assertSee('Para la cuenta principal');

        $seguridad = service('security');
        $this->post('fondos/nomina/global', [
            'anio' => (string) $anio,
            'mes'  => (string) $mes,
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Nómina Global creada. El total se carga en la cuenta principal y de ahí pasa a cada billetera.');
        $this->assertSame('aceptada', model(SolicitudModel::class)->find($solicitudId)['estado']);
        $creada = db_connect()->table('nominas')->where('medio', 'global')->get()->getRowArray();
        $pagina = $this->get('fondos/nomina?anio=' . $anio . '&mes=' . $mes);
        $pagina->assertSee('Consultar billeteras');
        $pagina->assertSee('Pendiente');
        $pagina->assertSee('Por cargar en Global66');
        $pagina->assertDontSee('Descargar archivo');

        $seguridad = service('security');
        $this->post('parametros/medios', [
            'proveedor' => 'global66',
            'secreto'   => 'clave-global',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Conexión de Global66 guardada.');
        $medio = model(MedioModel::class)->where('proveedor', 'global66')->first();
        $this->assertNotSame('', (new \App\Libraries\MediosConexion())->tokenConsulta($medio));
        $this->assertNotSame('', trim((string) $medio['api_validada']));
        $aviso = $this->withBodyFormat('json')
            ->withHeaders(['x-api-key' => 'clave-global'])
            ->post('webhooks/global66/' . $medio['clave'], [
                'event' => 'WALLET - Founding status',
                'data'  => ['transactionId' => 555, 'customerId' => '2000000584'],
            ]);
        $aviso->assertOK();
        $this->assertSame(0, db_connect()->table('movimientos_medio')->countAllResults());
        $seguridad = service('security');
        $this->post('fondos/nomina/' . $creada['id'] . '/consultar', [
            'anio' => (string) $anio,
            'mes'  => (string) $mes,
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Quedaron 0 de 1 en las billeteras.');

        $deposito = [[
            'id'           => 555,
            'trackId'      => 'TRK-99',
            'amount'       => 15000,
            'status'       => 'PAID',
            'type'         => 'PAY_IN',
            'typeMovement' => 'DEPOSIT',
            'currencyCode' => 'CLP',
            'date'         => date('c'),
        ]];
        $validar = (new NominaFondos())->validar((int) $empresa['id'], (int) $creada['id'], ['111' => $deposito]);
        $this->assertSame(1, $validar['validadas']);
        $solicitud = model(SolicitudModel::class)->find($solicitudId);
        $this->assertSame('entregada', $solicitud['estado']);
        $fondo = model(FondoModel::class)->where('solicitud_id', $solicitudId)->first();
        $this->assertSame('abierto', $fondo['estado']);
        $this->assertSame(1, (int) $fondo['en_cuenta']);
        $this->assertSame('TRK-99', (string) $fondo['track_id']);
        $this->assertEquals(15000, $fondo['saldo']);
        $this->assertSame(0, model(FondoModel::class)->where('origen', 'tarjeta')->countAllResults());

        $tarjeta = model(TarjetaModel::class)->where('billetera', '111')->first();
        (new TrazadorMedios())->incorporar((int) $empresa['id'], (int) $tarjeta['id'], array_merge($deposito, [[
            'id'           => 88,
            'amount'       => 4000,
            'status'       => 'PAID',
            'type'         => 'PURCHASE',
            'typeMovement' => 'WITHDRAWAL',
            'comment'      => 'Almuerzo',
            'currencyCode' => 'CLP',
            'date'         => date('c'),
        ]]));
        $movimiento = db_connect()->table('movimientos_medio')->where('externo_id', 'g66-mov-88')->get()->getRowArray();
        $this->assertSame('por_rendir', $movimiento['estado']);
        (new TrazadorMedios())->incorporar((int) $empresa['id'], (int) $tarjeta['id'], [[
            'id'           => 92,
            'amount'       => 36000,
            'status'       => 'PAID',
            'type'         => 'BALANCE_TRANSFER',
            'typeMovement' => 'WITHDRAWAL',
            'category'     => 'P2P',
            'comment'      => 'Traspaso a la principal',
            'currencyCode' => 'CLP',
            'date'         => date('c'),
        ]]);
        $this->assertSame('trazado', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-mov-92')->get()->getRowArray()['estado']);
        $this->assertSame('en_cuenta', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-mov-555')->get()->getRowArray()['estado']);
        $this->assertSame(0, model(RendicionModel::class)->where('fondo_id', $fondo['id'])->countAllResults());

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

        (new TrazadorMedios())->incorporar((int) $empresa['id'], (int) $tarjeta['id'], [[
            'id'           => 91,
            'amount'       => 20000,
            'status'       => 'PAID',
            'type'         => 'PURCHASE',
            'typeMovement' => 'WITHDRAWAL',
            'comment'      => 'Demasiado',
            'currencyCode' => 'CLP',
            'date'         => date('c'),
        ]]);
        $exceso = db_connect()->table('movimientos_medio')->where('externo_id', 'g66-mov-91')->get()->getRowArray();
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

    public function testLaTarjetaValidadaDejaEntregarPorTdGlobal(): void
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
        model(UsuarioModel::class)->update($ana['id'], ['rinde' => 1]);
        $ana = model(UsuarioModel::class)->find($ana['id']);
        model(EmpresaModel::class)->update($ana['empresa_id'], ['monto_maximo_rendicion' => 20000]);
        $empresa = model(EmpresaModel::class)->find($ana['empresa_id']);
        $pedido = (new SolicitudServicio())->pedir($ana, $empresa, 'Fondo de diciembre', '15000', 0, 'Caja de la TD Global');
        $this->assertTrue($pedido['ok'], implode(' ', $pedido['errores']));
        $this->assertSame('aceptada', $pedido['solicitud']['estado']);

        $seguridad = service('security');
        $sinTarjeta = $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/medio', [
            'medio' => 'global',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $sinTarjeta->assertSessionHas('errores', ['La tarjeta TD Global de esta persona no está validada. Se valida al asignarla en Usuarios.']);
        $ficha = $this->withSession(['usuario_id' => $ana['id']])->get('fondos/' . $pedido['solicitud']['id']);
        $ficha->assertSee('La TD Global queda disponible cuando la tarjeta de esta persona está validada en Usuarios.');

        $seguridad = service('security');
        $sinApi = $this->withSession(['usuario_id' => $ana['id']])->post('personas/' . $ana['id'], [
            'id_fiscal'        => '12.345.678-5',
            'global_cliente'   => '2000000584',
            'global_billetera' => '111',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $sinApi->assertSessionHas('errores', ['Primero valida la API de Global66 en Integraciones.']);
        $this->assertSame(0, model(TarjetaModel::class)->where('emisor', 'global66')->countAllResults());

        $this->apiConMovimiento((int) $ana['id']);
        $this->assertSame((int) $empresa['id'], session('global_api'));
        $seguridad = service('security');
        $ajena = $this->withSession(['usuario_id' => $ana['id']])->post('personas/' . $ana['id'], [
            'id_fiscal'        => '12.345.678-5',
            'global_cliente'   => '2000000584',
            'global_billetera' => '999',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $ajena->assertSessionHas('errores', ['Global66 no encontró la billetera 999. Tiene que ser el walletId de las cuentas de la empresa.']);
        $this->assertSame(0, model(TarjetaModel::class)->where('emisor', 'global66')->countAllResults());

        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('personas/' . $ana['id'], [
            'id_fiscal'        => '12.345.678-5',
            'global_cliente'   => '2000000584',
            'global_billetera' => '111',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Datos de la persona guardados.');
        $tarjeta = model(TarjetaModel::class)->where('billetera', '111')->first();
        $this->assertSame(1, (int) $tarjeta['validada']);
        $usuarios = $this->withSession(['usuario_id' => $ana['id']])->get('personas');
        $usuarios->assertSee('La API de Global66 está validada.');
        $usuarios->assertSee('validada');

        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/medio', [
            'medio' => 'global',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Modalidad elegida. Falta ratificar la entrega.');
        $lista = $this->withSession(['usuario_id' => $ana['id']])->get('fondos/' . $pedido['solicitud']['id']);
        $lista->assertSee('La tarjeta TD Global de esta persona está validada.');
        $this->assertSame('aceptada', model(SolicitudModel::class)->find($pedido['solicitud']['id'])['estado']);

        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/ratificar', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Entrega ratificada. La API confirmó el abono en la TD Global.');
        $fondo = model(FondoModel::class)->where('solicitud_id', $pedido['solicitud']['id'])->first();
        $this->assertSame('global', $fondo['medio']);
        $this->assertSame(1, (int) $fondo['en_cuenta']);
        $this->assertSame('TRK-API', (string) $fondo['track_id']);
        $this->assertSame('entregada', model(SolicitudModel::class)->find($pedido['solicitud']['id'])['estado']);
        $this->assertSame('en_cuenta', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-mov-34567687')->get()->getRowArray()['estado']);
    }

    public function testConsultarLaBilleteraVuelveAPreguntarPorElAbono(): void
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
        model(EmpresaModel::class)->update($ana['empresa_id'], ['monto_maximo_rendicion' => 20000]);
        $empresa = model(EmpresaModel::class)->find($ana['empresa_id']);
        $alta = (new PersonaServicio())->crear($empresa, [
            'nombre'          => 'Luis Soto',
            'email'           => 'luis@acme.test',
            'password'        => 'clave-segura',
            'acepta_politica' => '1',
            'id_fiscal'       => '11.111.111-1',
        ]);
        $this->assertTrue($alta['ok'], implode(' ', $alta['errores']));
        $luis = model(UsuarioModel::class)->porEmail('luis@acme.test');
        $pedido = (new SolicitudServicio())->pedir($ana, $empresa, 'Fondo de diciembre', '15000', 0, 'Caja de la TD Global', (int) $luis['id']);
        $this->assertTrue($pedido['ok'], implode(' ', $pedido['errores']));
        $this->apiValidada((int) $ana['id']);
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('personas/' . $luis['id'], [
            'id_fiscal'        => '11.111.111-1',
            'activo'           => '1',
            'global_cliente'   => '2000000584',
            'global_billetera' => '111',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Datos de la persona guardados.');
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/medio', [
            'medio' => 'global',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $rutas = [];
        \Config\Services::injectMock('global66', new Global66Cuenta(static function (string $metodo, string $ruta, ?string $cuerpo, ?string $token) use (&$rutas): array {
            unset($metodo, $cuerpo, $token);
            $rutas[] = $ruta;
            if (str_starts_with($ruta, '/b2b/movements/')) {
                return ['codigo' => 200, 'json' => ['movements' => [], 'totalPages' => 1]];
            }

            return ['codigo' => 404, 'json' => null];
        }));
        $seguridad = service('security');
        $ratificada = $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/ratificar', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $vigente = model(SolicitudModel::class)->find($pedido['solicitud']['id']);
        $diaPedido = gmdate('d/m/Y', strtotime((string) $vigente['creada']));
        $diaEntrega = gmdate('d/m/Y', strtotime((string) $vigente['entregada']));
        $detalle = 'Consulté la billetera 111 entre el ' . $diaPedido . ' y el ' . $diaEntrega . '. Tiene que ser un abono pagado o aceptado de CLP 15.000. Global66 no trajo abonos en ese período.';
        $ratificada->assertSessionHas('ok', 'Entrega ratificada por TD Global. ' . $detalle);
        $desde = gmdate('Y-m-d', strtotime((string) $vigente['creada']));
        $hasta = gmdate('Y-m-d', strtotime((string) $vigente['entregada']));
        $conFechas = false;
        foreach ($rutas as $ruta) {
            if (str_contains($ruta, 'dateFrom=' . $desde) && str_contains($ruta, 'dateTo=' . $hasta)) {
                $conFechas = true;
            }
        }
        $this->assertTrue($conFechas);
        $fondo = model(FondoModel::class)->where('solicitud_id', $pedido['solicitud']['id'])->first();
        $this->assertSame(0, (int) $fondo['en_cuenta']);

        $ficha = $this->withSession(['usuario_id' => $ana['id']])->get('fondos/' . $pedido['solicitud']['id']);
        $ficha->assertSee('Consultar billetera');
        $ficha->assertSee('Abono pendiente');
        $lista = $this->withSession(['usuario_id' => $ana['id']])->get('fondos');
        $lista->assertSee('Consultar billetera');

        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/consultar', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', $detalle);
        $this->assertSame(0, (int) model(FondoModel::class)->find($fondo['id'])['en_cuenta']);

        \Config\Services::injectMock('global66', new Global66Cuenta(static function (string $metodo, string $ruta, ?string $cuerpo, ?string $token): array {
            unset($metodo, $cuerpo, $token);
            if (str_starts_with($ruta, '/b2b/movements/')) {
                return ['codigo' => 500, 'json' => null];
            }

            return ['codigo' => 404, 'json' => null];
        }));
        $seguridad = service('security');
        $fallo = $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/consultar', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $fallo->assertSessionHas('errores', ['Global66 no entregó los movimientos de la cuenta.']);
        $this->assertSame(0, (int) model(FondoModel::class)->find($fondo['id'])['en_cuenta']);

        \Config\Services::injectMock('global66', new Global66Cuenta(static function (string $metodo, string $ruta, ?string $cuerpo, ?string $token): array {
            unset($metodo, $cuerpo);
            if ($ruta === '/b2b/auth') {
                return ['codigo' => 200, 'json' => ['token' => 'tok-nuevo']];
            }
            if ($ruta === '/b2b/accounts') {
                return ['codigo' => 200, 'json' => ['accounts' => [['walletId' => 164926, 'currency' => 'CLP']]]];
            }
            if (str_starts_with($ruta, '/b2b/movements/')) {
                if ($token !== 'tok-nuevo') {
                    return ['codigo' => 401, 'json' => ['message' => 'Unauthorized']];
                }

                return ['codigo' => 200, 'json' => [
                    'movements'  => [[
                        'id'           => 34567687,
                        'trackId'      => 'TRK-API',
                        'amount'       => 15000,
                        'status'       => 'PAID',
                        'type'         => 'PAY_IN',
                        'typeMovement' => 'DEPOSIT',
                        'currencyCode' => 'CLP',
                        'date'         => date('c'),
                    ]],
                    'totalPages' => 1,
                ]];
            }

            return ['codigo' => 404, 'json' => null];
        }));
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/consultar', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'La API confirmó el abono en la TD Global.');
        $fondo = model(FondoModel::class)->find($fondo['id']);
        $this->assertSame(1, (int) $fondo['en_cuenta']);
        $this->assertSame('TRK-API', (string) $fondo['track_id']);
        $medio = model(MedioModel::class)->where('proveedor', 'global66')->where('empresa_id', $ana['empresa_id'])->first();
        $this->assertSame('tok-nuevo', (new \App\Libraries\MediosConexion())->tokenConsulta($medio));
        $confirmada = $this->withSession(['usuario_id' => $ana['id']])->get('fondos/' . $pedido['solicitud']['id']);
        $confirmada->assertSee('✓');
        $confirmada->assertDontSee('Consultar billetera');
    }

    public function testElAbonoAceptadoEnLaCuentaPrincipalConfirmaLaBilletera(): void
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
        model(EmpresaModel::class)->update($ana['empresa_id'], ['monto_maximo_rendicion' => 20000]);
        $empresa = model(EmpresaModel::class)->find($ana['empresa_id']);
        $alta = (new PersonaServicio())->crear($empresa, [
            'nombre'          => 'Luis Soto',
            'email'           => 'luis@acme.test',
            'password'        => 'clave-segura',
            'acepta_politica' => '1',
            'id_fiscal'       => '11.111.111-1',
        ]);
        $this->assertTrue($alta['ok'], implode(' ', $alta['errores']));
        $luis = model(UsuarioModel::class)->porEmail('luis@acme.test');
        $pedido = (new SolicitudServicio())->pedir($ana, $empresa, 'Fondo de diciembre', '15000', 0, 'Caja de la TD Global', (int) $luis['id']);
        $this->assertTrue($pedido['ok'], implode(' ', $pedido['errores']));
        $this->apiValidada((int) $ana['id']);
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('personas/' . $luis['id'], [
            'id_fiscal'        => '11.111.111-1',
            'activo'           => '1',
            'global_cliente'   => '2000000584',
            'global_billetera' => '111',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Datos de la persona guardados.');
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/medio', [
            'medio' => 'global',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $deposito = [
            'id'           => 14055549,
            'amount'       => 15000,
            'status'       => 'ACCEPTED_BY_INITIATOR',
            'type'         => 'OTHER_RECEIVED',
            'typeMovement' => 'DEPOSIT',
            'category'     => 'P2P',
            'currencyCode' => 'CLP',
            'date'         => date('c'),
        ];
        $salida = $deposito;
        $salida['type'] = 'OTHER_SENT';
        $salida['typeMovement'] = 'WITHDRAWAL';
        $saldo = 0.0;
        \Config\Services::injectMock('global66', new Global66Cuenta(static function (string $metodo, string $ruta, ?string $cuerpo, ?string $token) use (&$saldo, $deposito, $salida): array {
            unset($metodo, $cuerpo, $token);
            if ($ruta === '/b2b/accounts') {
                return ['codigo' => 200, 'json' => ['accounts' => [
                    ['walletId' => 111, 'currency' => 'CLP', 'isPrincipal' => false, 'balance' => $saldo],
                    ['walletId' => 2257449, 'currency' => 'CLP', 'isPrincipal' => true, 'balance' => 74430],
                ]]];
            }
            if (str_starts_with($ruta, '/b2b/movements/111')) {
                return ['codigo' => 200, 'json' => ['movements' => [], 'totalPages' => 1]];
            }
            if (str_starts_with($ruta, '/b2b/movements/2257449')) {
                return ['codigo' => 200, 'json' => ['movements' => [$deposito, $salida], 'totalPages' => 1]];
            }

            return ['codigo' => 404, 'json' => null];
        }));
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/ratificar', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $fondo = model(FondoModel::class)->where('solicitud_id', $pedido['solicitud']['id'])->first();
        $this->assertSame(0, (int) $fondo['en_cuenta']);
        $vigente = model(SolicitudModel::class)->find($pedido['solicitud']['id']);
        $diaPedido = gmdate('d/m/Y', strtotime((string) $vigente['creada']));
        $diaEntrega = gmdate('d/m/Y', strtotime((string) $vigente['entregada']));
        $seguridad = service('security');
        $corto = $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/consultar', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $corto->assertSessionHas('ok', 'Consulté la billetera 111 entre el ' . $diaPedido . ' y el ' . $diaEntrega . '. Tiene que ser un abono pagado o aceptado de CLP 15.000. Global66 no trajo abonos en ese período. En la cuenta principal 2257449 está ese abono, y el saldo de la billetera es CLP 0.');
        $this->assertSame(0, (int) model(FondoModel::class)->find($fondo['id'])['en_cuenta']);

        $saldo = 15000.0;
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/consultar', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'La API confirmó el abono en la TD Global.');
        $fondo = model(FondoModel::class)->find($fondo['id']);
        $this->assertSame(1, (int) $fondo['en_cuenta']);
        $this->assertSame('14055549', (string) $fondo['track_id']);
    }

    public function testElCargoDeLaTarjetaEntraAlFondoYElTraspasoNo(): void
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
        model(EmpresaModel::class)->update($ana['empresa_id'], ['monto_maximo_rendicion' => 20000]);
        $empresa = model(EmpresaModel::class)->find($ana['empresa_id']);
        $alta = (new PersonaServicio())->crear($empresa, [
            'nombre'          => 'Luis Soto',
            'email'           => 'luis@acme.test',
            'password'        => 'clave-segura',
            'acepta_politica' => '1',
            'id_fiscal'       => '11.111.111-1',
        ]);
        $this->assertTrue($alta['ok'], implode(' ', $alta['errores']));
        $luis = model(UsuarioModel::class)->porEmail('luis@acme.test');
        $pedido = (new SolicitudServicio())->pedir($ana, $empresa, 'Fondo de diciembre', '15000', 0, 'Caja de la TD Global', (int) $luis['id']);
        $this->assertTrue($pedido['ok'], implode(' ', $pedido['errores']));
        $this->apiValidada((int) $ana['id']);
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('personas/' . $luis['id'], [
            'id_fiscal'        => '11.111.111-1',
            'activo'           => '1',
            'global_cliente'   => '2000000584',
            'global_billetera' => '111',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Datos de la persona guardados.');
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/medio', [
            'medio' => 'global',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        \Config\Services::injectMock('global66', new Global66Cuenta(static function (string $metodo, string $ruta, ?string $cuerpo, ?string $token): array {
            unset($metodo, $cuerpo, $token);
            if (str_starts_with($ruta, '/b2b/movements/')) {
                return ['codigo' => 200, 'json' => ['movements' => [
                    [
                        'id'           => 14055549,
                        'amount'       => 15000,
                        'status'       => 'PAID',
                        'type'         => 'BALANCE_TRANSFER',
                        'typeMovement' => 'DEPOSIT',
                        'category'     => 'P2P',
                        'currencyCode' => 'CLP',
                        'date'         => date('c'),
                    ],
                    [
                        'id'           => 88,
                        'amount'       => 4000,
                        'status'       => 'PAID',
                        'type'         => 'PURCHASE',
                        'typeMovement' => 'WITHDRAWAL',
                        'comment'      => 'Almuerzo',
                        'currencyCode' => 'CLP',
                        'date'         => date('c'),
                    ],
                    [
                        'id'           => 92,
                        'amount'       => 36000,
                        'status'       => 'PAID',
                        'type'         => 'BALANCE_TRANSFER',
                        'typeMovement' => 'WITHDRAWAL',
                        'category'     => 'P2P',
                        'comment'      => 'Traspaso a la principal',
                        'currencyCode' => 'CLP',
                        'date'         => date('c'),
                    ],
                ], 'totalPages' => 1]];
            }

            return ['codigo' => 404, 'json' => null];
        }));
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/ratificar', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Entrega ratificada. La API confirmó el abono en la TD Global.');
        $fondo = model(FondoModel::class)->where('solicitud_id', $pedido['solicitud']['id'])->first();
        $this->assertSame(1, (int) $fondo['en_cuenta']);
        $this->assertSame('trazado', db_connect()->table('movimientos_medio')->where('externo_id', 'g66-mov-92')->get()->getRowArray()['estado']);
        $cargo = db_connect()->table('movimientos_medio')->where('externo_id', 'g66-mov-88')->get()->getRowArray();
        $this->assertSame('por_rendir', $cargo['estado']);

        $pagina = $this->withSession(['usuario_id' => $ana['id']])->get('fondos/' . $pedido['solicitud']['id']);
        $pagina->assertSee('Traer movimientos');
        $pagina->assertSee('Almuerzo');
        $pagina->assertSee('Asociar al fondo');
        $pagina->assertDontSee('Traspaso a la principal');

        $categoria = model(CategoriaModel::class)->where('empresa_id', $ana['empresa_id'])->where('activa', 1)->first();
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/movimientos/' . $cargo['id'] . '/rendir', [
            'categoria_id' => (string) $categoria['id'],
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'El cargo quedó como gasto de este fondo.');
        $this->assertSame('en_rendicion', db_connect()->table('movimientos_medio')->where('id', $cargo['id'])->get()->getRowArray()['estado']);
        $this->assertEquals(11000, model(FondoModel::class)->find($fondo['id'])['saldo']);
        $gasto = model(\App\Models\GastoModel::class)->where('usuario_id', $luis['id'])->first();
        $this->assertSame('Almuerzo', $gasto['concepto']);
        $this->assertSame('en_rendicion', $gasto['estado']);
    }

    protected function tearDown(): void
    {
        \Config\Services::resetSingle('global66');
        parent::tearDown();
    }

    private function apiValidada(int $usuarioId): void
    {
        $this->conectarApi($usuarioId, static function (string $metodo, string $ruta, ?string $cuerpo, ?string $token): array {
            unset($metodo, $cuerpo, $token);
            if ($ruta === '/b2b/auth') {
                return ['codigo' => 200, 'json' => ['token' => 'tok-sesion']];
            }
            if ($ruta === '/b2b/accounts') {
                return ['codigo' => 200, 'json' => ['accounts' => [['walletId' => 164926, 'currency' => 'CLP']]]];
            }
            if (str_starts_with($ruta, '/b2b/movements/')) {
                return ['codigo' => 200, 'json' => ['movements' => [], 'totalPages' => 1]];
            }

            return ['codigo' => 404, 'json' => null];
        });
    }

    private function apiConMovimiento(int $usuarioId): void
    {
        $this->conectarApi($usuarioId, static function (string $metodo, string $ruta, ?string $cuerpo, ?string $token): array {
            unset($metodo, $cuerpo, $token);
            if ($ruta === '/b2b/auth') {
                return ['codigo' => 200, 'json' => ['token' => 'tok-sesion']];
            }
            if ($ruta === '/b2b/accounts') {
                return ['codigo' => 200, 'json' => ['accounts' => [['walletId' => 164926, 'currency' => 'CLP']]]];
            }
            if (preg_match('#^/b2b/movements/999#', $ruta) === 1) {
                return ['codigo' => 404, 'json' => null];
            }
            if (str_starts_with($ruta, '/b2b/movements/')) {
                return ['codigo' => 200, 'json' => [
                    'movements'  => [[
                        'id'           => 34567687,
                        'trackId'      => 'TRK-API',
                        'amount'       => 15000,
                        'status'       => 'PAID',
                        'type'         => 'PAY_IN',
                        'typeMovement' => 'DEPOSIT',
                        'currencyCode' => 'CLP',
                        'date'         => date('c'),
                    ]],
                    'totalPages' => 1,
                ]];
            }

            return ['codigo' => 404, 'json' => null];
        });
    }

    /**
     * @param callable(string, string, ?string, ?string): array{codigo: int, json: ?array} $transporte
     */
    private function conectarApi(int $usuarioId, callable $transporte): void
    {
        \Config\Services::injectMock('global66', new Global66Cuenta($transporte));
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $usuarioId])->post('parametros/medios', [
            'proveedor'     => 'global66',
            'secreto'       => 'clave-global',
            'credencial'    => 'Nomina',
            'client_id'     => 'cliente-publico',
            'client_secret' => 'secreto-publico',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Conexión de Global66 guardada.');
        $medio = model(MedioModel::class)->where('proveedor', 'global66')->where('empresa_id', model(UsuarioModel::class)->find($usuarioId)['empresa_id'])->first();
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $usuarioId])->post('parametros/medios/' . $medio['id'] . '/probar', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'La API de Global66 quedó validada para esta empresa. Cuentas: CLP 164926.');
    }
}
