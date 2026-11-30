<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\CategoriaModel;
use App\Models\FondoModel;
use App\Models\GastoModel;
use App\Models\RendicionModel;
use App\Models\TarjetaModel;
use App\Models\UsuarioModel;

class TrazadorMedios
{
    /** @var array<string, string> */
    private const MACH = [
        'business-payment-completed' => 'Pago de comercio completado',
        'business-payment-expired'   => 'Pago de comercio expirado',
        'business-payment-failed'    => 'Pago de comercio fallido',
        'business-payment-reversed'  => 'Pago de comercio reversado',
        'business-refund-completed'  => 'Devolución de comercio completada',
        'business-refund-failed'     => 'Devolución de comercio fallida',
        'compensation-started'       => 'Compensación iniciada',
    ];

    /**
     * @param array<string, mixed> $cuerpo
     */
    public function global66(int $empresaId, array $cuerpo): void
    {
        $data = $cuerpo['data'] ?? null;
        if (is_array($data) && isset($data['transactionId'])) {
            $this->abonoGlobal($empresaId, $data);
        }
        $payload = $cuerpo['payload'] ?? null;
        if (is_array($payload) && isset($payload['transactionId'])) {
            $this->remesaGlobal($empresaId, $payload);
        }
    }

    /**
     * @param array<string, mixed> $cuerpo
     */
    public function mach(int $empresaId, array $cuerpo): void
    {
        $evento = (string) ($cuerpo['event_name'] ?? '');
        if ($evento === '' || ! isset(self::MACH[$evento])) {
            return;
        }
        $recurso = (string) ($cuerpo['event_resource_id'] ?? $cuerpo['resource_id'] ?? $cuerpo['event_upstream_id'] ?? '');
        if ($recurso === '') {
            return;
        }
        $devolucion = str_starts_with($evento, 'business-refund');
        $this->anotar($empresaId, 'mach', 'mach-' . $recurso, null, null, $devolucion ? 'cargo' : 'abono', 0.0, 'CLP', self::MACH[$evento], 'comercio', date('Y-m-d H:i:s'));
    }

    /**
     * @param list<array<string, mixed>> $movements
     */
    public function incorporar(int $empresaId, int $tarjetaId, array $movements): int
    {
        $tarjeta = $this->tarjeta($empresaId, $tarjetaId);
        if ($tarjeta === null || (string) $tarjeta['emisor'] !== 'global66') {
            return 0;
        }
        $nuevos = 0;
        foreach ($movements as $movimiento) {
            if (! is_array($movimiento) || ! isset($movimiento['id'])) {
                continue;
            }
            $tipo = strtoupper((string) ($movimiento['type'] ?? ''));
            $clase = strtoupper((string) ($movimiento['typeMovement'] ?? ''));
            $categoria = strtoupper((string) ($movimiento['category'] ?? ''));
            $sentido = ($clase === 'DEPOSIT' || $categoria === 'PAY_IN') ? 'abono' : 'cargo';
            $comision = str_contains($tipo, 'FEE') || $tipo === 'GMF_FEE';
            $cambio = $tipo === 'EXCHANGE';
            $pagado = strtoupper((string) ($movimiento['status'] ?? '')) === 'PAID';
            $estado = 'trazado';
            if ($sentido === 'cargo' && $pagado && ! $comision && ! $cambio && (int) $tarjeta['exclusiva'] === 1) {
                $estado = 'por_rendir';
            }
            $monto = abs((float) ($movimiento['amount'] ?? 0));
            if ($estado === 'por_rendir' && $monto <= 0) {
                $estado = 'trazado';
            }
            $detalle = trim((string) ($movimiento['comment'] ?? $movimiento['nameCommerce'] ?? $movimiento['type'] ?? 'Movimiento'));
            $clave = 'g66-mov-' . $movimiento['id'];
            $antes = $this->existe($empresaId, 'global66', $clave);
            $this->anotar(
                $empresaId,
                'global66',
                $clave,
                (int) $tarjeta['id'],
                $tarjeta['titular_id'] !== null ? (int) $tarjeta['titular_id'] : null,
                $sentido,
                $monto,
                $this->moneda((string) ($movimiento['currencyCode'] ?? 'CLP')),
                $detalle === '' ? 'Movimiento' : $detalle,
                $estado,
                $this->fecha((string) ($movimiento['date'] ?? '')),
            );
            if ($antes === null) {
                $nuevos++;
            }
        }

        return $nuevos;
    }

