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
