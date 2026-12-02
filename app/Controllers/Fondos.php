<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\BancosChile;
use App\Libraries\CuentaGlobal;
use App\Libraries\EntregaFondos;
use App\Libraries\Global66Cuenta;
use App\Libraries\MediosConexion;
use App\Libraries\Planes;
use App\Libraries\Roles;
use App\Libraries\NominaFondos;
use App\Libraries\Paises;
use App\Libraries\Sesion;
use App\Libraries\SolicitudServicio;
use App\Libraries\TrazadorMedios;
use App\Models\CategoriaModel;
use App\Models\FondoModel;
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
            ->with('ok', 'Nómina creada. Cada persona queda con su fondo por rendir. El archivo ya se puede descargar.')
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
        $token = (new MediosConexion())->tokenConsulta($medio);
        if ($token === '') {
            return redirect()->to($vuelta)->with('error', 'Pega el token de consulta de Global66 para confirmar las billeteras.');
        }
        $billeteras = [];
        foreach ($nomina['lineas'] as $linea) {
            $billetera = trim((string) ($linea['billetera'] ?? ''));
            if ($billetera !== '') {
                $billeteras[$billetera] = true;
            }
        }
        $porBilletera = [];
        $trazador = new TrazadorMedios();
        foreach (array_keys($billeteras) as $billetera) {
            $consulta = (new Global66Cuenta())->consultar($token, $billetera);
            if (! $consulta['ok']) {
                return redirect()->to($vuelta)->with('error', $consulta['errores'][0]);
            }
            $porBilletera[$billetera] = $consulta['movements'];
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
            'persona'        => is_array($persona) ? $persona : $usuario,
            'limite'         => EntregaFondos::limite(is_array($persona) ? $persona : $usuario, $empresa),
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
        if ($medio === 'banco') {
            $persona = model(UsuarioModel::class)->find((int) $solicitud['usuario_id']);
            if (! is_array($persona) || ! EntregaFondos::permite($persona, 'banco')) {
                return redirect()->to('/fondos/' . $id)->with('errores', ['Esa modalidad está bloqueada para esta persona.']);
            }
            if ((string) $solicitud['estado'] !== 'aceptada') {
                return redirect()->to('/fondos/' . $id)->with('errores', ['El fondo se entrega cuando la solicitud está aceptada.']);
            }
            model(SolicitudModel::class)->update($id, ['medio' => 'banco']);

            return redirect()->to('/fondos/nomina')->with('ok', 'Quedó en la nómina bancaria. Se entrega al crearla.');
        }
        $resultado = (new SolicitudServicio())->entregar($solicitud, $usuario, $medio);
        if (! $resultado['ok']) {
            return redirect()->to('/fondos/' . $id)->with('errores', $resultado['errores']);
        }
        if ($medio === 'global') {
            $this->confirmarGlobal($empresa, (int) $solicitud['usuario_id'], (float) $solicitud['monto'], (string) $solicitud['moneda']);
        }
        $texto = $medio === 'global'
            ? 'Fondo entregado por TD Global. El check verde aparece cuando la API confirma el abono.'
            : 'Fondo entregado en mano.';

        return redirect()->to('/fondos/' . $id)->with('ok', $texto);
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

        return redirect()->to('/fondos/' . $id)->with('ok', 'Entrega deshecha. La solicitud vuelve a estar aceptada y puede entrar a la nómina.');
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
     */
    private function confirmarGlobal(array $empresa, int $usuarioId, float $monto, string $moneda): void
    {
        $tarjeta = model(TarjetaModel::class)
            ->where('empresa_id', $empresa['id'])
            ->where('emisor', 'global66')
            ->where('titular_id', $usuarioId)
            ->where('activa', 1)
            ->first();
        if (! is_array($tarjeta) || (string) $tarjeta['billetera'] === '') {
            return;
        }
        $medio = (new MediosConexion())->de((int) $empresa['id'], 'global66');
        if ($medio === null) {
            return;
        }
        $token = (new MediosConexion())->tokenConsulta($medio);
        if ($token === '') {
            return;
        }
        $consulta = (new Global66Cuenta())->consultar($token, (string) $tarjeta['billetera']);
        if (! $consulta['ok']) {
            return;
        }
        (new TrazadorMedios())->incorporar((int) $empresa['id'], (int) $tarjeta['id'], $consulta['movements']);
        (new CuentaGlobal())->confirmarLlegada((int) $empresa['id'], $usuarioId, $monto, $moneda, '');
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
