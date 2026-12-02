<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\EmpresaModel;
use App\Models\SolicitudModel;
use App\Models\TarjetaModel;
use App\Models\UsuarioModel;

class NominaFondos
{
    /**
     * @return array{ok: bool, errores: list<string>, id?: int}
     */
    public function cerrar(int $empresaId, int $anio, int $mes): array
    {
        if ($mes < 1 || $mes > 12) {
            return ['ok' => false, 'errores' => ['Elige un mes.']];
        }
        $grupos = $this->clasificar($empresaId, $this->pendientesMes($empresaId, $anio, $mes));
        $pendientes = $grupos['banco'];
        if ($pendientes === []) {
            if ($grupos['global'] !== []) {
                return ['ok' => false, 'errores' => ['Esas solicitudes tienen billetera Global66. Van a la nómina de Global, no al banco.']];
            }
            if ($grupos['mano'] !== []) {
                return ['ok' => false, 'errores' => ['Esas solicitudes se entregan en mano.']];
            }

            return ['ok' => false, 'errores' => ['No hay solicitudes aceptadas de este mes para la nómina de fondos por rendir.']];
        }
        $personas = [];
        foreach (model(UsuarioModel::class)->where('empresa_id', $empresaId)->findAll() as $persona) {
            $personas[(int) $persona['id']] = $persona;
        }
        $empresa = model(EmpresaModel::class)->find($empresaId);
        $chile = is_array($empresa) && (string) $empresa['pais'] === 'CL';
        $errores = [];
        foreach ($pendientes as $solicitud) {
            $persona = $personas[(int) $solicitud['usuario_id']] ?? null;
            $nombre = is_array($persona) ? (string) $persona['nombre'] : 'Una persona';
            if (! is_array($persona) || trim((string) ($persona['id_fiscal'] ?? '')) === '') {
                $errores[] = 'A ' . $nombre . ' le falta el RUT.';
            }
            if (! is_array($persona) || trim((string) ($persona['cuenta_banco'] ?? '')) === '') {
                $errores[] = 'A ' . $nombre . ' le falta la cuenta del banco. Se anota en Usuarios.';
            }
            if ($chile && (! is_array($persona) || ! BancosChile::existe((string) ($persona['banco_destino'] ?? '')))) {
                $errores[] = 'A ' . $nombre . ' le falta el banco de destino. Se anota en Usuarios.';
            }
        }
        if ($errores !== []) {
            return ['ok' => false, 'errores' => $errores];
        }
        $avisos = [];
        foreach ($this->repetidas($empresaId, $anio, $mes) as $repetida) {
            $persona = $personas[(int) $repetida['usuario_id']] ?? null;
            $nombre = is_array($persona) ? (string) $persona['nombre'] : 'Una persona';
            $avisos[] = 'La solicitud de ' . $nombre . ' por ' . $repetida['motivo'] . ' está repetida y no entra a la planilla.';
        }
        $ahora = date('Y-m-d H:i:s');
        $db = db_connect();
        $db->transException(true)->transStart();
        $db->table('nominas')->insert([
            'empresa_id' => $empresaId,
            'anio'       => $anio,
            'mes'        => $mes,
            'medio'      => 'banco',
            'estado'       => 'en_banco',
            'erp_ref'      => '',
            'cuenta_cargo' => '',
            'creada'       => $ahora,
            'consumida'  => null,
        ]);
        $id = (int) $db->insertID();
        foreach ($pendientes as $solicitud) {
            $persona = $personas[(int) $solicitud['usuario_id']];
            $db->table('nomina_lineas')->insert([
                'nomina_id'    => $id,
                'solicitud_id' => (int) $solicitud['id'],
                'usuario_id'   => (int) $solicitud['usuario_id'],
                'nombre'       => (string) $persona['nombre'],
                'rut'           => (string) $persona['id_fiscal'],
                'cuenta_banco'  => (string) $persona['cuenta_banco'],
                'banco_destino' => (string) ($persona['banco_destino'] ?? ''),
                'motivo'       => (string) $solicitud['motivo'],
                'monto'        => $solicitud['monto'],
                'moneda'       => (string) $solicitud['moneda'],
            ]);
        }
        $db->transComplete();

        return ['ok' => true, 'errores' => [], 'avisos' => $avisos, 'id' => $id];
    }

