<?php

declare(strict_types=1);

use App\Libraries\PersonaServicio;
use App\Libraries\Planes;
use App\Libraries\SolicitudServicio;
use App\Models\AceptadorModel;
use App\Models\GastoModel;
use App\Models\CategoriaModel;
use App\Models\EmpresaModel;
use App\Models\FondoModel;
use App\Models\RendicionModel;
use App\Models\SolicitudModel;
use App\Models\UsuarioModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class FondosTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate   = true;
    protected $namespace = 'App';
    protected $refresh   = true;

    public function testSinFlujoAceptaElAdministrador(): void
    {
        [$ana, $empresa] = $this->empresa();
        $luis = $this->rendidor((int) $empresa['id']);
        model(EmpresaModel::class)->update($empresa['id'], ['detener_tipo' => 0]);
        $empresa = model(EmpresaModel::class)->find($empresa['id']);
        $categoria = model(CategoriaModel::class)->where('nombre', 'Alimentación')->first();
        $servicio = new SolicitudServicio();
        $pedido = $servicio->pedir($luis, $empresa, 'Viaje corto', '8000', (int) $categoria['id'], 'Pasajes y comida del viaje corto');

        $this->assertTrue($pedido['ok'], implode(' ', $pedido['errores']));
        $this->assertSame('en_aceptacion', $pedido['solicitud']['estado']);
        $this->assertSame((int) $ana['id'], (int) $pedido['solicitud']['turno_usuario_id']);
        $this->assertFalse($servicio->aceptar($pedido['solicitud'], $luis)['ok']);
        $aceptada = $servicio->aceptar($pedido['solicitud'], $ana);
        $this->assertSame('aceptada', $aceptada['solicitud']['estado']);
        $this->assertSame(0, model(FondoModel::class)->countAllResults());
    }

    public function testElMontoYElGastoDetienenLaSolicitud(): void
    {
        [$ana, $empresa] = $this->empresa();
        model(EmpresaModel::class)->update($empresa['id'], ['monto_maximo_rendicion' => 10000]);
        $empresa = model(EmpresaModel::class)->find($empresa['id']);
        $categoria = model(CategoriaModel::class)->where('nombre', 'Alimentación')->first();
        $servicio = new SolicitudServicio();

        $sobre = $servicio->pedir($ana, $empresa, 'Viaje largo', '25000', 0, 'Viaje que supera el tope de la rendición');
        $this->assertSame('en_aprobacion', $sobre['solicitud']['estado']);
        $this->assertSame(0, (int) $sobre['solicitud']['categoria_id']);

        db_connect()->table('gastos_aceptados')->where('categoria_id', $categoria['id'])->delete();
        $libre = $servicio->pedir($ana, $empresa, 'Sin gasto', '3000', 0, 'Fondo para varios gastos del mes');
        $this->assertTrue($libre['ok'], implode(' ', $libre['errores']));
        $this->assertNotSame('detenida', $libre['solicitud']['estado']);

        $ajena = $servicio->pedir($ana, $empresa, 'Otra cosa', '3000', (int) $categoria['id'], 'Un solo almuerzo');
        $this->assertSame('detenida', $ajena['solicitud']['estado']);
        $this->assertSame('Ese gasto no está permitido para esta persona.', $ajena['solicitud']['detalle']);
    }

    public function testElFlujoAceptaYTesoreriaEntregaElFondo(): void
    {
        [$ana, $empresa] = $this->empresa();
        $luis = $this->rendidor((int) $empresa['id']);
        model(AceptadorModel::class)->insert(['empresa_id' => $empresa['id'], 'usuario_id' => $ana['id'], 'orden' => 1]);
        model(AceptadorModel::class)->insert(['empresa_id' => $empresa['id'], 'usuario_id' => $luis['id'], 'orden' => 2]);
        $categoria = model(CategoriaModel::class)->where('nombre', 'Transporte')->first();
        $servicio = new SolicitudServicio();
        $pedido = $servicio->pedir($ana, $empresa, 'Pasajes', '12000', (int) $categoria['id'], 'Pasajes de ida y vuelta');

        $this->assertSame('en_aceptacion', $pedido['solicitud']['estado']);
        $this->assertSame((int) $ana['id'], (int) $pedido['solicitud']['turno_usuario_id']);
        $ajeno = $servicio->aceptar($pedido['solicitud'], $luis);
        $this->assertFalse($ajeno['ok']);

        $primera = $servicio->aceptar($pedido['solicitud'], $ana);
        $this->assertSame('en_aceptacion', $primera['solicitud']['estado']);
        $this->assertSame((int) $luis['id'], (int) $primera['solicitud']['turno_usuario_id']);
        $segunda = $servicio->aceptar($primera['solicitud'], $luis);
        $this->assertSame('aceptada', $segunda['solicitud']['estado']);
        $this->assertFalse($servicio->entregar($segunda['solicitud'], $luis)['ok']);

        $entrega = $servicio->entregar($segunda['solicitud'], $ana);
        $this->assertSame('entregada', $entrega['solicitud']['estado']);
        $fondo = model(FondoModel::class)->where('solicitud_id', $entrega['solicitud']['id'])->first();
        $this->assertSame(12000.0, (float) $fondo['saldo']);
        $this->assertSame(12000.0, (float) $fondo['monto']);
        $this->assertSame('abierto', $fondo['estado']);

        $this->assertFalse($servicio->deshacerEntrega($entrega['solicitud'], $luis)['ok']);
        $deshecha = $servicio->deshacerEntrega($entrega['solicitud'], $ana);
        $this->assertTrue($deshecha['ok'], implode(' ', $deshecha['errores']));
        $this->assertSame('aceptada', $deshecha['solicitud']['estado']);
        $this->assertNull($deshecha['solicitud']['entregada']);
        $this->assertSame(0, model(FondoModel::class)->where('solicitud_id', $entrega['solicitud']['id'])->countAllResults());

        $otra = $servicio->entregar($deshecha['solicitud'], $ana);
        $fondo = model(FondoModel::class)->where('solicitud_id', $otra['solicitud']['id'])->first();
        model(RendicionModel::class)->insert([
            'empresa_id' => $empresa['id'],
            'usuario_id' => $ana['id'],
            'titulo'     => 'Con el fondo',
            'nota'       => '',
            'estado'     => 'abierta',
            'creada'     => date('Y-m-d H:i:s'),
            'fondo_id'   => $fondo['id'],
        ]);
        $ocupada = $servicio->deshacerEntrega($otra['solicitud'], $ana);
        $this->assertFalse($ocupada['ok']);
        $this->assertSame('entregada', model(SolicitudModel::class)->find($otra['solicitud']['id'])['estado']);
    }

    public function testLaPantallaMuestraElPedido(): void
    {
        [$ana] = $this->empresa();
        $pagina = $this->withSession(['usuario_id' => $ana['id']])->get('fondos');
        $pagina->assertOK();
        $pagina->assertSee('Pedir fondo');
        $pagina->assertSee('Crear fondo');
        $pagina->assertSee('Mis fondos');
        $pagina->assertSee('Fondos autorizados');
        $pagina->assertSee('Nómina');

        $seguridad = service('security');
        $categoria = model(CategoriaModel::class)->where('nombre', 'Alimentación')->first();
        $formulario = $this->withSession(['usuario_id' => $ana['id']])->get('fondos/nueva');
        $formulario->assertOK();
        $formulario->assertSee('Descripción larga');
        $formulario->assertSee('La rendición es de un solo ítem');

        $envio = $this->withSession(['usuario_id' => $ana['id']])->post('fondos', [
            'motivo'                       => 'Almuerzo de trabajo',
            'descripcion'                  => 'Almuerzos con clientes durante la semana',
            'monto'                        => '4500',
            $seguridad->getTokenName()     => $seguridad->getHash(),
        ]);
        $envio->assertRedirect();
        $guardada = model(SolicitudModel::class)->first();
        $this->assertSame('en_aceptacion', $guardada['estado']);
        $this->assertSame((int) $ana['id'], (int) $guardada['turno_usuario_id']);
        $this->assertSame(0, (int) $guardada['categoria_id']);
        $this->assertSame('Almuerzos con clientes durante la semana', $guardada['descripcion']);
        $ficha = $this->withSession(['usuario_id' => $ana['id']])->get('fondos/' . $guardada['id']);
        $ficha->assertSee('Descripción');
        $ficha->assertSee('Almuerzos con clientes durante la semana');
        $this->assertStringNotContainsString('<dt>Gasto</dt>', $ficha->getBody());

        $seguridad = service('security');
        $largo = $this->withSession(['usuario_id' => $ana['id']])->post('fondos', [
            'motivo'      => 'Texto largo',
            'descripcion' => str_repeat('a', 101),
            'monto'       => '1000',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $largo->assertSessionHas('errores', ['La descripción admite hasta 100 caracteres.']);

        $seguridad = service('security');
        $unico = $this->withSession(['usuario_id' => $ana['id']])->post('fondos', [
            'motivo'       => 'Un almuerzo',
            'descripcion'  => 'Almuerzo con el cliente',
            'monto'        => '4500',
            'categoria_id' => (string) $categoria['id'],
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $unico->assertRedirect();
        $conGasto = model(SolicitudModel::class)->where('motivo', 'Un almuerzo')->first();
        $this->assertSame((int) $categoria['id'], (int) $conGasto['categoria_id']);
        $verGasto = $this->withSession(['usuario_id' => $ana['id']])->get('fondos/' . $conGasto['id']);
        $verGasto->assertSee('Gasto');
        $verGasto->assertSee('Alimentación');
    }

    public function testElMenuSeparaLoDelUsuarioDeLoDelAdministrador(): void
    {
        [$ana, $empresa] = $this->empresa();
        $luis = $this->rendidor((int) $empresa['id']);

        $admin = $this->withSession(['usuario_id' => $ana['id']])->get('panel');
        $admin->assertOK();
        $cuerpo = html_entity_decode($admin->getBody());
        $this->assertStringContainsString('class="menu-admin"', $cuerpo);
        $this->assertStringContainsString('>Administración</summary>', $cuerpo);
        $this->assertStringContainsString('Parámetros', $cuerpo);
        $this->assertStringContainsString('<h2>Operación</h2>', $cuerpo);
        $this->assertStringContainsString('<h2>Administración</h2>', $cuerpo);

        $usuario = $this->withSession(['usuario_id' => $luis['id']])->get('panel');
        $usuario->assertOK();
        $cuerpo = html_entity_decode($usuario->getBody());
        $this->assertStringNotContainsString('class="menu-admin"', $cuerpo);
        $this->assertStringNotContainsString('Parámetros', $cuerpo);
        $this->assertStringContainsString('<h2>Mi trabajo</h2>', $cuerpo);
    }

    public function testElTesoreroCierraLaNominaSinOcuparCupoNiAdministrar(): void
    {
        [$ana, $empresa] = $this->empresa();
        $luis = $this->rendidor((int) $empresa['id']);
        $alta = (new PersonaServicio())->crear($empresa, [
            'nombre'   => 'Nora Díaz',
            'email'    => 'nora@acme.test',
            'password' => 'clave-segura',
            'rol'      => 'tesorero',
        ]);
        $this->assertTrue($alta['ok'], implode(' ', $alta['errores']));
        $nora = model(UsuarioModel::class)->find($alta['id']);
        $this->assertSame('tesorero', $nora['rol']);
        $this->assertSame(0, (int) $nora['rinde']);
        $this->assertSame(2, Planes::rendidores((int) $empresa['id']));

        model(EmpresaModel::class)->update($empresa['id'], ['detener_tipo' => 0]);
        $empresa = model(EmpresaModel::class)->find($empresa['id']);
        $categoria = model(CategoriaModel::class)->where('nombre', 'Alimentación')->first();
        $pedido = (new SolicitudServicio())->pedir($luis, $empresa, 'Caja de viaje', '9000', (int) $categoria['id'], 'Caja para el viaje');
        $this->assertTrue($pedido['ok'], implode(' ', $pedido['errores']));
        $aceptada = (new SolicitudServicio())->aceptar($pedido['solicitud'], $ana);
        $this->assertSame('aceptada', $aceptada['solicitud']['estado']);
        $this->assertFalse((new SolicitudServicio())->entregar($aceptada['solicitud'], $luis)['ok']);
        $entregada = (new SolicitudServicio())->entregar($aceptada['solicitud'], $nora);
        $this->assertTrue($entregada['ok'], implode(' ', $entregada['errores']));
        $this->assertSame('entregada', $entregada['solicitud']['estado']);

        $panel = $this->withSession(['usuario_id' => $nora['id']])->get('panel');
        $panel->assertOK();
        $cuerpo = html_entity_decode($panel->getBody());
        $this->assertStringContainsString('>Tesorería</summary>', $cuerpo);
        $this->assertStringContainsString('<h2>Tesorería</h2>', $cuerpo);
        $this->assertStringContainsString('<h2>Mi trabajo</h2>', $cuerpo);
        $this->assertStringNotContainsString('>Administración</summary>', $cuerpo);
        $this->assertStringNotContainsString('Parámetros', $cuerpo);

        $this->withSession(['usuario_id' => $nora['id']])->get('fondos/nomina')->assertOK();
        $this->withSession(['usuario_id' => $nora['id']])->get('fondos/pagos')->assertOK();
        $this->withSession(['usuario_id' => $nora['id']])->get('personas')->assertRedirectTo(site_url('panel'));
        $this->withSession(['usuario_id' => $nora['id']])->get('parametros')->assertRedirectTo(site_url('panel'));

        model(GastoModel::class)->insert([
            'empresa_id'   => (int) $empresa['id'],
            'usuario_id'   => (int) $luis['id'],
            'categoria_id' => (int) $categoria['id'],
            'concepto'     => 'Taxi ajeno',
            'proveedor'    => 'Uber',
            'fecha'        => '2026-11-01',
            'monto'        => 1000,
            'moneda'       => 'CLP',
            'estado'       => 'borrador',
            'creado'       => date('Y-m-d H:i:s'),
        ]);
        $gastos = $this->withSession(['usuario_id' => $nora['id']])->get('gastos');
        $gastos->assertOK();
        $this->assertStringNotContainsString('Taxi ajeno', $gastos->getBody());
    }

    public function testElAdministradorSinMarcaNoPideFondosNiGastos(): void
    {
        [$ana] = $this->empresa();
        model(UsuarioModel::class)->update($ana['id'], ['rinde' => 0]);

        foreach (['fondos' => 'Pedir fondo', 'gastos' => 'Nuevo gasto', 'panel' => 'Registrar un gasto'] as $ruta => $texto) {
            $pagina = $this->withSession(['usuario_id' => $ana['id']])->get($ruta);
            $pagina->assertOK();
            $this->assertStringNotContainsString($texto, $pagina->getBody(), $ruta);
        }
    }

    public function testQuienAceptaVeSuTurnoYElFlujoDeLaSolicitud(): void
    {
        [$ana, $empresa] = $this->empresa();
        $luis = $this->rendidor((int) $empresa['id']);
        model(AceptadorModel::class)->insert(['empresa_id' => $empresa['id'], 'usuario_id' => $luis['id'], 'orden' => 1]);
        $categoria = model(CategoriaModel::class)->where('nombre', 'Transporte')->first();
        $pedido = (new SolicitudServicio())->pedir($ana, $empresa, 'Pasajes a Temuco', '12000', (int) $categoria['id'], 'Pasajes de ida a Temuco');
        $this->assertSame('en_aceptacion', $pedido['solicitud']['estado']);

        $panel = $this->withSession(['usuario_id' => $luis['id']])->get('panel');
        $this->assertStringContainsString('Fondos por aceptar', html_entity_decode($panel->getBody()));

        $lista = $this->withSession(['usuario_id' => $luis['id']])->get('fondos');
        $lista->assertOK();
        $this->assertStringContainsString('Esperan tu aceptación', html_entity_decode($lista->getBody()));
        $this->assertStringContainsString('Pasajes a Temuco', html_entity_decode($lista->getBody()));

        $ficha = $this->withSession(['usuario_id' => $luis['id']])->get('fondos/' . $pedido['solicitud']['id']);
        $ficha->assertOK();
        $this->assertStringContainsString('Le toca decidir', html_entity_decode($ficha->getBody()));
        $this->assertStringContainsString('Tu decisión', html_entity_decode($ficha->getBody()));

        $deAna = $this->withSession(['usuario_id' => $ana['id']])->get('fondos/' . $pedido['solicitud']['id']);
        $this->assertStringNotContainsString('Tu decisión', html_entity_decode($deAna->getBody()));
        $this->assertStringContainsString('Le toca decidir', html_entity_decode($deAna->getBody()));
    }

    public function testElLimiteApruebaYLaExclusividadBloqueaLaEntrega(): void
    {
        [$ana, $empresa] = $this->empresa();
        $luis = $this->rendidor((int) $empresa['id']);
        model(EmpresaModel::class)->update($empresa['id'], ['monto_maximo_rendicion' => 10000]);
        $empresa = model(EmpresaModel::class)->find($empresa['id']);
        model(UsuarioModel::class)->update($luis['id'], [
            'entrega_exclusiva' => 1,
            'entrega_modo'      => 'mano',
        ]);

        $dentro = (new SolicitudServicio())->pedir($luis, $empresa, 'Dentro del límite', '4000', 0, 'Caja para la semana');
        $this->assertSame('aceptada', $dentro['solicitud']['estado']);

        $fuera = (new SolicitudServicio())->pedir($ana, $empresa, 'Sobre el límite', '15000', 0, 'Viaje que hay que aprobar', (int) $luis['id']);
        $this->assertTrue($fuera['ok'], implode(' ', $fuera['errores']));
        $this->assertSame('en_aprobacion', $fuera['solicitud']['estado']);
        $this->assertSame((int) $luis['id'], (int) $fuera['solicitud']['usuario_id']);

        $pagina = $this->withSession(['usuario_id' => $ana['id']])->get('fondos');
        $pagina->assertSee('En aprobación');
        $pagina->assertSee('Aprobar');
        $personas = $this->withSession(['usuario_id' => $ana['id']])->get('personas');
        $personas->assertSee('Exclusividad por razones gerenciales');
        $personas->assertSee('Abono TD Global');
        $personas->assertSee('Nómina bancaria');
        $personas->assertSee('Mano (caja chica)');

        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $fuera['solicitud']['id'] . '/aprobar', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Solicitud aceptada. Falta entregar el fondo.');

        $seguridad = service('security');
        $banco = $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $fuera['solicitud']['id'] . '/medio', [
            'medio' => 'banco',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $banco->assertSessionHas('errores', ['Esa modalidad está bloqueada para esta persona.']);

        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $fuera['solicitud']['id'] . '/medio', [
            'medio' => 'mano',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertRedirect();
        $elegida = model(SolicitudModel::class)->find($fuera['solicitud']['id']);
        $this->assertSame('aceptada', $elegida['estado']);
        $this->assertSame('mano', $elegida['medio']);
        $this->assertSame(0, model(FondoModel::class)->where('solicitud_id', $fuera['solicitud']['id'])->countAllResults());

        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $fuera['solicitud']['id'] . '/ratificar', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Entrega en mano ratificada. Ya se puede rendir el fondo.');
        $this->assertSame('entregada', model(SolicitudModel::class)->find($fuera['solicitud']['id'])['estado']);
        $this->assertSame('mano', model(FondoModel::class)->where('solicitud_id', $fuera['solicitud']['id'])->first()['medio']);

        $control = $this->withSession(['usuario_id' => $ana['id']])->get('fondos');
        $control->assertSee('Fondos autorizados');
        $control->assertSee('Mano (caja chica)');
        $control->assertDontSee('>Por rendir<');

        $vista = $this->withSession(['usuario_id' => $luis['id']])->get('fondos');
        $vista->assertSee('Efectivo');
        $vista->assertSee('pestana-off');
        $vista->assertSee('Sobre el límite');
        $vista->assertSee('Rendir');

        model(UsuarioModel::class)->update($luis['id'], ['rinde' => 1]);
        $seguridad = service('security');
        $abre = $this->withSession(['usuario_id' => $luis['id']])->post('fondos/' . $fuera['solicitud']['id'] . '/rendir', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ]);
        $abre->assertRedirect();
        $rendicion = model(RendicionModel::class)->where('usuario_id', $luis['id'])->first();
        $this->assertSame('fondo', $rendicion['origen']);
        $this->assertEquals(15000, (float) $rendicion['monto_por_rendir']);
        $this->assertSame(0, (int) $luis['puede_rendir_sin_solicitud']);
    }

    public function testAnularEntregaSacaLaNominaQueNoFueRatificada(): void
    {
        [$ana, $empresa] = $this->empresa();
        model(EmpresaModel::class)->update($empresa['id'], ['monto_maximo_rendicion' => 20000]);
        $empresa = model(EmpresaModel::class)->find($empresa['id']);
        $luis = $this->rendidor((int) $empresa['id']);
        model(UsuarioModel::class)->update($luis['id'], [
            'id_fiscal'     => '12345678-5',
            'cuenta_banco'  => '12345678',
            'banco_destino' => '016',
        ]);
        $pedido = (new SolicitudServicio())->pedir($ana, $empresa, 'Arreglo de oficina', '11570', 0, 'Materiales del departamento', (int) $luis['id']);
        $this->assertSame('aceptada', $pedido['solicitud']['estado']);
        $this->assertSame('', (string) ($pedido['solicitud']['medio'] ?? ''));
        $vacio = (new \App\Libraries\NominaFondos())->cerrar((int) $empresa['id'], (int) date('Y'), (int) date('n'));
        $this->assertFalse($vacio['ok']);

        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/medio', [
            'medio' => 'banco',
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertRedirectTo(site_url('fondos/nomina'));
        $cierre = (new \App\Libraries\NominaFondos())->cerrar((int) $empresa['id'], (int) date('Y'), (int) date('n'));
        $this->assertTrue($cierre['ok'], implode(' ', $cierre['errores']));
        $this->assertSame('aceptada', model(SolicitudModel::class)->find($pedido['solicitud']['id'])['estado']);

        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/nomina/' . $cierre['id'] . '/ratificar', [
            'anio' => (string) date('Y'),
            'mes'  => (string) date('n'),
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Entrega ratificada. Cada persona ya puede rendir su fondo.');
        $this->assertSame('entregada', model(SolicitudModel::class)->find($pedido['solicitud']['id'])['estado']);

        $lista = $this->withSession(['usuario_id' => $ana['id']])->get('fondos');
        $lista->assertSee('Anular entrega');
        $seguridad = service('security');
        $this->withSession(['usuario_id' => $ana['id']])->post('fondos/' . $pedido['solicitud']['id'] . '/deshacer', [
            $seguridad->getTokenName() => $seguridad->getHash(),
        ])->assertSessionHas('ok', 'Entrega anulada. La solicitud vuelve a estar aceptada y puedes elegir otra modalidad.');
        $vuelta = model(SolicitudModel::class)->find($pedido['solicitud']['id']);
        $this->assertSame('aceptada', $vuelta['estado']);
        $this->assertSame('', (string) $vuelta['medio']);
        $this->assertSame(0, model(FondoModel::class)->where('solicitud_id', $pedido['solicitud']['id'])->countAllResults());
        $this->assertSame(0, db_connect()->table('nominas')->where('empresa_id', $empresa['id'])->countAllResults());
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function empresa(): array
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

        return [$ana, model(EmpresaModel::class)->find($ana['empresa_id'])];
    }

    /**
     * @return array<string, mixed>
     */
    private function rendidor(int $empresaId): array
    {
        $id = model(UsuarioModel::class)->insert([
            'empresa_id' => $empresaId,
            'nombre'     => 'Luis',
            'email'      => 'luis@acme.test',
            'password'   => password_hash('clave-segura', PASSWORD_DEFAULT),
            'rol'        => 'rendidor',
            'activo'     => 1,
            'creado'     => date('Y-m-d H:i:s'),
        ] + \App\Libraries\PoliticaDatos::marca(), true);

        return model(UsuarioModel::class)->find($id);
    }
}