    /**
     * @return array{filas: list<array<string, mixed>>, categorias: list<array<string, mixed>>, fondos: array<int, list<array<string, mixed>>>}
     */
    public function estado(int $empresaId, int $anio, int $mes, ?int $usuarioId): array
    {
        [$desde, $hasta] = InformeServicio::limites($anio, $mes);
        $consulta = db_connect()->table('movimientos_medio')
            ->select('movimientos_medio.*, tarjetas.nombre AS tarjeta, tarjetas.ultimos4, tarjetas.exclusiva')
            ->join('tarjetas', 'tarjetas.id = movimientos_medio.tarjeta_id', 'left')
            ->where('movimientos_medio.empresa_id', $empresaId)
            ->where('ocurrido >=', $desde . ' 00:00:00')
            ->where('ocurrido <', $hasta . ' 00:00:00')
            ->orderBy('ocurrido', 'DESC');
        if ($usuarioId !== null) {
            $consulta->where('movimientos_medio.usuario_id', $usuarioId);
        }
        $filas = $consulta->get()->getResultArray();
        $nombres = (new Identidad())->nombres(array_map(static fn (array $fila): int => (int) ($fila['usuario_id'] ?? 0), $filas));
        foreach ($filas as $i => $fila) {
            $filas[$i]['persona'] = $nombres[(int) ($fila['usuario_id'] ?? 0)] ?? '';
        }

        $fondos = [];
        foreach (model(FondoModel::class)->where('empresa_id', $empresaId)->where('estado', 'abierto')->orderBy('id', 'ASC')->findAll() as $fondo) {
            if (in_array((string) ($fondo['origen'] ?? ''), ['tarjeta', 'caja'], true) || (int) ($fondo['solicitud_id'] ?? 0) < 1) {
                continue;
            }
            if ((float) $fondo['saldo'] <= 0) {
                continue;
            }
            $fondos[(int) $fondo['usuario_id']][] = $fondo;
        }

        return [
            'filas'      => $filas,
            'categorias' => model(CategoriaModel::class)->where('empresa_id', $empresaId)->orderBy('nombre', 'ASC')->findAll(),
            'fondos'     => $fondos,
        ];
    }