    /**
     * Junta las solicitudes de quienes tienen billetera. No paga por el banco
     * ni abre el fondo: eso lo confirma la consulta a la API.
     *
     * @return array{ok: bool, errores: list<string>, id?: int}
     */
    public function cerrarGlobal(int $empresaId, int $anio, int $mes): array
    {
        if ($mes < 1 || $mes > 12) {
            return ['ok' => false, 'errores' => ['Elige un mes.']];
        }
        $pendientes = $this->pendientesGlobal($empresaId, $anio, $mes);
        if ($pendientes === []) {
            return ['ok' => false, 'errores' => ['No hay solicitudes aceptadas de personas con billetera Global66.']];
        }
        $personas = [];
        foreach (model(UsuarioModel::class)->where('empresa_id', $empresaId)->findAll() as $persona) {
            $personas[(int) $persona['id']] = $persona;
        }
        $ahora = date('Y-m-d H:i:s');
        $db = db_connect();
        $db->transException(true)->transStart();
        $db->table('nominas')->insert([
            'empresa_id'   => $empresaId,
            'anio'         => $anio,
            'mes'          => $mes,
            'medio'        => 'global',
            'estado'       => 'en_global',
            'erp_ref'      => '',
            'cuenta_cargo' => '',
            'creada'       => $ahora,
            'consumida'    => null,
        ]);
        $id = (int) $db->insertID();
        foreach ($pendientes as $solicitud) {
            $persona = $personas[(int) $solicitud['usuario_id']] ?? null;
            $db->table('nomina_lineas')->insert([
                'nomina_id'     => $id,
                'solicitud_id'  => (int) $solicitud['id'],
                'usuario_id'    => (int) $solicitud['usuario_id'],
                'nombre'        => is_array($persona) ? (string) $persona['nombre'] : '',
                'rut'           => is_array($persona) ? (string) ($persona['id_fiscal'] ?? '') : '',
                'cuenta_banco'  => '',
                'banco_destino' => '',
                'billetera'     => (string) $solicitud['billetera'],
                'track_id'      => '',
                'motivo'        => (string) $solicitud['motivo'],
                'monto'         => $solicitud['monto'],
                'moneda'        => (string) $solicitud['moneda'],
            ]);
        }
        $db->transComplete();

        return ['ok' => true, 'errores' => [], 'id' => $id];
    }

    /**
     * Cada abono pagado, del mismo monto, confirma el fondo de esa billetera.
     *
     * @param array<string, list<array<string, mixed>>> $movimientosPorBilletera
     *
     * @return array{ok: bool, errores: list<string>, avisos: list<string>, validadas: int, total: int}
     */
    public function validar(int $empresaId, int $id, array $movimientosPorBilletera): array
    {
        $nomina = $this->una($empresaId, $id);
        if ($nomina === null || (string) ($nomina['medio'] ?? 'banco') !== 'global') {
            return ['ok' => false, 'errores' => ['Esa nómina no es de Global66.'], 'avisos' => [], 'validadas' => 0, 'total' => 0];
        }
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
        $cuentas = new CuentaGlobal();
        $avisos = [];
        $validadas = 0;
        foreach ($nomina['lineas'] as $linea) {
            if (trim((string) ($linea['track_id'] ?? '')) !== '') {
                $validadas++;
                continue;
            }
            $billetera = (string) ($linea['billetera'] ?? '');
            $calce = $this->abonoQueCalza($movimientosPorBilletera[$billetera] ?? [], (float) $linea['monto'], (string) $linea['moneda'], $usados);
            if ($calce === null) {
                $avisos[] = 'A ' . $linea['nombre'] . ' todavía no le llega el abono de ' . $linea['motivo'] . ' en la billetera ' . $billetera . '.';
                continue;
            }
            $fondoId = $cuentas->entregarPorTraspaso($empresaId, (int) $linea['usuario_id'], (float) $linea['monto'], (string) $linea['moneda'], $calce['track'], (int) $linea['solicitud_id']);
            if ($fondoId === null) {
                $avisos[] = 'El abono de ' . $linea['nombre'] . ' no calza con una solicitud aceptada.';
                continue;
            }
            db_connect()->table('nomina_lineas')->where('id', $linea['id'])->update(['track_id' => $calce['track']]);
            db_connect()->table('movimientos_medio')
                ->where('empresa_id', $empresaId)
                ->where('proveedor', 'global66')
                ->where('externo_id', 'g66-mov-' . $calce['movimiento'])
                ->update(['estado' => 'en_cuenta', 'fondo_id' => $fondoId]);
            $usados[$calce['track']] = true;
            $usados[$calce['movimiento']] = true;
            $validadas++;
        }
        $total = count($nomina['lineas']);
        if ($total > 0 && $validadas === $total) {
            db_connect()->table('nominas')->where('id', $id)->update(['estado' => 'validada']);
        }

        return ['ok' => true, 'errores' => [], 'avisos' => $avisos, 'validadas' => $validadas, 'total' => $total];
    }

