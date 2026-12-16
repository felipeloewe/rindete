<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\BancosChile;
use App\Libraries\CuentaGlobal;
use App\Libraries\EntregaFondos;
use App\Libraries\MediosConexion;
use App\Libraries\Planes;
use App\Libraries\Roles;
use App\Libraries\NominaFondos;
use App\Libraries\Paises;
use App\Libraries\Sesion;
use App\Libraries\RendicionServicio;
use App\Libraries\SolicitudServicio;
use App\Libraries\TrazadorMedios;
use App\Models\CategoriaModel;
use App\Models\FondoModel;
use App\Models\RendicionModel;
use App\Models\SolicitudModel;
use App\Models\TarjetaModel;
use App\Models\UsuarioModel;

class Fondos extends BaseController
{
    public function index()
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }
        $solicitudes = $this->visibles($usuario, (int) $empresa['id']);
        $fondos = model(FondoModel::class)->where('empresa_id', $empresa['id']);
        $tesoreria = Roles::cierraNomina($usuario);
        if (! $tesoreria) {
            $fondos->where('usuario_id', $usuario['id']);
        }
        $enTurno = array_values(array_filter(
            $solicitudes,
            static fn (array $item): bool => (string) $item['estado'] === 'en_aceptacion' && (int) $item['turno_usuario_id'] === (int) $usuario['id'],
        ));
        $enAprobacion = array_values(array_filter(
            $solicitudes,
            static fn (array $item): bool => (string) $item['estado'] === 'en_aprobacion',
        ));
        $porEntregar = $tesoreria
            ? array_values(array_filter($solicitudes, static fn (array $item): bool => (string) $item['estado'] === 'aceptada'))
            : [];
        $enCuenta = [];
        foreach (model(FondoModel::class)->where('empresa_id', $empresa['id'])->where('en_cuenta', 1)->findAll() as $fondo) {
            $enCuenta[(int) $fondo['solicitud_id']] = true;
        }
        $personas = model(UsuarioModel::class)->where('empresa_id', $empresa['id'])->where('activo', 1)->orderBy('id', 'ASC')->findAll();
        $limites = [];
        foreach ($personas as $persona) {
            $limites[(int) $persona['id']] = EntregaFondos::limite($persona, $empresa);
        }
        $rendiciones = [];
        foreach (model(RendicionModel::class)->where('empresa_id', $empresa['id'])->where('fondo_id >', 0)->findAll() as $rendicion) {
            $rendiciones[(int) $rendicion['fondo_id']] = (int) $rendicion['id'];
        }
        $anulables = [];
        $servicio = new SolicitudServicio();
        foreach ($solicitudes as $item) {
            if ((string) $item['estado'] === 'entregada' && $servicio->puedeDeshacerEntrega($item, $usuario)) {
                $anulables[(int) $item['id']] = true;
            }
        }
        $bolsillo = (string) $this->request->getGet('bolsillo');
        if (EntregaFondos::exclusiva($usuario)) {
            $bolsillo = EntregaFondos::modo($usuario);
        }
        if (! isset(EntregaFondos::MODOS[$bolsillo])) {
            $bolsillo = 'banco';
        }

        return view('fondos/index', [
            'solicitudes' => $solicitudes,
            'enTurno'     => $enTurno,
            'enAprobacion'=> $tesoreria ? $enAprobacion : [],
            'porEntregar' => $porEntregar,
            'fondos'      => $fondos->orderBy('id', 'DESC')->findAll(),
            'enCuenta'    => $enCuenta,
            'nombres'     => $this->nombres((int) $empresa['id']),
            'tesoreria'   => $tesoreria,
            'marca'       => Roles::esTesorero($usuario) ? 'Tesorería' : 'Administración',
            'puedeRendir' => Planes::esRendidor($usuario),
            'categorias'  => model(CategoriaModel::class)->where('empresa_id', $empresa['id'])->where('activa', 1)->orderBy('nombre', 'ASC')->findAll(),
            'moneda'      => Paises::pais((string) $empresa['pais'])['moneda'] ?? 'USD',
            'maximo'      => EntregaFondos::limite($usuario, $empresa),
            'personas'    => $personas,
            'limites'     => $limites,
            'bolsillo'    => $bolsillo,
            'entrega'     => $usuario,
            'rendiciones' => $rendiciones,
            'anulables'   => $anulables,
        ]);
    }

    public function nomina()
    {
        [$usuario, $empresa, $anio, $mes] = $this->adminPeriodo(false);
        if ($usuario === null || $empresa === null) {
            return $this->soloAdmin();
        }
        $servicio = new NominaFondos();
        $banco = [];
        $global = [];
        foreach ($servicio->delMes((int) $empresa['id'], $anio, $mes) as $nomina) {
            if ((string) ($nomina['medio'] ?? 'banco') === 'global') {
                $global[] = $nomina;
                continue;
            }
            $banco[] = $nomina;
        }

        return view('fondos/nomina', [
            'anio'        => $anio,
            'mes'         => $mes,
            'meses'       => $this->meses(),
            'anios'       => range((int) date('Y') + 1, (int) date('Y') - 4),
            'pendientes'  => $servicio->pendientes((int) $empresa['id'], $anio, $mes),
            'globales'    => $servicio->pendientesGlobal((int) $empresa['id'], $anio, $mes),
            'repetidas'   => $servicio->repetidas((int) $empresa['id'], $anio, $mes),
            'nominas'     => $banco,
            'nominasGlobal' => $global,
            'nombres'      => $this->nombres((int) $empresa['id']),
            'ruts'         => $this->ruts((int) $empresa['id']),
            'atrasadas'    => $servicio->atrasadas((int) $empresa['id'], $anio, $mes),
            'sinRatificar' => $servicio->mesesSinRatificar((int) $empresa['id'], $anio, $mes),
            'cuentas'      => $this->cuentasBanco((int) $empresa['id']),
            'bancosPersona'=> $this->bancosPersona((int) $empresa['id']),
            'bancos'       => BancosChile::CODIGOS,
            'chile'        => (string) $empresa['pais'] === 'CL',
            'marca'        => Roles::esTesorero($usuario) ? 'Tesorería' : 'Administración',
        ]);
    }

    public function pagos()
    {
        [$usuario, $empresa, $anio, $mes] = $this->adminPeriodo(false);
        if ($usuario === null || $empresa === null) {
            return $this->soloAdmin();
        }
        $meses = $this->meses();

        return view('fondos/pagos', [
            'anio'     => $anio,
            'mes'      => $mes,
            'meses'    => $meses,
            'anios'    => range((int) date('Y') + 1, (int) date('Y') - 4),
            'periodo'  => $meses[$mes] . ' ' . $anio,
            'consulta' => 'anio=' . $anio . '&mes=' . $mes,
            'filas'    => array_merge(
                (new NominaFondos())->tablero((int) $empresa['id'], $anio, $mes),
                (new \App\Libraries\DocumentoUnico())->delMes((int) $empresa['id'], $anio, $mes),
            ),
            'marca'    => Roles::esTesorero($usuario) ? 'Tesorería' : 'Administración',
        ]);
    }

    public function archivoNomina(int $id)
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null || ! Roles::cierraNomina($usuario)) {
            return $this->soloAdmin();
        }
        $resultado = (new NominaFondos())->archivo((int) $empresa['id'], $id);
        if (! $resultado['ok']) {
            return redirect()->to('/fondos/nomina')->with('errores', $resultado['errores']);
        }
        $bytes = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $resultado['contenido']);

        return $this->response
            ->setHeader('Content-Type', 'text/plain; charset=Windows-1252')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $resultado['nombre'] . '"')
            ->setBody($bytes === false ? $resultado['contenido'] : $bytes);
    }

    public function cerrarNomina()
    {
        [$usuario, $empresa, $anio, $mes] = $this->adminPeriodo(true);
        if ($usuario === null || $empresa === null) {
            return $this->soloAdmin();
        }
        $resultado = (new NominaFondos())->cerrar((int) $empresa['id'], $anio, $mes);
        $vuelta = '/fondos/nomina?anio=' . $anio . '&mes=' . $mes;
        if (! $resultado['ok']) {
            return redirect()->to($vuelta)->with('errores', $resultado['errores']);
        }

        return redirect()->to($vuelta)
            ->with('ok', 'Nómina creada. Descarga el archivo. El fondo nace cuando ratificas que el banco pagó.')
            ->with('avisos', $resultado['avisos'] ?? []);
    }

    public function cerrarNominaGlobal()
    {
        [$usuario, $empresa, $anio, $mes] = $this->adminPeriodo(true);
        if ($usuario === null || $empresa === null) {
            return $this->soloAdmin();
        }
        $resultado = (new NominaFondos())->cerrarGlobal((int) $empresa['id'], $anio, $mes);
        $vuelta = '/fondos/nomina?anio=' . $anio . '&mes=' . $mes;
        if (! $resultado['ok']) {
            return redirect()->to($vuelta)->with('errores', $resultado['errores']);
        }

        return redirect()->to($vuelta)->with('ok', 'Nómina Global creada. El total se carga en la cuenta principal y de ahí pasa a cada billetera.');
    }

    public function consultarNominaGlobal(int $id)
    {
        [$usuario, $empresa, $anio, $mes] = $this->adminPeriodo(true);
        if ($usuario === null || $empresa === null) {
            return $this->soloAdmin();
        }
        $vuelta = '/fondos/nomina?anio=' . $anio . '&mes=' . $mes;
        $servicio = new NominaFondos();
        $nomina = $servicio->una((int) $empresa['id'], $id);
        if ($nomina === null || (string) ($nomina['medio'] ?? 'banco') !== 'global') {
            return redirect()->to($vuelta)->with('errores', ['Esa nómina no es de Global66.']);
        }
        $medio = (new MediosConexion())->de((int) $empresa['id'], 'global66');
        if ($medio === null) {
            return redirect()->to($vuelta)->with('error', 'Primero guarda la conexión de Global66.');
        }
        $pedidos = [];
        $vistas = [];
        foreach ($nomina['lineas'] as $linea) {
            $billetera = trim((string) ($linea['billetera'] ?? ''));
            if ($billetera === '' || isset($vistas[$billetera])) {
                continue;
            }
            $vistas[$billetera] = true;
            $pedidos[] = [$billetera, $this->periodoBilletera($nomina['lineas'], $billetera)];
        }
        $porBilletera = [];
        $trazador = new TrazadorMedios();
        $cuentas = new CuentaGlobal();
        foreach ($pedidos as [$billetera, $periodo]) {
            $consulta = $cuentas->movimientos((int) $empresa['id'], $billetera, $periodo[0], $periodo[1]);
            if (! $consulta['ok']) {
                return redirect()->to($vuelta)->with('error', $consulta['errores'][0]);
            }
            $montos = [];
            $monedaLinea = 'CLP';
            foreach ($nomina['lineas'] as $lineaMonto) {
                if (trim((string) ($lineaMonto['billetera'] ?? '')) !== $billetera) {
                    continue;
                }
                $montos[] = (float) $lineaMonto['monto'];
                $monedaLinea = (string) $lineaMonto['moneda'];
            }
            $unido = $cuentas->unirPrincipal((int) $empresa['id'], $billetera, $montos, $monedaLinea, $consulta['movements'], $periodo[0], $periodo[1]);
            $porBilletera[$billetera] = $unido['movements'];
            $tarjeta = model(TarjetaModel::class)
                ->where('empresa_id', $empresa['id'])
                ->where('emisor', 'global66')
                ->where('billetera', $billetera)
                ->where('activa', 1)
                ->first();
            if (is_array($tarjeta)) {
                $trazador->incorporar((int) $empresa['id'], (int) $tarjeta['id'], $consulta['movements']);
            }
        }
        $resultado = $servicio->validar((int) $empresa['id'], $id, $porBilletera);
        if (! $resultado['ok']) {
            return redirect()->to($vuelta)->with('errores', $resultado['errores']);
        }
        $texto = $resultado['validadas'] === $resultado['total']
            ? 'Los fondos están en las billeteras.'
            : 'Quedaron ' . $resultado['validadas'] . ' de ' . $resultado['total'] . ' en las billeteras.';

        return redirect()->to($vuelta)->with('ok', $texto)->with('avisos', $resultado['avisos']);
    }

    public function nueva()
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }
        if (! Planes::esRendidor($usuario)) {
            return redirect()->to('/fondos')->with('error', Planes::SIN_MARCA);
        }
        $pais = Paises::pais((string) $empresa['pais']);

        return view('fondos/nueva', [
            'categorias' => model(CategoriaModel::class)->where('empresa_id', $empresa['id'])->where('activa', 1)->orderBy('nombre', 'ASC')->findAll(),
            'moneda'     => $pais['moneda'] ?? 'USD',
            'maximo'     => (float) ($empresa['monto_maximo_rendicion'] ?? 0),
        ]);
    }

    public function crear()
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }
        $resultado = (new SolicitudServicio())->pedir(
            $usuario,
            $empresa,
            (string) $this->request->getPost('motivo'),
            (string) $this->request->getPost('monto'),
            (int) $this->request->getPost('categoria_id'),
            (string) $this->request->getPost('descripcion'),
            (int) $this->request->getPost('usuario_id'),
        );
        if (! $resultado['ok']) {
            return redirect()->to('/fondos/nueva')->withInput()->with('errores', $resultado['errores']);
        }
        $solicitud = $resultado['solicitud'];

        return redirect()->to('/fondos/' . $solicitud['id'])->with('ok', $this->aviso((string) $solicitud['estado']));
    }

    public function ver(int $id)
    {
        [$usuario, $empresa, $solicitud] = $this->visible($id);
        if ($solicitud === null || $usuario === null) {
            return redirect()->to('/fondos')->with('error', 'No encontramos esa solicitud.');
        }
        $persona = model(UsuarioModel::class)->find((int) $solicitud['usuario_id']);
        $categoriaId = (int) ($solicitud['categoria_id'] ?? 0);
        $categoria = $categoriaId > 0 ? model(CategoriaModel::class)->find($categoriaId) : null;
        $fondo = model(FondoModel::class)->where('solicitud_id', $solicitud['id'])->first();
        $pasos = db_connect()->table('solicitud_pasos')->where('solicitud_id', $solicitud['id'])->orderBy('id', 'ASC')->get()->getResultArray();

        return view('fondos/ver', [
            'flujo'     => $this->flujo($solicitud, $pasos, (int) $empresa['id']),
            'solicitud' => $solicitud,
            'categoria' => is_array($categoria) ? $categoria : null,
            'fondo'     => is_array($fondo) ? $fondo : null,
            'pasos'     => $pasos,
            'nombres'   => $this->nombres((int) $empresa['id']),
            'turno'          => (int) ($solicitud['turno_usuario_id'] ?? 0) === (int) $usuario['id'],
            'tesoreria'      => Roles::cierraNomina($usuario),
            'puedeDeshacer'  => (new SolicitudServicio())->puedeDeshacerEntrega($solicitud, $usuario),
            'rendicionId'    => $this->rendicionDelFondo(is_array($fondo) ? $fondo : null),
            'esDueno'        => (int) $solicitud['usuario_id'] === (int) $usuario['id'],
            'puedeRendir'    => Planes::esRendidor($usuario),
            'persona'        => is_array($persona) ? $persona : $usuario,
            'limite'         => EntregaFondos::limite(is_array($persona) ? $persona : $usuario, $empresa),
            'tdValidada'     => (new CuentaGlobal())->estaValidada((int) $empresa['id'], (int) $solicitud['usuario_id']),
            'cargos'         => $this->cargosDeLaCuenta(is_array($fondo) ? $fondo : null, (int) $empresa['id']),
            'categorias'     => model(CategoriaModel::class)->where('empresa_id', $empresa['id'])->where('activa', 1)->orderBy('nombre', 'ASC')->findAll(),
        ]);
    }

    public function aceptar(int $id)
    {
        [$usuario, , $solicitud] = $this->visible($id);
        if ($solicitud === null || $usuario === null) {
            return redirect()->to('/fondos')->with('error', 'No encontramos esa solicitud.');
        }
        $resultado = (new SolicitudServicio())->aceptar($solicitud, $usuario);
        if (! $resultado['ok']) {
            return redirect()->to('/fondos/' . $id)->with('errores', $resultado['errores']);
        }

        $estado = (string) $resultado['solicitud']['estado'];

        return redirect()->to($estado === 'en_aceptacion' ? '/fondos' : '/fondos/' . $id)->with('ok', $this->aviso($estado));
    }

    public function rechazar(int $id)
    {
        [$usuario, , $solicitud] = $this->visible($id);
        if ($solicitud === null || $usuario === null) {
            return redirect()->to('/fondos')->with('error', 'No encontramos esa solicitud.');
        }
        $resultado = (new SolicitudServicio())->rechazar($solicitud, $usuario, (string) $this->request->getPost('detalle'));
        if (! $resultado['ok']) {
            return redirect()->to('/fondos/' . $id)->with('errores', $resultado['errores']);
        }

        return redirect()->to('/fondos')->with('ok', 'Solicitud rechazada.');
    }

    public function aprobar(int $id)
    {
        [$usuario, , $solicitud] = $this->visible($id);
        if ($solicitud === null || $usuario === null) {
            return redirect()->to('/fondos')->with('error', 'No encontramos esa solicitud.');
        }
        $resultado = (new SolicitudServicio())->aprobar($solicitud, $usuario);
        if (! $resultado['ok']) {
            return redirect()->to('/fondos/' . $id)->with('errores', $resultado['errores']);
        }

        return redirect()->to('/fondos/' . $id)->with('ok', 'Solicitud aceptada. Falta entregar el fondo.');
    }

    public function medio(int $id)
    {
        [$usuario, $empresa, $solicitud] = $this->visible($id);
        if ($solicitud === null || $usuario === null || $empresa === null) {
            return redirect()->to('/fondos')->with('error', 'No encontramos esa solicitud.');
        }
        $medio = (string) $this->request->getPost('medio');
        $resultado = (new SolicitudServicio())->elegirMedio($solicitud, $usuario, $medio);
        if (! $resultado['ok']) {
            return redirect()->to('/fondos/' . $id)->with('errores', $resultado['errores']);
        }
        if ($medio === 'banco') {
            return redirect()->to('/fondos/nomina')->with('ok', 'Quedó elegida la nómina bancaria. El fondo nace cuando ratificas que el banco pagó.');
        }

        return redirect()->to('/fondos/' . $id)->with('ok', 'Modalidad elegida. Falta ratificar la entrega.');
    }

    public function ratificar(int $id)
    {
        [$usuario, $empresa, $solicitud] = $this->visible($id);
        if ($solicitud === null || $usuario === null || $empresa === null) {
            return redirect()->to('/fondos')->with('error', 'No encontramos esa solicitud.');
        }
        $medio = (string) ($solicitud['medio'] ?? '');
        if ($medio === 'banco') {
            return redirect()->to('/fondos/nomina')->with('ok', 'La nómina bancaria se ratifica en Nómina, cuando el banco pagó.');
        }
        if (! isset(EntregaFondos::MODOS[$medio])) {
            return redirect()->to('/fondos/' . $id)->with('errores', ['Elige la modalidad antes de ratificar la entrega.']);
        }
        if ($medio === 'global' && ! (new CuentaGlobal())->estaValidada((int) $empresa['id'], (int) $solicitud['usuario_id'])) {
            return redirect()->to('/fondos/' . $id)->with('errores', ['La tarjeta TD Global de esta persona no está validada. Se valida al asignarla en Usuarios.']);
        }
        $resultado = (new SolicitudServicio())->entregar($solicitud, $usuario, $medio);
        if (! $resultado['ok']) {
            return redirect()->to('/fondos/' . $id)->with('errores', $resultado['errores']);
        }
        if ($medio === 'global') {
            $vigente = model(SolicitudModel::class)->find($id);
            $consulta = $this->confirmarGlobal($empresa, is_array($vigente) ? $vigente : $solicitud);
            if ($consulta['confirmada']) {
                $texto = 'Entrega ratificada. La API confirmó el abono en la TD Global.';
            } elseif (! $consulta['ok']) {
                $texto = 'Entrega ratificada por TD Global. ' . $consulta['errores'][0] . ' Consulta la billetera de nuevo desde esta solicitud.';
            } else {
                $texto = 'Entrega ratificada por TD Global. ' . $consulta['detalle'];
            }
        } else {
            $texto = 'Entrega en mano ratificada. Ya se puede rendir el fondo.';
        }

        return redirect()->to('/fondos/' . $id)->with('ok', $texto);
    }

    public function consultarAbono(int $id)
    {
        [$usuario, $empresa, $solicitud] = $this->visible($id);
        if ($solicitud === null || $usuario === null || $empresa === null) {
            return redirect()->to('/fondos')->with('error', 'No encontramos esa solicitud.');
        }
        if (! Roles::cierraNomina($usuario)) {
            return redirect()->to('/fondos/' . $id)->with('errores', ['La consulta del abono la hace tesorería.']);
        }
        $fondo = model(FondoModel::class)->where('solicitud_id', $solicitud['id'])->first();
        if (! is_array($fondo) || (string) ($fondo['medio'] ?? '') !== 'global') {
            return redirect()->to('/fondos/' . $id)->with('errores', ['Este fondo no se entregó por TD Global.']);
        }
        if ((int) ($fondo['en_cuenta'] ?? 0) === 1) {
            return redirect()->to('/fondos/' . $id)->with('ok', 'La API ya confirmó el abono en la TD Global.');
        }
        $consulta = $this->confirmarGlobal($empresa, $solicitud);
        if (! $consulta['ok']) {
            return redirect()->to('/fondos/' . $id)->with('errores', $consulta['errores']);
        }
        $texto = $consulta['confirmada']
            ? 'La API confirmó el abono en la TD Global.'
            : $consulta['detalle'];

        return redirect()->to('/fondos/' . $id)->with('ok', $texto);
    }

    public function traerMovimientos(int $id)
    {
        [$usuario, $empresa, $solicitud] = $this->visible($id);
        if ($solicitud === null || $usuario === null || $empresa === null) {
            return redirect()->to('/fondos')->with('error', 'No encontramos esa solicitud.');
        }
        $esDueno = (int) $solicitud['usuario_id'] === (int) $usuario['id'];
        if (! Roles::cierraNomina($usuario) && ! ($esDueno && Planes::esRendidor($usuario))) {
            return redirect()->to('/fondos/' . $id)->with('errores', ['Los movimientos de la cuenta los trae quien rinde o tesorería.']);
        }
        $fondo = model(FondoModel::class)->where('solicitud_id', $solicitud['id'])->first();
        if (! is_array($fondo) || (string) ($fondo['medio'] ?? '') !== 'global' || (string) $fondo['estado'] !== 'abierto') {
            return redirect()->to('/fondos/' . $id)->with('errores', ['Este fondo no tiene una cuenta Global66 abierta.']);
        }
        $tarjeta = model(TarjetaModel::class)
            ->where('empresa_id', $empresa['id'])
            ->where('emisor', 'global66')
            ->where('titular_id', (int) $solicitud['usuario_id'])
            ->where('activa', 1)
            ->first();
        if (! is_array($tarjeta) || (string) $tarjeta['billetera'] === '' || (int) ($tarjeta['validada'] ?? 0) !== 1) {
            return redirect()->to('/fondos/' . $id)->with('errores', ['La tarjeta TD Global de esta persona no está validada.']);
        }
        $cuentas = new CuentaGlobal();
        $desdeMarca = trim((string) ($solicitud['entregada'] ?? '')) !== '' ? (string) $solicitud['entregada'] : (string) ($solicitud['creada'] ?? '');
        [$desde, $hasta] = $cuentas->periodo($desdeMarca, date('Y-m-d H:i:s'));
        $consulta = $cuentas->movimientos((int) $empresa['id'], (string) $tarjeta['billetera'], $desde, $hasta);
        if (! $consulta['ok']) {
            return redirect()->to('/fondos/' . $id)->with('errores', $consulta['errores']);
        }
        $nuevos = (new TrazadorMedios())->incorporar((int) $empresa['id'], (int) $tarjeta['id'], $consulta['movements']);
        $texto = $nuevos === 1
            ? 'Quedó 1 movimiento de la cuenta.'
            : ($nuevos === 0 ? 'La cuenta no tenía movimientos nuevos.' : 'Quedaron ' . $nuevos . ' movimientos de la cuenta.');

        return redirect()->to('/fondos/' . $id)->with('ok', $texto);
    }

    public function asociarCargo(int $id, int $movimientoId)
    {
        [$usuario, $empresa, $solicitud] = $this->visible($id);
        if ($solicitud === null || $usuario === null || $empresa === null) {
            return redirect()->to('/fondos')->with('error', 'No encontramos esa solicitud.');
        }
        $fondo = model(FondoModel::class)->where('solicitud_id', $solicitud['id'])->first();
        if (! is_array($fondo) || (string) $fondo['estado'] !== 'abierto') {
            return redirect()->to('/fondos/' . $id)->with('errores', ['Este fondo no está abierto.']);
        }
        $resultado = (new TrazadorMedios())->rendir(
            $usuario,
            (int) $empresa['id'],
            $movimientoId,
            (int) $this->request->getPost('categoria_id'),
            (int) $fondo['id'],
        );
        if (! $resultado['ok']) {
            return redirect()->to('/fondos/' . $id)->with('errores', $resultado['errores']);
        }

        return redirect()->to('/fondos/' . $id)->with('ok', 'El cargo quedó como gasto de este fondo.');
    }

    public function rendir(int $id)
    {
        [$usuario, , $solicitud] = $this->visible($id);
        if ($solicitud === null || $usuario === null) {
            return redirect()->to('/fondos')->with('error', 'No encontramos esa solicitud.');
        }
        $fondo = model(FondoModel::class)->where('solicitud_id', $solicitud['id'])->first();
        if (! is_array($fondo)) {
            return redirect()->to('/fondos/' . $id)->with('errores', ['El fondo se rinde cuando la entrega está ratificada.']);
        }
        $resultado = (new RendicionServicio())->desdeFondo($usuario, $fondo);
        if (! $resultado['ok']) {
            return redirect()->to('/fondos/' . $id)->with('errores', $resultado['errores']);
        }

        return redirect()->to('/rendiciones/' . $resultado['id'])->with('ok', 'Rendición abierta. Suma los gastos legalizados.');
    }

    public function ratificarNomina(int $id)
    {
        [$usuario, $empresa, $anio, $mes] = $this->adminPeriodo(true);
        if ($usuario === null || $empresa === null) {
            return $this->soloAdmin();
        }
        $resultado = (new NominaFondos())->ratificar((int) $empresa['id'], $id);
        $vuelta = '/fondos/nomina?anio=' . $anio . '&mes=' . $mes;
        if (! $resultado['ok']) {
            return redirect()->to($vuelta)->with('errores', $resultado['errores']);
        }

        return redirect()->to($vuelta)->with('ok', 'Entrega ratificada. Cada persona ya puede rendir su fondo.');
    }

    public function entregar(int $id)
    {
        [$usuario, , $solicitud] = $this->visible($id);
        if ($solicitud === null || $usuario === null) {
            return redirect()->to('/fondos')->with('error', 'No encontramos esa solicitud.');
        }
        $resultado = (new SolicitudServicio())->entregar($solicitud, $usuario);
        if (! $resultado['ok']) {
            return redirect()->to('/fondos/' . $id)->with('errores', $resultado['errores']);
        }

        return redirect()->to('/fondos/' . $id)->with('ok', 'Fondo entregado. El saldo inicial es el monto aceptado.');
    }

    public function deshacerEntrega(int $id)
    {
        [$usuario, , $solicitud] = $this->visible($id);
        if ($solicitud === null || $usuario === null) {
            return redirect()->to('/fondos')->with('error', 'No encontramos esa solicitud.');
        }
        $resultado = (new SolicitudServicio())->deshacerEntrega($solicitud, $usuario);
        if (! $resultado['ok']) {
            return redirect()->to('/fondos/' . $id)->with('errores', $resultado['errores']);
        }

        return redirect()->to('/fondos/' . $id)->with('ok', 'Entrega anulada. La solicitud vuelve a estar aceptada y puedes elegir otra modalidad.');
    }

    /**
     * @param array<string, mixed> $usuario
     *
     * @return list<array<string, mixed>>
     */
    private function visibles(array $usuario, int $empresaId): array
    {
        $items = model(SolicitudModel::class)->where('empresa_id', $empresaId)->where('estado !=', 'interna')->orderBy('id', 'DESC')->findAll();
        if (Roles::cierraNomina($usuario)) {
            return $items;
        }

        return array_values(array_filter($items, function (array $item) use ($usuario): bool {
            return (int) $item['usuario_id'] === (int) $usuario['id']
                || ((string) $item['estado'] === 'en_aceptacion' && (int) $item['turno_usuario_id'] === (int) $usuario['id']);
        }));
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: array<string, mixed>|null}
     */
    private function visible(int $id): array
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return [null, null, null];
        }
        $solicitud = model(SolicitudModel::class)->find($id);
        if (! is_array($solicitud) || (int) $solicitud['empresa_id'] !== (int) $empresa['id']) {
            return [$usuario, $empresa, null];
        }
        $propias = $this->visibles($usuario, (int) $empresa['id']);
        foreach ($propias as $item) {
            if ((int) $item['id'] === $id) {
                return [$usuario, $empresa, $solicitud];
            }
        }

        return [$usuario, $empresa, null];
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: int, 3: int}
     */
    private function adminPeriodo(bool $post): array
    {
        [$usuario, $empresa] = $this->cuenta();
        $origen = $post ? $this->request->getPost() : $this->request->getGet();
        $anio = (int) ($origen['anio'] ?? date('Y'));
        $mes = (int) ($origen['mes'] ?? date('n'));
        if ($anio < 2000 || $anio > (int) date('Y') + 1) {
            $anio = (int) date('Y');
        }
        if ($mes < 1 || $mes > 12) {
            $mes = (int) date('n');
        }
        if ($usuario === null || $empresa === null || ! Roles::cierraNomina($usuario)) {
            return [null, null, $anio, $mes];
        }

        return [$usuario, $empresa, $anio, $mes];
    }

    /**
     * @return array<int, string>
     */
    private function meses(): array
    {
        return [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
        ];
    }

    private function soloAdmin()
    {
        $sesion = new Sesion();
        if ($sesion->usuario() === null) {
            return redirect()->to('/login');
        }

        return redirect()->to('/fondos')->with('error', 'La nómina la cierra tesorería.');
    }

    private function cuenta(): array
    {
        $sesion = new Sesion();

        return [$sesion->usuario(), $sesion->empresa()];
    }

    /**
     * @return array<int, string>
     */
    private function nombres(int $empresaId): array
    {
        $nombres = [];
        foreach (model(UsuarioModel::class)->where('empresa_id', $empresaId)->findAll() as $persona) {
            $nombres[(int) $persona['id']] = (string) $persona['nombre'];
        }

        return $nombres;
    }

    /**
     * @return array<int, string>
     */
    private function ruts(int $empresaId): array
    {
        $ruts = [];
        foreach (model(UsuarioModel::class)->where('empresa_id', $empresaId)->findAll() as $persona) {
            $ruts[(int) $persona['id']] = (string) ($persona['id_fiscal'] ?? '');
        }

        return $ruts;
    }

    /**
     * Quién tiene que aceptar, en orden, y en qué va cada uno.
     *
     * @param array<string, mixed>       $solicitud
     * @param list<array<string, mixed>> $pasos
     *
     * @return list<array{usuario_id: int, estado: string, detalle: string, fecha: string}>
     */
    private function flujo(array $solicitud, array $pasos, int $empresaId): array
    {
        $estado = (string) $solicitud['estado'];
        if (in_array($estado, ['detenida', 'interna'], true)) {
            return [];
        }
        $filas = [];
        $decididos = [];
        foreach ($pasos as $paso) {
            $decididos[(int) $paso['usuario_id'] . '|' . (int) $paso['orden']] = true;
            $filas[] = [
                'usuario_id' => (int) $paso['usuario_id'],
                'estado'     => (string) $paso['decision'] === 'aceptada' ? 'aceptó' : 'rechazó',
                'detalle'    => (string) $paso['detalle'],
                'fecha'      => date('d/m/Y', strtotime((string) $paso['creada'])),
            ];
        }
        if ($estado !== 'en_aceptacion') {
            return $filas;
        }
        $cola = (new SolicitudServicio())->cola($empresaId);
        foreach ($cola as $aceptador) {
            if (isset($decididos[(int) $aceptador['usuario_id'] . '|' . (int) $aceptador['orden']])) {
                continue;
            }
            $enTurno = (int) $solicitud['turno_usuario_id'] === (int) $aceptador['usuario_id']
                && (int) $solicitud['turno_orden'] === (int) $aceptador['orden'];
            $filas[] = [
                'usuario_id' => (int) $aceptador['usuario_id'],
                'estado'     => $enTurno ? 'turno' : 'pendiente',
                'detalle'    => '',
                'fecha'      => '',
            ];
        }

        return $filas;
    }

    /**
     * @return array<int, string>
     */
    private function cuentasBanco(int $empresaId): array
    {
        $cuentas = [];
        foreach (model(UsuarioModel::class)->where('empresa_id', $empresaId)->findAll() as $persona) {
            $cuentas[(int) $persona['id']] = (string) ($persona['cuenta_banco'] ?? '');
        }

        return $cuentas;
    }

    /**
     * @return array<int, string>
     */
    private function bancosPersona(int $empresaId): array
    {
        $bancos = [];
        foreach (model(UsuarioModel::class)->where('empresa_id', $empresaId)->findAll() as $persona) {
            $bancos[(int) $persona['id']] = (string) ($persona['banco_destino'] ?? '');
        }

        return $bancos;
    }

    /**
     * @param array<string, mixed> $empresa
     * @param array<string, mixed> $solicitud
     *
     * @return array{ok: bool, confirmada: bool, errores: list<string>, detalle: string}
     */
    private function confirmarGlobal(array $empresa, array $solicitud): array
    {
        $vacio = ['ok' => false, 'confirmada' => false, 'errores' => [], 'detalle' => ''];
        $usuarioId = (int) $solicitud['usuario_id'];
        $monto = (float) $solicitud['monto'];
        $moneda = (string) $solicitud['moneda'];
        $tarjeta = model(TarjetaModel::class)
            ->where('empresa_id', $empresa['id'])
            ->where('emisor', 'global66')
            ->where('titular_id', $usuarioId)
            ->where('activa', 1)
            ->first();
        if (! is_array($tarjeta) || (string) $tarjeta['billetera'] === '' || (int) ($tarjeta['validada'] ?? 0) !== 1) {
            $vacio['errores'] = ['La tarjeta TD Global de esta persona no está validada.'];

            return $vacio;
        }
        $cuentas = new CuentaGlobal();
        [$desde, $hasta] = $cuentas->periodo((string) ($solicitud['creada'] ?? ''), (string) ($solicitud['entregada'] ?? ''));
        $consulta = $cuentas->movimientos((int) $empresa['id'], (string) $tarjeta['billetera'], $desde, $hasta);
        if (! $consulta['ok']) {
            $vacio['errores'] = $consulta['errores'];

            return $vacio;
        }
        (new TrazadorMedios())->incorporar((int) $empresa['id'], (int) $tarjeta['id'], $consulta['movements']);
        $unido = $cuentas->unirPrincipal((int) $empresa['id'], (string) $tarjeta['billetera'], [$monto], $moneda, $consulta['movements'], $desde, $hasta);
        $confirmada = $cuentas->marcarSiLlego((int) $empresa['id'], $usuarioId, $monto, $moneda, $unido['movements']) !== null;
        $detalle = '';
        if (! $confirmada) {
            $detalle = $unido['detalle'] !== ''
                ? $unido['detalle']
                : $cuentas->explicarConsulta((string) $tarjeta['billetera'], $monto, $moneda, $unido['movements'], $desde, $hasta);
        }

        return [
            'ok'         => true,
            'confirmada' => $confirmada,
            'errores'    => [],
            'detalle'    => $detalle,
        ];
    }

    /**
     * @param list<array<string, mixed>> $lineas
     *
     * @return array{0: string, 1: string}
     */
    private function periodoBilletera(array $lineas, string $billetera): array
    {
        $cuentas = new CuentaGlobal();
        $desde = '';
        $hasta = '';
        foreach ($lineas as $linea) {
            if (trim((string) ($linea['billetera'] ?? '')) !== $billetera) {
                continue;
            }
            $solicitud = model(SolicitudModel::class)->find((int) ($linea['solicitud_id'] ?? 0));
            if (! is_array($solicitud)) {
                continue;
            }
            [$ini, $fin] = $cuentas->periodo((string) ($solicitud['creada'] ?? ''), (string) ($solicitud['entregada'] ?? ''));
            $desde = $desde === '' ? $ini : min($desde, $ini);
            $hasta = $hasta === '' ? $fin : max($hasta, $fin);
        }
        if ($desde === '') {
            return $cuentas->periodo(date('Y-m-d H:i:s'), date('Y-m-d H:i:s'));
        }

        return [$desde, $hasta];
    }

    /**
     * @param array<string, mixed>|null $fondo
     *
     * @return list<array<string, mixed>>
     */
    private function cargosDeLaCuenta(?array $fondo, int $empresaId): array
    {
        if ($fondo === null || (string) ($fondo['medio'] ?? '') !== 'global' || (string) $fondo['estado'] !== 'abierto') {
            return [];
        }

        return db_connect()->table('movimientos_medio')
            ->where('empresa_id', $empresaId)
            ->where('usuario_id', (int) $fondo['usuario_id'])
            ->where('proveedor', 'global66')
            ->where('sentido', 'cargo')
            ->where('estado', 'por_rendir')
            ->orderBy('ocurrido', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @param array<string, mixed>|null $fondo
     */
    private function rendicionDelFondo(?array $fondo): int
    {
        if ($fondo === null) {
            return 0;
        }
        $rendicion = model(RendicionModel::class)->where('fondo_id', (int) $fondo['id'])->first();

        return is_array($rendicion) ? (int) $rendicion['id'] : 0;
    }

    private function aviso(string $estado): string
    {
        return [
            'detenida'      => 'La solicitud se detuvo por una regla.',
            'en_aceptacion' => 'La solicitud entró al flujo de aceptación.',
            'en_aprobacion' => 'La solicitud supera el límite y espera aprobación.',
            'aceptada'      => 'Solicitud aceptada. Falta entregar el fondo.',
            'entregada'     => 'Fondo entregado. El saldo inicial es el monto aceptado.',
        ][$estado] ?? 'Solicitud guardada.';
    }
}
