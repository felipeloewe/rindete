<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\FondoModel;
use App\Models\SolicitudModel;
use App\Models\TarjetaModel;

/**
 * Una cuenta Global66 por persona que rinde. La empresa tiene varias.
 * El abono de la cuenta secundaria entrega la solicitud aceptada, o confirma
 * el fondo que ya estaba abierto, y guarda el id de la transacción.
 */
class CuentaGlobal
{
    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, errores: list<string>, aplica: bool, cliente: string, billetera: string}
     */
    public function revisar(int $empresaId, int $usuarioId, array $input): array
    {
        $vacio = ['ok' => true, 'errores' => [], 'aplica' => false, 'cliente' => '', 'billetera' => ''];
        if (! array_key_exists('global_cliente', $input) && ! array_key_exists('global_billetera', $input)) {
            return $vacio;
        }
        $cliente = trim((string) ($input['global_cliente'] ?? ''));
        $billetera = trim((string) ($input['global_billetera'] ?? ''));
        if ($cliente === '' && $billetera === '') {
            return $vacio;
        }
        if ($billetera === '') {
            return ['ok' => false, 'errores' => ['La billetera es el accountID de la cuenta.'], 'aplica' => false, 'cliente' => '', 'billetera' => ''];
        }
        if ($cliente !== '' && (preg_match('/^\d+$/', $cliente) !== 1 || strlen($cliente) > 80)) {
            return ['ok' => false, 'errores' => ['El identificador de la cuenta Global66 es numérico.'], 'aplica' => false, 'cliente' => '', 'billetera' => ''];
        }
        if (preg_match('/^\d+$/', $billetera) !== 1 || strlen($billetera) > 40) {
            return ['ok' => false, 'errores' => ['La billetera Global66 es numérica.'], 'aplica' => false, 'cliente' => '', 'billetera' => ''];
        }
        $propia = $this->de($empresaId, $usuarioId);
        $propiaId = is_array($propia) ? (int) $propia['id'] : 0;
        if ($cliente !== '' && $this->ocupada($empresaId, 'referencia', $cliente, $propiaId)) {
            return ['ok' => false, 'errores' => ['Esa cuenta Global66 ya es de otra persona.'], 'aplica' => false, 'cliente' => '', 'billetera' => ''];
        }
        if ($this->ocupada($empresaId, 'billetera', $billetera, $propiaId)) {
            return ['ok' => false, 'errores' => ['La billetera Global66 ya es de otra persona.'], 'aplica' => false, 'cliente' => '', 'billetera' => ''];
        }

        return ['ok' => true, 'errores' => [], 'aplica' => true, 'cliente' => $cliente, 'billetera' => $billetera];
    }

    public function asignar(int $empresaId, int $usuarioId, string $cliente, string $billetera): void
    {
        $actual = $this->de($empresaId, $usuarioId);
        $datos = [
            'nombre'      => 'Cuenta Global66',
            'referencia'  => $cliente,
            'billetera'   => $billetera,
            'titular_id'  => $usuarioId,
            'exclusiva'   => 1,
            'personal'    => 0,
            'activa'      => 1,
            'validada'    => 1,
            'emisor'      => 'global66',
        ];
        if (is_array($actual)) {
            model(TarjetaModel::class)->update($actual['id'], $datos);
            $tarjetaId = (int) $actual['id'];
        } else {
            $tarjetaId = (int) model(TarjetaModel::class)->insert($datos + [
                'empresa_id'     => $empresaId,
                'ultimos4'       => '',
                'monto_aceptado' => 0,
            ], true);
        }
        $enlace = db_connect()->table('tarjeta_usuarios')
            ->where('tarjeta_id', $tarjetaId)
            ->where('usuario_id', $usuarioId)
            ->get()
            ->getRowArray();
        if (! is_array($enlace)) {
            db_connect()->table('tarjeta_usuarios')->insert([
                'tarjeta_id' => $tarjetaId,
                'usuario_id' => $usuarioId,
            ]);
        }
    }

    /**
     * La empresa ya validó la API y Global66 reconoce esta billetera.
     *
     * @return array{ok: bool, errores: list<string>}
     */
    public function validarContraApi(int $empresaId, string $billetera): array
    {
        $conexion = new MediosConexion();
        $medio = $conexion->de($empresaId, 'global66');
        if (! $conexion->validada($medio)) {
            return ['ok' => false, 'errores' => ['Primero valida la API de Global66 en Integraciones.']];
        }
        $consulta = $this->movimientos($empresaId, $billetera);
        if (! $consulta['ok']) {
            return ['ok' => false, 'errores' => $consulta['errores']];
        }

        return ['ok' => true, 'errores' => []];
    }

    /**
     * Pide los movimientos de una billetera. Si el token venció, pide otro y reintenta una vez.
     *
     * @return array{ok: bool, errores: list<string>, movements: list<array<string, mixed>>}
     */
    /**
     * @return array{0: string, 1: string}
     */
    public function periodo(string $pedida, string $ratificada): array
    {
        $desde = $this->diaUtc($pedida);
        $hasta = $this->diaUtc($ratificada !== '' ? $ratificada : date('Y-m-d H:i:s'));
        if ($hasta < $desde) {
            $hasta = $desde;
        }

        return [$desde, $hasta];
    }

    public function movimientos(int $empresaId, string $billetera, string $desde = '', string $hasta = ''): array
    {
        $conexion = new MediosConexion();
        $medio = $conexion->de($empresaId, 'global66');
        if (! $conexion->validada($medio) || ! is_array($medio)) {
            return ['ok' => false, 'errores' => ['Primero valida la API de Global66 en Integraciones.'], 'movements' => []];
        }
        $consulta = service('global66')->consultar($conexion->tokenConsulta($medio), $billetera, $desde, $hasta);
        if (! $consulta['ok'] && (int) ($consulta['codigo'] ?? 0) === 401) {
            $nuevo = service('global66')->probar((string) ($medio['client_id'] ?? ''), $conexion->clientSecret($medio));
            if (! $nuevo['ok']) {
                return ['ok' => false, 'errores' => $nuevo['errores'], 'movements' => []];
            }
            $conexion->guardarConsulta((int) $medio['id'], $nuevo['token']);
            $consulta = service('global66')->consultar($nuevo['token'], $billetera, $desde, $hasta);
        }
        if (! $consulta['ok']) {
            return ['ok' => false, 'errores' => $consulta['errores'], 'movements' => []];
        }

        return ['ok' => true, 'errores' => [], 'movements' => $consulta['movements']];
    }

    /**
     * Si la billetera no trae el abono, lo suma desde la cuenta principal cuando el saldo ya lo cubre.
     * Global66 deja el P2P en la principal y la billetera secundaria a veces no lista movimientos.
     *
     * @param list<float>                    $montos
     * @param list<array<string, mixed>>     $movements
     *
     * @return array{movements: list<array<string, mixed>>, detalle: string}
     */
    public function unirPrincipal(int $empresaId, string $billetera, array $montos, string $moneda, array $movements, string $desde, string $hasta): array
    {
        $igual = ['movements' => $movements, 'detalle' => ''];
        $moneda = strtoupper(substr(trim($moneda), 0, 3));
        $usados = $this->tracksUsados($empresaId);
        $pendientes = [];
        foreach ($montos as $monto) {
            $calce = $this->abonoQueCalza($movements, (float) $monto, $moneda, $usados);
            if ($calce === null) {
                $pendientes[] = (float) $monto;
                continue;
            }
            $usados[$calce['track']] = true;
            $usados[$calce['movimiento']] = true;
        }
        if ($pendientes === []) {
            return $igual;
        }
        $cuentas = $this->cuentasDe($empresaId);
        if (! $cuentas['ok']) {
            return $igual;
        }
        $saldo = null;
        $principal = '';
        foreach ($cuentas['cuentas'] as $cuenta) {
            if ($cuenta['walletId'] === $billetera) {
                $saldo = $cuenta['balance'];
            }
            if ($cuenta['principal'] && $cuenta['currency'] === $moneda && $principal === '') {
                $principal = $cuenta['walletId'];
            }
        }
        if ($principal === '' || $principal === $billetera || $saldo === null) {
            return $igual;
        }
        $enPrincipal = $this->movimientos($empresaId, $principal, $desde, $hasta);
        if (! $enPrincipal['ok']) {
            return $igual;
        }
        $disponible = $saldo;
        $usadosLocal = $usados;
        $sumar = [];
        $sinSaldo = false;
        foreach ($pendientes as $monto) {
            $calce = $this->abonoQueCalza($enPrincipal['movements'], $monto, $moneda, $usadosLocal);
            if ($calce === null) {
                continue;
            }
            if ($disponible + 0.009 < $monto) {
                $sinSaldo = true;
                continue;
            }
            foreach ($enPrincipal['movements'] as $movimiento) {
                if (! is_array($movimiento) || trim((string) ($movimiento['id'] ?? '')) !== $calce['movimiento']) {
                    continue;
                }
                if ($this->abonoQueCalza([$movimiento], $monto, $moneda, []) === null) {
                    continue;
                }
                $sumar[] = $movimiento;
                break;
            }
            $disponible -= $monto;
            $usadosLocal[$calce['track']] = true;
            $usadosLocal[$calce['movimiento']] = true;
        }
        if ($sumar !== []) {
            return ['movements' => array_merge($movements, $sumar), 'detalle' => ''];
        }
        $base = $this->explicarConsulta($billetera, $pendientes[0], $moneda, $movements, $desde, $hasta);
        if ($sinSaldo) {
            return [
                'movements' => $movements,
                'detalle'   => $base . ' En la cuenta principal ' . $principal . ' está ese abono, y el saldo de la billetera es ' . Montos::formato($saldo, $moneda) . '.',
            ];
        }

        return [
            'movements' => $movements,
            'detalle'   => $base . ' En la cuenta principal ' . $principal . ' tampoco hay un abono de ese monto.',
        ];
    }

    /**
     * @return array{ok: bool, errores: list<string>, cuentas: list<array{walletId: string, currency: string, principal: bool, balance: float}>}
     */
    private function cuentasDe(int $empresaId): array
    {
        $conexion = new MediosConexion();
        $medio = $conexion->de($empresaId, 'global66');
        if (! $conexion->validada($medio) || ! is_array($medio)) {
            return ['ok' => false, 'errores' => ['Primero valida la API de Global66 en Integraciones.'], 'cuentas' => []];
        }
        $consulta = service('global66')->cuentas($conexion->tokenConsulta($medio));
        if (! $consulta['ok'] && (int) ($consulta['codigo'] ?? 0) === 401) {
            $nuevo = service('global66')->probar((string) ($medio['client_id'] ?? ''), $conexion->clientSecret($medio));
            if (! $nuevo['ok']) {
                return ['ok' => false, 'errores' => $nuevo['errores'], 'cuentas' => []];
            }
            $conexion->guardarConsulta((int) $medio['id'], $nuevo['token']);
            $consulta = service('global66')->cuentas($nuevo['token']);
        }
        if (! $consulta['ok']) {
            return ['ok' => false, 'errores' => $consulta['errores'], 'cuentas' => []];
        }

        return ['ok' => true, 'errores' => [], 'cuentas' => $consulta['cuentas']];
    }

    /**
     * Dice qué pidió la consulta y por qué ningún abono calzó.
     *
     * @param list<array<string, mixed>> $movimientos
     */
    public function explicarConsulta(string $billetera, float $monto, string $moneda, array $movimientos, string $desde = '', string $hasta = ''): string
    {
        $esperado = Montos::formato($monto, $moneda);
        $vistos = [];
        foreach ($movimientos as $movimiento) {
            if (! is_array($movimiento) || ! $this->pareceAbono($movimiento)) {
                continue;
            }
            $fecha = (string) ($movimiento['date'] ?? '');
            $fecha = strlen($fecha) >= 10 ? substr($fecha, 0, 10) . ' ' : '';
            $codigo = strtoupper(substr(trim((string) ($movimiento['currencyCode'] ?? '')), 0, 3));
            $estado = strtoupper(trim((string) ($movimiento['status'] ?? '')));
            $vistos[] = trim($fecha . Montos::formato(abs((float) ($movimiento['amount'] ?? 0)), $codigo !== '' ? $codigo : $moneda) . ($estado !== '' ? ' ' . $estado : ''));
            if (count($vistos) === 4) {
                break;
            }
        }
        $rango = '';
        if ($desde !== '' && $hasta !== '') {
            $rango = ' entre el ' . $this->diaVisible($desde) . ' y el ' . $this->diaVisible($hasta);
        }
        $texto = 'Consulté la billetera ' . $billetera . $rango . '. Tiene que ser un abono pagado o aceptado de ' . $esperado . '.';
        if ($vistos === []) {
            return $texto . ' Global66 no trajo abonos en ese período.';
        }

        return $texto . ' Los abonos que trajo: ' . implode('; ', $vistos) . '.';
    }

    private function diaUtc(string $marca): string
    {
        $momento = strtotime(trim($marca));
        if ($momento === false) {
            $momento = time();
        }

        return gmdate('Y-m-d', $momento);
    }

    private function diaVisible(string $dia): string
    {
        $partes = explode('-', $dia);
        if (count($partes) !== 3) {
            return $dia;
        }

        return $partes[2] . '/' . $partes[1] . '/' . $partes[0];
    }

    /**
     * @param array<string, mixed> $movimiento
     */
    private function pareceAbono(array $movimiento): bool
    {
        $tipo = strtoupper((string) ($movimiento['type'] ?? ''));
        $clase = strtoupper((string) ($movimiento['typeMovement'] ?? ''));
        $categoria = strtoupper((string) ($movimiento['category'] ?? ''));
        if ($clase !== 'DEPOSIT' && $categoria !== 'PAY_IN') {
            return false;
        }

        return ! str_contains($tipo, 'FEE') && $tipo !== 'GMF_FEE' && $tipo !== 'EXCHANGE';
    }

    public function estaValidada(int $empresaId, int $usuarioId): bool
    {
        $tarjeta = $this->de($empresaId, $usuarioId);

        return is_array($tarjeta)
            && (int) ($tarjeta['validada'] ?? 0) === 1
            && trim((string) ($tarjeta['billetera'] ?? '')) !== '';
    }

    /**
     * El abono pagado, del mismo monto, confirma el fondo abierto.
     *
     * @param list<array<string, mixed>> $movimientos
     */
    public function marcarSiLlego(int $empresaId, int $usuarioId, float $monto, string $moneda, array $movimientos): ?int
    {
        $calce = $this->abonoQueCalza($movimientos, $monto, $moneda, $this->tracksUsados($empresaId));
        if ($calce === null) {
            return null;
        }
        $fondoId = $this->confirmarLlegada($empresaId, $usuarioId, $monto, $moneda, $calce['track']);
        if ($fondoId === null) {
            return null;
        }
        db_connect()->table('movimientos_medio')
            ->where('empresa_id', $empresaId)
            ->where('proveedor', 'global66')
            ->where('externo_id', 'g66-mov-' . $calce['movimiento'])
            ->update(['estado' => 'en_cuenta', 'fondo_id' => $fondoId]);

        return $fondoId;
    }

    /**
     * @param list<array<string, mixed>> $movimientos
     * @param array<string, true>        $usados
     *
     * @return array{track: string, movimiento: string}|null
     */
    public function abonoQueCalza(array $movimientos, float $monto, string $moneda, array $usados): ?array
    {
        $moneda = strtoupper(substr(trim($moneda), 0, 3));
        foreach ($movimientos as $movimiento) {
            if (! is_array($movimiento) || ! isset($movimiento['id'])) {
                continue;
            }
            $tipo = strtoupper((string) ($movimiento['type'] ?? ''));
            $clase = strtoupper((string) ($movimiento['typeMovement'] ?? ''));
            $categoria = strtoupper((string) ($movimiento['category'] ?? ''));
            if ($clase !== 'DEPOSIT' && $categoria !== 'PAY_IN') {
                continue;
            }
            if (str_contains($tipo, 'FEE') || $tipo === 'GMF_FEE' || $tipo === 'EXCHANGE') {
                continue;
            }
            if (! $this->abonoListo($movimiento)) {
                continue;
            }
            $valor = abs((float) ($movimiento['amount'] ?? 0));
            $codigo = strtoupper(substr(trim((string) ($movimiento['currencyCode'] ?? 'CLP')), 0, 3));
            if ($valor < 0.009 || abs($valor - $monto) >= 0.009 || $codigo !== $moneda) {
                continue;
            }
            $id = trim((string) $movimiento['id']);
            $track = trim((string) ($movimiento['trackId'] ?? ''));
            if ($track === '') {
                $track = $id;
            }
            if ($id === '' || isset($usados[$track]) || isset($usados[$id])) {
                continue;
            }

            return ['track' => mb_substr($track, 0, 80), 'movimiento' => $id];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $movimiento
     */
    private function abonoListo(array $movimiento): bool
    {
        $estado = strtoupper(trim((string) ($movimiento['status'] ?? '')));

        return $estado === 'PAID' || $estado === 'ACCEPTED_BY_INITIATOR';
    }

    /**
     * El abono calza con un fondo abierto de esta persona y deja el id de la transacción.
     */
    public function confirmarLlegada(int $empresaId, int $usuarioId, float $monto, string $moneda, string $track = ''): ?int
    {
        $moneda = strtoupper(substr(trim($moneda), 0, 3));
        $fondos = model(FondoModel::class)
            ->where('empresa_id', $empresaId)
            ->where('usuario_id', $usuarioId)
            ->where('estado', 'abierto')
            ->where('en_cuenta', 0)
            ->orderBy('id', 'ASC')
            ->findAll();
        foreach ($fondos as $fondo) {
            if (! $this->mismoAbono($fondo, $moneda, $monto)) {
                continue;
            }
            $cambios = ['en_cuenta' => 1];
            $track = mb_substr(trim($track), 0, 80);
            if ($track !== '') {
                $cambios['track_id'] = $track;
            }
            model(FondoModel::class)->update($fondo['id'], $cambios);

            return (int) $fondo['id'];
        }

        return null;
    }

    /**
     * El traspaso a la cuenta secundaria entrega la solicitud aceptada del mismo monto.
     */
    public function entregarPorTraspaso(int $empresaId, int $usuarioId, float $monto, string $moneda, string $track, int $solicitudId = 0): ?int
    {
        $moneda = strtoupper(substr(trim($moneda), 0, 3));
        $track = mb_substr(trim($track), 0, 80);
        foreach (model(SolicitudModel::class)->where('empresa_id', $empresaId)->where('usuario_id', $usuarioId)->where('estado', 'aceptada')->orderBy('id', 'ASC')->findAll() as $solicitud) {
            if ($solicitudId > 0 && (int) $solicitud['id'] !== $solicitudId) {
                continue;
            }
            if (strtoupper((string) $solicitud['moneda']) !== $moneda || abs((float) $solicitud['monto'] - $monto) >= 0.009) {
                continue;
            }
            $ahora = date('Y-m-d H:i:s');
            $db = db_connect();
            $db->transException(true)->transStart();
            $fondoId = (int) model(FondoModel::class)->insert([
                'empresa_id'   => $empresaId,
                'usuario_id'   => $usuarioId,
                'solicitud_id' => (int) $solicitud['id'],
                'motivo'       => (string) $solicitud['motivo'],
                'monto'        => $solicitud['monto'],
                'saldo'        => $solicitud['monto'],
                'moneda'       => (string) $solicitud['moneda'],
                'estado'       => 'abierto',
                'origen'       => '',
                'medio'        => 'global',
                'en_cuenta'    => 1,
                'track_id'     => $track,
                'creado'       => $ahora,
            ], true);
            model(SolicitudModel::class)->update($solicitud['id'], [
                'estado'    => 'entregada',
                'entregada' => $ahora,
            ]);
            $db->transComplete();

            return $fondoId;
        }

        return null;
    }

    public function porTrack(int $empresaId, int $usuarioId, string $track): ?int
    {
        $track = mb_substr(trim($track), 0, 80);
        if ($track === '') {
            return null;
        }
        $fondo = model(FondoModel::class)
            ->where('empresa_id', $empresaId)
            ->where('usuario_id', $usuarioId)
            ->where('track_id', $track)
            ->first();

        return is_array($fondo) ? (int) $fondo['id'] : null;
    }

    /**
     * @param array<string, mixed> $fondo
     */
    private function mismoAbono(array $fondo, string $moneda, float $monto): bool
    {
        $origen = (string) ($fondo['origen'] ?? '');
        if (in_array($origen, ['tarjeta', 'caja'], true)) {
            return false;
        }
        if ((int) ($fondo['solicitud_id'] ?? 0) < 1 || strtoupper((string) $fondo['moneda']) !== $moneda) {
            return false;
        }

        return abs((float) $fondo['monto'] - $monto) < 0.009;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function delEmpresa(int $empresaId): array
    {
        $cuentas = [];
        foreach (model(TarjetaModel::class)->where('empresa_id', $empresaId)->where('emisor', 'global66')->where('activa', 1)->findAll() as $tarjeta) {
            $titular = (int) ($tarjeta['titular_id'] ?? 0);
            if ($titular > 0) {
                $cuentas[$titular] = $tarjeta;
            }
        }

        return $cuentas;
    }

    /**
     * @return array<string, true>
     */
    private function tracksUsados(int $empresaId): array
    {
        $usados = [];
        foreach (db_connect()->table('nomina_lineas')->select('nomina_lineas.track_id')->join('nominas', 'nominas.id = nomina_lineas.nomina_id')->where('nominas.empresa_id', $empresaId)->get()->getResultArray() as $fila) {
            $track = trim((string) ($fila['track_id'] ?? ''));
            if ($track !== '') {
                $usados[$track] = true;
            }
        }
        foreach (db_connect()->table('movimientos_medio')->select('externo_id')->where('empresa_id', $empresaId)->where('proveedor', 'global66')->where('estado', 'en_cuenta')->get()->getResultArray() as $fila) {
            $externo = (string) ($fila['externo_id'] ?? '');
            if (str_starts_with($externo, 'g66-mov-')) {
                $usados[substr($externo, 8)] = true;
            }
        }
        foreach (model(FondoModel::class)->where('empresa_id', $empresaId)->where('en_cuenta', 1)->findAll() as $fondo) {
            $track = trim((string) ($fondo['track_id'] ?? ''));
            if ($track !== '') {
                $usados[$track] = true;
            }
        }

        return $usados;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function de(int $empresaId, int $usuarioId): ?array
    {
        if ($usuarioId < 1) {
            return null;
        }
        $fila = model(TarjetaModel::class)
            ->where('empresa_id', $empresaId)
            ->where('emisor', 'global66')
            ->where('titular_id', $usuarioId)
            ->where('activa', 1)
            ->first();

        return is_array($fila) ? $fila : null;
    }

    private function ocupada(int $empresaId, string $campo, string $valor, int $excepto): bool
    {
        $fila = model(TarjetaModel::class)
            ->where('empresa_id', $empresaId)
            ->where('emisor', 'global66')
            ->where($campo, $valor)
            ->where('activa', 1)
            ->first();

        return is_array($fila) && (int) $fila['id'] !== $excepto;
    }
}