    /**
     * @return array{ok: bool, errores: list<string>, nomina?: array<string, mixed>}
     */
    public function consumir(int $empresaId, int $id, string $referencia): array
    {
        $referencia = trim($referencia);
        if ($referencia === '' || strlen($referencia) > 120) {
            return ['ok' => false, 'errores' => ['Escribe la referencia con la que el ERP guardó la nómina.']];
        }
        $nomina = $this->una($empresaId, $id);
        if ($nomina === null) {
            return ['ok' => false, 'errores' => ['No encontramos esa nómina.']];
        }
        if ((string) $nomina['estado'] === 'confirmada') {
            if ((string) $nomina['erp_ref'] === $referencia) {
                return ['ok' => true, 'errores' => [], 'nomina' => $nomina];
            }

            return ['ok' => false, 'errores' => ['Esa nómina ya fue registrada por el banco.']];
        }
        if (! in_array((string) $nomina['estado'], ['en_banco', 'cerrada', 'ratificada'], true)) {
            return ['ok' => false, 'errores' => ['La nómina se registra cuando ya está creada en el banco.']];
        }
        $entrega = $this->entregarLineas($nomina);
        if (! $entrega['ok']) {
            return $entrega;
        }
        db_connect()->table('nominas')->where('id', $id)->update([
            'estado'    => 'confirmada',
            'erp_ref'   => $referencia,
            'consumida' => date('Y-m-d H:i:s'),
        ]);
        $tomada = $this->una($empresaId, $id);

        return is_array($tomada)
            ? ['ok' => true, 'errores' => [], 'nomina' => $tomada]
            : ['ok' => false, 'errores' => ['No encontramos esa nómina.']];
    }