    /**
     * @param array<string, mixed> $usuario
     *
     * @return array{ok: bool, errores: list<string>, aviso: string}
     */
    public function rendir(array $usuario, int $empresaId, int $movimientoId, int $categoriaId, int $fondoId = 0): array
    {
        $fila = db_connect()->table('movimientos_medio')->where('empresa_id', $empresaId)->where('id', $movimientoId)->get()->getRowArray();
        if (! is_array($fila) || (string) $fila['estado'] !== 'por_rendir' || (string) $fila['sentido'] !== 'cargo') {
            return ['ok' => false, 'errores' => ['Ese movimiento no está pendiente de rendir.'], 'aviso' => ''];
        }
        $tarjeta = $this->tarjeta($empresaId, (int) $fila['tarjeta_id']);
        if ($tarjeta === null || (int) $tarjeta['exclusiva'] !== 1) {
            return ['ok' => false, 'errores' => ['La tarjeta de la empresa es la que entra sola a la rendición.'], 'aviso' => ''];
        }
        $titularId = (int) ($fila['usuario_id'] ?? 0);
        $esAdmin = ($usuario['rol'] ?? '') === 'administrador';
        if (! $esAdmin && (int) $usuario['id'] !== $titularId) {
            return ['ok' => false, 'errores' => ['Este movimiento lo rinde la persona de la tarjeta.'], 'aviso' => ''];
        }
        $titular = model(UsuarioModel::class)->find($titularId);
        if (! is_array($titular) || (int) $titular['empresa_id'] !== $empresaId) {
            return ['ok' => false, 'errores' => ['Este movimiento lo rinde la persona de la tarjeta.'], 'aviso' => ''];
        }
        $categoria = model(CategoriaModel::class)->find($categoriaId);
        if (! is_array($categoria) || (int) $categoria['empresa_id'] !== $empresaId || (int) $categoria['activa'] !== 1) {
            return ['ok' => false, 'errores' => ['Elige una categoría de la empresa.'], 'aviso' => ''];
        }
        $propias = db_connect()->table('tarjeta_categorias')->where('tarjeta_id', (int) $tarjeta['id'])->get()->getResultArray();
        $permitida = $propias === [];
        foreach ($propias as $propia) {
            if ((int) $propia['categoria_id'] === $categoriaId) {
                $permitida = true;
            }
        }
        if (! $permitida) {
            return ['ok' => false, 'errores' => ['Ese gasto no es de esta tarjeta.'], 'aviso' => ''];
        }
        $monto = round((float) $fila['monto'], 2);
        $tope = (float) $tarjeta['monto_aceptado'];
        if ($tope > 0 && $monto > $tope) {
            return ['ok' => false, 'errores' => ['Supera el monto aceptado de la tarjeta.'], 'aviso' => ''];
        }
        $elegido = $this->fondoParaCargo($empresaId, $titularId, $monto, $this->moneda((string) $fila['moneda']), $fondoId);
        if (! $elegido['ok']) {
            return ['ok' => false, 'errores' => $elegido['errores'], 'aviso' => ''];
        }
        $fondo = $elegido['fondo'];
        $motivo = trim((string) $fila['detalle']);
        $fecha = substr((string) $fila['ocurrido'], 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
            $fecha = date('Y-m-d');
        }
        $db = db_connect();
        $db->transException(true)->transStart();
        $rendicion = $this->rendicionAbierta($fondo);
        if (! $rendicion['ok']) {
            $db->transRollback();

            return ['ok' => false, 'errores' => $rendicion['errores'], 'aviso' => ''];
        }
        $gastoId = (int) model(GastoModel::class)->insert([
            'empresa_id'        => $empresaId,
            'usuario_id'        => $titularId,
            'rendicion_id'      => (int) $rendicion['id'],
            'categoria_id'      => $categoriaId,
            'concepto'          => mb_substr($motivo !== '' ? $motivo : 'Movimiento de la tarjeta', 0, 140),
            'proveedor'         => 'Global66',
            'fecha'             => $fecha,
            'monto'             => $monto,
            'moneda'            => $this->moneda((string) $fila['moneda']),
            'nota'              => mb_substr('Movimiento ' . (string) $fila['externo_id'], 0, 500),
            'comprobante'       => '',
            'estado'            => 'en_rendicion',
            'sin_comprobante'   => 1,
            'fiscal_incompleto' => 1,
            'creado'            => date('Y-m-d H:i:s'),
        ], true);
        model(FondoModel::class)->update($fondo['id'], [
            'saldo' => round((float) $fondo['saldo'] - $monto, 2),
        ]);
        $db->table('movimientos_medio')->where('id', $movimientoId)->update([
            'estado'   => 'en_rendicion',
            'fondo_id' => (int) $fondo['id'],
            'gasto_id' => $gastoId,
        ]);
        $db->transComplete();
        $gasto = model(GastoModel::class)->find($gastoId);
        if (is_array($gasto)) {
            PreAsiento::sincronizar($gasto);
        }

        return ['ok' => true, 'errores' => [], 'aviso' => ''];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function abonoGlobal(int $empresaId, array $data): void
    {
        $clave = 'g66-abono-' . $data['transactionId'];
        $ya = $this->existe($empresaId, 'global66', $clave);
        if (is_array($ya) && (string) $ya['estado'] === 'en_cuenta') {
            return;
        }
        $tarjeta = $this->porReferencia($empresaId, 'global66', (string) ($data['customerId'] ?? ''));
        $detalle = trim((string) ($data['thirdPartyClientName'] ?? 'Abono'));
        $estadoPago = (string) ($data['status'] ?? '');
        $moneda = $this->moneda((string) ($data['originCurrencyCode'] ?? 'CLP'));
        $track = trim((string) ($data['trackId'] ?? ''));
        if ($track === '') {
            $track = trim((string) ($data['transactionId'] ?? ''));
        }
        $estado = 'trazado';
        $fondoId = null;
        if (strtoupper($estadoPago) === 'REJECTED') {
            $detalle = 'Abono rechazado';
        } elseif ($tarjeta !== null && $tarjeta['titular_id'] !== null) {
            $cuentas = new CuentaGlobal();
            $titularId = (int) $tarjeta['titular_id'];
            $monto = (float) ($data['originAmount'] ?? 0);
            $fondoId = $cuentas->confirmarLlegada($empresaId, $titularId, $monto, $moneda, $track);
            if ($fondoId === null) {
                $fondoId = $cuentas->entregarPorTraspaso($empresaId, $titularId, $monto, $moneda, $track);
            }
            if ($fondoId === null) {
                $fondoId = $cuentas->porTrack($empresaId, $titularId, $track);
            }
            $estado = $fondoId !== null ? 'en_cuenta' : 'sin_nomina';
        }
        $this->anotar(
            $empresaId,
            'global66',
            $clave,
            $tarjeta === null ? null : (int) $tarjeta['id'],
            $tarjeta === null || $tarjeta['titular_id'] === null ? null : (int) $tarjeta['titular_id'],
            'abono',
            (float) ($data['originAmount'] ?? 0),
            $moneda,
            $detalle === '' ? 'Abono' : $detalle,
            $estado,
            date('Y-m-d H:i:s'),
            $fondoId,
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function remesaGlobal(int $empresaId, array $payload): void
    {
        $tarjeta = $this->porReferencia($empresaId, 'global66', (string) ($payload['customerId'] ?? ''));
        $status = strtolower((string) ($payload['status'] ?? ''));
        $monto = (float) ($payload['destinyAmount'] ?? $payload['originAmount'] ?? 0);
        $moneda = (string) ($payload['destinyCurrencyCode'] ?? $payload['originCurrencyCode'] ?? 'CLP');
        $detalle = trim((string) ($payload['purpose'] ?? 'Remesa'));
        $estado = 'trazado';
        if ($status === 'rejected') {
            $detalle = 'Remesa rechazada';
        } elseif ($status === 'successful' && $tarjeta !== null && (int) $tarjeta['exclusiva'] === 1 && $monto > 0) {
            $estado = 'por_rendir';
        }
        $clave = 'g66-remesa-' . $payload['transactionId'];
        $this->anotar(
            $empresaId,
            'global66',
            $clave,
            $tarjeta === null ? null : (int) $tarjeta['id'],
            $tarjeta === null || $tarjeta['titular_id'] === null ? null : (int) $tarjeta['titular_id'],
            'cargo',
            $monto,
            $this->moneda($moneda),
            $detalle === '' ? 'Remesa' : $detalle,
            $estado,
            $this->fecha((string) ($payload['createdAt'] ?? '')),
        );
    }

    /**
     * @return array{ok: bool, errores: list<string>, fondo?: array<string, mixed>}
     */
    private function fondoParaCargo(int $empresaId, int $usuarioId, float $monto, string $moneda, int $fondoId): array
    {
        $candidatos = [];
        foreach (model(FondoModel::class)->where('empresa_id', $empresaId)->where('usuario_id', $usuarioId)->where('estado', 'abierto')->orderBy('id', 'ASC')->findAll() as $fondo) {
            if (in_array((string) ($fondo['origen'] ?? ''), ['tarjeta', 'caja'], true) || (int) ($fondo['solicitud_id'] ?? 0) < 1) {
                continue;
            }
            if (strtoupper((string) $fondo['moneda']) !== $moneda || (float) $fondo['saldo'] + 0.009 < $monto) {
                continue;
            }
            $candidatos[] = $fondo;
        }
        if ($fondoId > 0) {
            foreach ($candidatos as $fondo) {
                if ((int) $fondo['id'] === $fondoId) {
                    return ['ok' => true, 'errores' => [], 'fondo' => $fondo];
                }
            }

            return ['ok' => false, 'errores' => ['Elige un fondo abierto con saldo para este cargo.']];
        }
        if (count($candidatos) === 1) {
            return ['ok' => true, 'errores' => [], 'fondo' => $candidatos[0]];
        }
        if ($candidatos === []) {
            return ['ok' => false, 'errores' => ['No hay un fondo abierto de esta persona para este cargo.']];
        }

        return ['ok' => false, 'errores' => ['Elige el fondo abierto.']];
    }

    /**
     * @param array<string, mixed> $fondo
     *
     * @return array{ok: bool, errores: list<string>, id?: int}
     */
    private function rendicionAbierta(array $fondo): array
    {
        $abierta = model(RendicionModel::class)->where('fondo_id', $fondo['id'])->where('estado', 'abierta')->first();
        if (is_array($abierta)) {
            return ['ok' => true, 'errores' => [], 'id' => (int) $abierta['id']];
        }
        $otra = model(RendicionModel::class)->where('fondo_id', $fondo['id'])->first();
        if (is_array($otra)) {
            return ['ok' => false, 'errores' => ['Ese fondo ya está en una rendición cerrada.']];
        }
        $id = (int) model(RendicionModel::class)->insert([
            'empresa_id'       => (int) $fondo['empresa_id'],
            'usuario_id'       => (int) $fondo['usuario_id'],
            'titulo'           => mb_substr((string) $fondo['motivo'], 0, 140),
            'nota'             => '',
            'estado'           => 'abierta',
            'creada'           => date('Y-m-d H:i:s'),
            'enviada'          => null,
            'origen'           => 'solicitud',
            'fondo_id'         => (int) $fondo['id'],
            'monto_por_rendir' => (float) $fondo['monto'],
            'monto_maximo'     => 0,
        ], true);

        return ['ok' => true, 'errores' => [], 'id' => $id];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function porReferencia(int $empresaId, string $emisor, string $referencia): ?array
    {
        $referencia = trim($referencia);
        if ($referencia === '') {
            return null;
        }
        $fila = model(TarjetaModel::class)
            ->where('empresa_id', $empresaId)
            ->where('emisor', $emisor)
            ->where('referencia', $referencia)
            ->where('activa', 1)
            ->first();

        return is_array($fila) ? $fila : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function tarjeta(int $empresaId, int $tarjetaId): ?array
    {
        $fila = model(TarjetaModel::class)->find($tarjetaId);

        return is_array($fila) && (int) $fila['empresa_id'] === $empresaId ? $fila : null;
    }

    private function anotar(
        int $empresaId,
        string $proveedor,
        string $externoId,
        ?int $tarjetaId,
        ?int $usuarioId,
        string $sentido,
        float $monto,
        string $moneda,
        string $detalle,
        string $estado,
        string $ocurrido,
        ?int $fondoId = null,
    ): void {
        $actual = $this->existe($empresaId, $proveedor, $externoId);
        $datos = [
            'tarjeta_id' => $tarjetaId,
            'usuario_id' => $usuarioId,
            'sentido'    => $sentido,
            'monto'      => $monto,
            'moneda'     => $moneda,
            'detalle'    => mb_substr($detalle, 0, 180),
            'estado'     => $estado,
        ];
        if ($fondoId !== null) {
            $datos['fondo_id'] = $fondoId;
        }
        if ($actual === null) {
            db_connect()->table('movimientos_medio')->insert($datos + [
                'empresa_id' => $empresaId,
                'proveedor'  => $proveedor,
                'externo_id' => mb_substr($externoId, 0, 80),
                'cargo_id'   => null,
                'ocurrido'   => $ocurrido,
            ]);

            return;
        }
        if (in_array((string) $actual['estado'], ['en_rendicion', 'comercio'], true)) {
            return;
        }
        if ((string) $actual['estado'] === 'por_rendir' && $estado !== 'por_rendir') {
            return;
        }
        db_connect()->table('movimientos_medio')->where('id', $actual['id'])->update($datos);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function existe(int $empresaId, string $proveedor, string $externoId): ?array
    {
        $fila = db_connect()->table('movimientos_medio')
            ->where('empresa_id', $empresaId)
            ->where('proveedor', $proveedor)
            ->where('externo_id', $externoId)
            ->get()
            ->getRowArray();

        return is_array($fila) ? $fila : null;
    }

    private function moneda(string $codigo): string
    {
        $codigo = strtoupper(substr(trim($codigo), 0, 3));

        return strlen($codigo) === 3 ? $codigo : 'CLP';
    }

    private function fecha(string $valor): string
    {
        $marca = strtotime($valor);

        return $marca === false ? date('Y-m-d H:i:s') : date('Y-m-d H:i:s', $marca);
    }
}