    /**
     * El archivo de la nómina no entrega el dinero. Ratificar abre el fondo por rendir.
     *
     * @return array{ok: bool, errores: list<string>}
     */
    public function ratificar(int $empresaId, int $id): array
    {
        $nomina = $this->una($empresaId, $id);
        if ($nomina === null) {
            return ['ok' => false, 'errores' => ['No encontramos esa nómina.']];
        }
        if ((string) ($nomina['medio'] ?? 'banco') === 'global') {
            return ['ok' => false, 'errores' => ['La nómina Global se ratifica cuando la API confirma el abono.']];
        }
        if (! in_array((string) $nomina['estado'], ['en_banco', 'cerrada'], true)) {
            return ['ok' => false, 'errores' => ['Esta nómina ya está ratificada.']];
        }
        $entrega = $this->entregarLineas($nomina);
        if (! $entrega['ok']) {
            return $entrega;
        }
        db_connect()->table('nominas')->where('id', $id)->update(['estado' => 'ratificada']);

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @param array<string, mixed> $nomina
     *
     * @return array{ok: bool, errores: list<string>}
     */
    private function entregarLineas(array $nomina): array
    {
        if ((string) ($nomina['medio'] ?? 'banco') === 'global') {
            return ['ok' => true, 'errores' => []];
        }
        foreach ($nomina['lineas'] as $linea) {
            $solicitud = model(SolicitudModel::class)->find((int) $linea['solicitud_id']);
            if (! is_array($solicitud) || (string) $solicitud['estado'] === 'entregada') {
                continue;
            }
            if ((string) $solicitud['estado'] !== 'aceptada') {
                return ['ok' => false, 'errores' => ['Una solicitud de la nómina ya no está aceptada.']];
            }
        }
        $ahora = date('Y-m-d H:i:s');
        $db = db_connect();
        $db->transException(true)->transStart();
        foreach ($nomina['lineas'] as $linea) {
            $solicitud = model(SolicitudModel::class)->find((int) $linea['solicitud_id']);
            if (! is_array($solicitud) || (string) $solicitud['estado'] === 'entregada') {
                continue;
            }
            $existe = $db->table('fondos')->where('solicitud_id', (int) $solicitud['id'])->countAllResults();
            if ($existe === 0) {
                $db->table('fondos')->insert([
                    'empresa_id'   => $solicitud['empresa_id'],
                    'usuario_id'   => (int) $solicitud['usuario_id'],
                    'solicitud_id' => (int) $solicitud['id'],
                    'motivo'       => (string) $solicitud['motivo'],
                    'monto'        => $solicitud['monto'],
                    'saldo'        => $solicitud['monto'],
                    'moneda'       => (string) $solicitud['moneda'],
                    'estado'       => 'abierto',
                    'medio'        => 'banco',
                    'creado'       => $ahora,
                ]);
            }
            model(SolicitudModel::class)->update($solicitud['id'], [
                'estado'    => 'entregada',
                'medio'     => 'banco',
                'entregada' => $ahora,
            ]);
        }
        $db->transComplete();

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @return list<array{anio: int, mes: int}>
     */
    public function mesesSinRatificar(int $empresaId, int $anio, int $mes): array
    {
        $filas = db_connect()->table('nominas')
            ->select('anio, mes, medio, estado')
            ->where('empresa_id', $empresaId)
            ->whereIn('estado', ['en_banco', 'cerrada'])
            ->orderBy('anio', 'ASC')
            ->orderBy('mes', 'ASC')
            ->get()
            ->getResultArray();
        $salida = [];
        $vistos = [];
        foreach ($filas as $fila) {
            if ((string) ($fila['medio'] ?? 'banco') === 'global') {
                continue;
            }
            if ((int) $fila['anio'] === $anio && (int) $fila['mes'] === $mes) {
                continue;
            }
            $clave = (int) $fila['anio'] . '-' . (int) $fila['mes'];
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $salida[] = ['anio' => (int) $fila['anio'], 'mes' => (int) $fila['mes']];
        }

        return $salida;
    }

    /**
     * @return array{ok: bool, errores: list<string>, contenido: string, nombre: string}
     */
    public function archivo(int $empresaId, int $id): array
    {
        $nomina = $this->una($empresaId, $id);
        if ($nomina === null) {
            return ['ok' => false, 'errores' => ['No encontramos esa nómina.'], 'contenido' => '', 'nombre' => ''];
        }
        if ((string) ($nomina['medio'] ?? 'banco') === 'global') {
            return ['ok' => false, 'errores' => ['Esta nómina es de Global66. No se descarga para el banco.'], 'contenido' => '', 'nombre' => ''];
        }
        $empresa = model(EmpresaModel::class)->find($empresaId);
        if (! is_array($empresa) || (string) $empresa['pais'] !== 'CL') {
            return ['ok' => false, 'errores' => ['El archivo de Pago de Nómina en Línea está definido para Chile.'], 'contenido' => '', 'nombre' => ''];
        }
        $correos = [];
        foreach (model(UsuarioModel::class)->where('empresa_id', $empresaId)->findAll() as $persona) {
            $correos[(int) $persona['id']] = (string) $persona['email'];
        }

        return NominaBci::texto($nomina, $correos);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function pendientes(int $empresaId, int $anio, int $mes): array
    {
        return $this->clasificar($empresaId, $this->pendientesMes($empresaId, $anio, $mes))['banco'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function pendientesGlobal(int $empresaId, int $anio, int $mes): array
    {
        return $this->clasificar($empresaId, $this->pendientesMes($empresaId, $anio, $mes))['global'];
    }

    /**
     * @param list<array<string, mixed>> $solicitudes
     *
     * @return array{banco: list<array<string, mixed>>, global: list<array<string, mixed>>, mano: list<array<string, mixed>>}
     */
    private function clasificar(int $empresaId, array $solicitudes): array
    {
        $billeteras = $this->billeteras($empresaId);
        $personas = [];
        foreach (model(UsuarioModel::class)->where('empresa_id', $empresaId)->findAll() as $persona) {
            $personas[(int) $persona['id']] = $persona;
        }
        $banco = [];
        $global = [];
        $mano = [];
        foreach ($solicitudes as $solicitud) {
            $persona = $personas[(int) $solicitud['usuario_id']] ?? [];
            $exclusiva = is_array($persona) && EntregaFondos::exclusiva($persona);
            $forzado = $exclusiva ? EntregaFondos::modo($persona) : '';
            $medio = (string) ($solicitud['medio'] ?? '');
            $billetera = $billeteras[(int) $solicitud['usuario_id']] ?? '';
            if ($forzado !== '') {
                $destino = $forzado;
            } elseif (isset(EntregaFondos::MODOS[$medio])) {
                $destino = $medio;
            } else {
                continue;
            }
            if ($destino === 'global') {
                if ($billetera === '') {
                    continue;
                }
                $solicitud['billetera'] = $billetera;
                $global[] = $solicitud;
                continue;
            }
            if ($destino === 'mano') {
                $mano[] = $solicitud;
                continue;
            }
            $banco[] = $solicitud;
        }

        return ['banco' => $banco, 'global' => $global, 'mano' => $mano];
    }

    /**
     * @return array<int, string>
     */
    public function billeterasDe(int $empresaId): array
    {
        return $this->billeteras($empresaId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pendientesMes(int $empresaId, int $anio, int $mes): array
    {
        [$entran] = $this->separar($this->aceptadas($empresaId, $anio, $mes));

        return $entran;
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    private function sinBilletera(int $empresaId, array $items): array
    {
        $billeteras = $this->billeteras($empresaId);

        return array_values(array_filter(
            $items,
            static fn (array $item): bool => ($billeteras[(int) $item['usuario_id']] ?? '') === '',
        ));
    }

    /**
     * @return array<int, string>
     */
    private function billeteras(int $empresaId): array
    {
        $salida = [];
        foreach (model(TarjetaModel::class)->where('empresa_id', $empresaId)->where('emisor', 'global66')->where('activa', 1)->findAll() as $tarjeta) {
            $titular = (int) ($tarjeta['titular_id'] ?? 0);
            $billetera = trim((string) ($tarjeta['billetera'] ?? ''));
            if ($titular > 0 && $billetera !== '') {
                $salida[$titular] = $billetera;
            }
        }

        return $salida;
    }

    /**
     * @param list<array<string, mixed>> $movimientos
     * @param array<string, true>        $usados
     *
     * @return array{track: string, movimiento: string}|null
     */
    private function abonoQueCalza(array $movimientos, float $monto, string $moneda, array $usados): ?array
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
            if (strtoupper((string) ($movimiento['status'] ?? '')) !== 'PAID') {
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
     * @return list<array<string, mixed>>
     */
    public function repetidas(int $empresaId, int $anio, int $mes): array
    {
        [, $fuera] = $this->separar($this->aceptadas($empresaId, $anio, $mes));

        return $fuera;
    }

    /**
     * @return list<array{id: int, usuario_id: int, motivo: string, monto: float, moneda: string, estado: string, nombre: string}>
     */
    public function tablero(int $empresaId, int $anio, int $mes): array
    {
        [$desde, $hasta] = $this->limites($anio, $mes);
        $nombres = [];
        foreach (model(UsuarioModel::class)->where('empresa_id', $empresaId)->findAll() as $persona) {
            $nombres[(int) $persona['id']] = (string) $persona['nombre'];
        }
        $enNomina = [];
        $lineas = db_connect()->table('nomina_lineas')
            ->select('nomina_lineas.solicitud_id, nominas.estado, nominas.id')
            ->join('nominas', 'nominas.id = nomina_lineas.nomina_id')
            ->where('nominas.empresa_id', $empresaId)
            ->orderBy('nominas.id', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($lineas as $linea) {
            $enNomina[(int) $linea['solicitud_id']] = (string) $linea['estado'];
        }
        $filas = [];
        $solicitudes = model(SolicitudModel::class)
            ->where('empresa_id', $empresaId)
            ->whereIn('estado', ['aceptada', 'entregada'])
            ->where("COALESCE(resuelta, creada) >= '" . $desde . "'", null, false)
            ->where("COALESCE(resuelta, creada) < '" . $hasta . "'", null, false)
            ->orderBy('id', 'ASC')
            ->findAll();
        foreach ($solicitudes as $solicitud) {
            $estadoNomina = $enNomina[(int) $solicitud['id']] ?? '';
            if (in_array($estadoNomina, ['confirmada', 'consumida', 'validada', 'ratificada'], true)) {
                $pago = 'pagado';
            } elseif ($estadoNomina !== '') {
                $pago = 'en_proceso';
            } elseif ((string) $solicitud['estado'] === 'aceptada') {
                $pago = 'pendiente';
            } else {
                $pago = 'pagado';
            }
            $filas[] = [
                'id'         => (int) $solicitud['id'],
                'usuario_id' => (int) $solicitud['usuario_id'],
                'nombre'     => $nombres[(int) $solicitud['usuario_id']] ?? '',
                'motivo'     => (string) $solicitud['motivo'],
                'monto'      => (float) $solicitud['monto'],
                'moneda'     => (string) $solicitud['moneda'],
                'estado'     => $pago,
            ];
        }

        return $filas;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function aceptadas(int $empresaId, int $anio, int $mes): array
    {
        [$desde, $hasta] = $this->limites($anio, $mes);
        $ocupadas = array_map(
            static fn (array $fila): int => (int) $fila['solicitud_id'],
            db_connect()->table('nomina_lineas')
                ->select('nomina_lineas.solicitud_id')
                ->join('nominas', 'nominas.id = nomina_lineas.nomina_id')
                ->where('nominas.empresa_id', $empresaId)
                ->get()
                ->getResultArray(),
        );
        $items = model(SolicitudModel::class)
            ->where('empresa_id', $empresaId)
            ->where('estado', 'aceptada')
            ->where("COALESCE(resuelta, creada) >= '" . $desde . "'", null, false)
            ->where("COALESCE(resuelta, creada) < '" . $hasta . "'", null, false)
            ->orderBy('id', 'ASC')
            ->findAll();

        return array_values(array_filter(
            $items,
            static fn (array $item): bool => ! in_array((int) $item['id'], $ocupadas, true),
        ));
    }

    /**
     * Solicitudes aceptadas que siguen sin nómina y que quedaron fuera del mes elegido.
     *
     * @return list<array{anio: int, mes: int, cantidad: int}>
     */
    public function atrasadas(int $empresaId, int $anio, int $mes): array
    {
        [$desde, $hasta] = $this->limites($anio, $mes);
        $ocupadas = array_map(
            static fn (array $fila): int => (int) $fila['solicitud_id'],
            db_connect()->table('nomina_lineas')
                ->select('nomina_lineas.solicitud_id')
                ->join('nominas', 'nominas.id = nomina_lineas.nomina_id')
                ->where('nominas.empresa_id', $empresaId)
                ->get()
                ->getResultArray(),
        );
        $grupos = [];
        $items = model(SolicitudModel::class)
            ->where('empresa_id', $empresaId)
            ->where('estado', 'aceptada')
            ->orderBy('id', 'ASC')
            ->findAll();
        foreach ($items as $item) {
            if (in_array((int) $item['id'], $ocupadas, true)) {
                continue;
            }
            $fecha = (string) ($item['resuelta'] ?? '') !== '' ? (string) $item['resuelta'] : (string) $item['creada'];
            if ($fecha >= $desde && $fecha < $hasta) {
                continue;
            }
            $clave = substr($fecha, 0, 7);
            $grupos[$clave] = ($grupos[$clave] ?? 0) + 1;
        }
        ksort($grupos);
        $salida = [];
        foreach ($grupos as $clave => $cantidad) {
            $salida[] = ['anio' => (int) substr((string) $clave, 0, 4), 'mes' => (int) substr((string) $clave, 5, 2), 'cantidad' => $cantidad];
        }

        return $salida;
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function separar(array $items): array
    {
        $vistos = [];
        $entran = [];
        $fuera = [];
        foreach ($items as $item) {
            $clave = (int) $item['usuario_id'] . '|' . number_format((float) $item['monto'], 2, '.', '') . '|' . Montos::texto((string) $item['motivo']);
            if (isset($vistos[$clave])) {
                $fuera[] = $item;
                continue;
            }
            $vistos[$clave] = true;
            $entran[] = $item;
        }

        return [$entran, $fuera];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function cerradas(int $empresaId): array
    {
        $nominas = db_connect()->table('nominas')
            ->where('empresa_id', $empresaId)
            ->whereIn('estado', ['en_banco', 'cerrada', 'ratificada'])
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($nominas as &$nomina) {
            $completa = $this->una($empresaId, (int) $nomina['id']);
            if (is_array($completa)) {
                $nomina = $completa;
            }
        }
        unset($nomina);

        return $nominas;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function delMes(int $empresaId, int $anio, int $mes, ?string $estado = null): array
    {
        $consulta = db_connect()->table('nominas')
            ->where('empresa_id', $empresaId)
            ->where('anio', $anio)
            ->where('mes', $mes)
            ->orderBy('id', 'ASC');
        if ($estado !== null) {
            $consulta->where('estado', $estado);
        }
        $nominas = $consulta->get()->getResultArray();
        foreach ($nominas as &$nomina) {
            $nomina['lineas'] = db_connect()->table('nomina_lineas')
                ->where('nomina_id', $nomina['id'])
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();
        }
        unset($nomina);

        return $nominas;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function una(int $empresaId, int $id): ?array
    {
        $nomina = db_connect()->table('nominas')
            ->where('empresa_id', $empresaId)
            ->where('id', $id)
            ->get()
            ->getRowArray();
        if (! is_array($nomina)) {
            return null;
        }
        $nomina['banco'] = $this->bancoDeLaEmpresa($empresaId);
        $nomina['lineas'] = db_connect()->table('nomina_lineas')
            ->where('nomina_id', $id)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        return $nomina;
    }

    private function bancoDeLaEmpresa(int $empresaId): string
    {
        $empresa = db_connect()->table('empresas')->select('preasiento_salida_id')->where('id', $empresaId)->get()->getRowArray();
        $cuentaId = (int) ($empresa['preasiento_salida_id'] ?? 0);
        if ($cuentaId < 1) {
            return '';
        }
        $cuenta = db_connect()->table('cuentas')->select('codigo')->where('id', $cuentaId)->get()->getRowArray();

        return is_array($cuenta) ? (string) $cuenta['codigo'] : '';
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function limites(int $anio, int $mes): array
    {
        $desde = sprintf('%04d-%02d-01 00:00:00', $anio, $mes);
        $hasta = date('Y-m-d 00:00:00', strtotime($desde . ' +1 month'));

        return [$desde, $hasta];
    }
}
