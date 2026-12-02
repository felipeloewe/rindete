<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AceptadorModel;
use App\Models\CategoriaModel;
use App\Models\FondoModel;
use App\Models\RendicionModel;
use App\Models\SolicitudModel;
use App\Models\UsuarioModel;

class SolicitudServicio
{
    /**
     * @param array<string, mixed> $usuario
     * @param array<string, mixed> $empresa
     *
     * @return array{ok: bool, errores: list<string>, solicitud?: array<string, mixed>}
     */
    public function pedir(array $usuario, array $empresa, string $motivo, string $montoTexto, int $categoriaId = 0, string $descripcion = '', int $paraId = 0): array
    {
        if (! Planes::esRendidor($usuario) && $paraId < 1) {
            return ['ok' => false, 'errores' => [Planes::SIN_MARCA]];
        }
        $titular = $usuario;
        if ($paraId > 0 && $paraId !== (int) $usuario['id']) {
            if (! Roles::cierraNomina($usuario)) {
                return ['ok' => false, 'errores' => ['El administrador crea el fondo de otra persona.']];
            }
            $otro = model(UsuarioModel::class)->find($paraId);
            if (! is_array($otro) || (int) $otro['empresa_id'] !== (int) $empresa['id']) {
                return ['ok' => false, 'errores' => ['Elige a la persona del fondo.']];
            }
            $titular = $otro;
        }
        $motivo = trim($motivo);
        $descripcion = trim($descripcion);
        $monto  = Montos::parse($montoTexto);
        if ($motivo === '' || strlen($motivo) > 180) {
            return ['ok' => false, 'errores' => ['Escribe el motivo del fondo.']];
        }
        if ($descripcion === '') {
            return ['ok' => false, 'errores' => ['Escribe la descripción del fondo.']];
        }
        if (mb_strlen($descripcion) > 100) {
            return ['ok' => false, 'errores' => ['La descripción admite hasta 100 caracteres.']];
        }
        if ($monto === null || $monto <= 0) {
            return ['ok' => false, 'errores' => ['El monto tiene que ser mayor que cero.']];
        }
        if ($categoriaId > 0) {
            $categoria = model(CategoriaModel::class)->find($categoriaId);
            if (! is_array($categoria) || (int) $categoria['empresa_id'] !== (int) $empresa['id'] || (int) $categoria['activa'] !== 1) {
                return ['ok' => false, 'errores' => ['Elige un gasto activo de la empresa.']];
            }
        } else {
            $categoriaId = 0;
        }

        $ahora    = date('Y-m-d H:i:s');
        $detencion = $this->detencion($titular, $empresa, $categoriaId, $monto);
        $limite = EntregaFondos::limite($titular, $empresa);
        $supera = $limite > 0 && $monto > $limite;
        $cola     = ($detencion === '' && ! $supera && $limite <= 0) ? $this->cola((int) $empresa['id']) : [];
        $primero  = $cola[0] ?? null;
        $estado   = 'aceptada';
        if ($detencion !== '') {
            $estado = 'detenida';
        } elseif ($supera) {
            $estado = 'en_aprobacion';
        } elseif ($limite <= 0 && is_array($primero)) {
            $estado = 'en_aceptacion';
        }
        $id = model(SolicitudModel::class)->insert([
            'empresa_id'       => (int) $empresa['id'],
            'usuario_id'       => (int) $titular['id'],
            'categoria_id'     => $categoriaId,
            'motivo'           => $motivo,
            'descripcion'      => $descripcion,
            'monto'            => $monto,
            'moneda'           => (string) (Paises::pais((string) $empresa['pais'])['moneda'] ?? 'USD'),
            'estado'           => $estado,
            'detalle'          => $detencion,
            'turno_usuario_id' => is_array($primero) ? (int) $primero['usuario_id'] : null,
            'turno_orden'      => is_array($primero) ? (int) $primero['orden'] : 0,
            'creada'           => $ahora,
            'resuelta'         => $estado === 'en_aceptacion' ? null : $ahora,
            'entregada'        => null,
        ], true);
        $solicitud = model(SolicitudModel::class)->find($id);

        return is_array($solicitud)
            ? ['ok' => true, 'errores' => [], 'solicitud' => $solicitud]
            : ['ok' => false, 'errores' => ['No pudimos guardar la solicitud.']];
    }

    /**
     * @param array<string, mixed> $solicitud
     * @param array<string, mixed> $actor
     *
     * @return array{ok: bool, errores: list<string>, solicitud?: array<string, mixed>}
     */
    public function aceptar(array $solicitud, array $actor): array
    {
        if ((string) $solicitud['estado'] !== 'en_aceptacion' || (int) $solicitud['turno_usuario_id'] !== (int) $actor['id']) {
            return ['ok' => false, 'errores' => ['Esta solicitud no está en tu turno.']];
        }
        $siguiente = $this->siguiente($solicitud);
        if ($siguiente === false) {
            return ['ok' => false, 'errores' => ['El flujo cambió. La solicitud espera a que se vuelva a armar el orden.']];
        }
        $ahora = date('Y-m-d H:i:s');
        db_connect()->table('solicitud_pasos')->insert([
            'solicitud_id' => $solicitud['id'],
            'usuario_id'   => $actor['id'],
            'orden'        => $solicitud['turno_orden'],
            'decision'     => 'aceptada',
            'detalle'      => '',
            'creada'       => $ahora,
        ]);
        $datos = is_array($siguiente)
            ? [
                'estado'           => 'en_aceptacion',
                'turno_usuario_id' => (int) $siguiente['usuario_id'],
                'turno_orden'      => (int) $siguiente['orden'],
                'resuelta'         => null,
            ]
            : [
                'estado'           => 'aceptada',
                'turno_usuario_id' => null,
                'turno_orden'      => 0,
                'detalle'          => '',
                'resuelta'         => $ahora,
            ];
        model(SolicitudModel::class)->update($solicitud['id'], $datos);

        return $this->leida((int) $solicitud['id']);
    }

    /**
     * @param array<string, mixed> $solicitud
     * @param array<string, mixed> $actor
     *
     * @return array{ok: bool, errores: list<string>, solicitud?: array<string, mixed>}
     */
    public function rechazar(array $solicitud, array $actor, string $detalle): array
    {
        if ((string) $solicitud['estado'] !== 'en_aceptacion' || (int) $solicitud['turno_usuario_id'] !== (int) $actor['id']) {
            return ['ok' => false, 'errores' => ['Esta solicitud no está en tu turno.']];
        }
        $detalle = mb_substr(trim($detalle), 0, 180);
        if ($detalle === '') {
            $detalle = 'Rechazada en el flujo de aceptación.';
        }
        $ahora = date('Y-m-d H:i:s');
        db_connect()->table('solicitud_pasos')->insert([
            'solicitud_id' => $solicitud['id'],
            'usuario_id'   => $actor['id'],
            'orden'        => $solicitud['turno_orden'],
            'decision'     => 'rechazada',
            'detalle'      => $detalle,
            'creada'       => $ahora,
        ]);
        model(SolicitudModel::class)->update($solicitud['id'], [
            'estado'           => 'rechazada',
            'detalle'          => $detalle,
            'turno_usuario_id' => null,
            'turno_orden'      => 0,
            'resuelta'         => $ahora,
        ]);

        return $this->leida((int) $solicitud['id']);
    }

    /**
     * @param array<string, mixed> $solicitud
     * @param array<string, mixed> $actor
     *
     * @return array{ok: bool, errores: list<string>, solicitud?: array<string, mixed>}
     */
    public function aprobar(array $solicitud, array $actor): array
    {
        if (! Roles::esAdministrador($actor) && ! Roles::cierraNomina($actor)) {
            return ['ok' => false, 'errores' => ['El administrador aprueba el fondo que supera el límite.']];
        }
        if ((string) $solicitud['estado'] !== 'en_aprobacion') {
            return ['ok' => false, 'errores' => ['Esa solicitud no está en aprobación.']];
        }
        model(SolicitudModel::class)->update($solicitud['id'], [
            'estado'           => 'aceptada',
            'turno_usuario_id' => null,
            'turno_orden'      => 0,
            'detalle'          => '',
            'resuelta'         => date('Y-m-d H:i:s'),
        ]);

        return $this->leida((int) $solicitud['id']);
    }

    /**
     * @param array<string, mixed> $solicitud
     * @param array<string, mixed> $actor
     *
     * @return array{ok: bool, errores: list<string>, solicitud?: array<string, mixed>}
     */
    public function entregar(array $solicitud, array $actor, string $medio = 'mano'): array
    {
        if (! Roles::cierraNomina($actor)) {
            return ['ok' => false, 'errores' => ['Tesorería entrega el fondo.']];
        }
        if ((string) $solicitud['estado'] !== 'aceptada') {
            return ['ok' => false, 'errores' => ['El fondo se entrega cuando la solicitud está aceptada.']];
        }
        if (! isset(EntregaFondos::MODOS[$medio])) {
            return ['ok' => false, 'errores' => ['Elige cómo se entrega el fondo.']];
        }
        $persona = model(UsuarioModel::class)->find((int) $solicitud['usuario_id']);
        if (! is_array($persona) || ! EntregaFondos::permite($persona, $medio)) {
            return ['ok' => false, 'errores' => ['Esa modalidad está bloqueada para esta persona.']];
        }
        $ahora = date('Y-m-d H:i:s');
        $db    = db_connect();
        $db->transException(true)->transStart();
        model(FondoModel::class)->insert([
            'empresa_id'   => $solicitud['empresa_id'],
            'usuario_id'   => $solicitud['usuario_id'],
            'solicitud_id' => $solicitud['id'],
            'motivo'       => $solicitud['motivo'],
            'monto'        => $solicitud['monto'],
            'saldo'        => $solicitud['monto'],
            'moneda'       => $solicitud['moneda'],
            'estado'       => 'abierto',
            'medio'        => $medio,
            'creado'       => $ahora,
        ]);
        model(SolicitudModel::class)->update($solicitud['id'], [
            'estado'    => 'entregada',
            'medio'     => $medio,
            'entregada' => $ahora,
        ]);
        $db->transComplete();

        return $this->leida((int) $solicitud['id']);
    }

    /**
     * Elige la modalidad. No entrega el dinero: eso lo hace la ratificación.
     *
     * @param array<string, mixed> $solicitud
     * @param array<string, mixed> $actor
     *
     * @return array{ok: bool, errores: list<string>, solicitud?: array<string, mixed>}
     */
    public function elegirMedio(array $solicitud, array $actor, string $medio): array
    {
        if (! Roles::cierraNomina($actor)) {
            return ['ok' => false, 'errores' => ['Tesorería elige la modalidad de entrega.']];
        }
        if ((string) $solicitud['estado'] !== 'aceptada') {
            return ['ok' => false, 'errores' => ['La modalidad se elige cuando la solicitud está aceptada y sin entregar.']];
        }
        if (! isset(EntregaFondos::MODOS[$medio])) {
            return ['ok' => false, 'errores' => ['Elige cómo se entrega el fondo.']];
        }
        $persona = model(UsuarioModel::class)->find((int) $solicitud['usuario_id']);
        if (! is_array($persona) || ! EntregaFondos::permite($persona, $medio)) {
            return ['ok' => false, 'errores' => ['Esa modalidad está bloqueada para esta persona.']];
        }
        if ($medio === 'global' && ! (new CuentaGlobal())->estaValidada((int) $solicitud['empresa_id'], (int) $solicitud['usuario_id'])) {
            return ['ok' => false, 'errores' => ['La tarjeta TD Global de esta persona no está validada. Se valida al asignarla en Usuarios.']];
        }
        $cerrada = $this->nominaCerrada((int) $solicitud['id']);
        if ($cerrada !== null) {
            return ['ok' => false, 'errores' => [$cerrada]];
        }
        $this->sacarDeNominaAbierta((int) $solicitud['id']);
        model(SolicitudModel::class)->update($solicitud['id'], ['medio' => $medio]);

        return $this->leida((int) $solicitud['id']);
    }

    /**
     * @param array<string, mixed> $solicitud
     * @param array<string, mixed> $actor
     */
    public function puedeDeshacerEntrega(array $solicitud, array $actor): bool
    {
        return $this->obstaculoEntrega($solicitud, $actor) === null;
    }

    /**
     * Vuelve una entrega a mano a solicitud aceptada, para que entre a la nómina.
     *
     * @param array<string, mixed> $solicitud
     * @param array<string, mixed> $actor
     *
     * @return array{ok: bool, errores: list<string>, solicitud?: array<string, mixed>}
     */
    public function deshacerEntrega(array $solicitud, array $actor): array
    {
        $obstaculo = $this->obstaculoEntrega($solicitud, $actor);
        if ($obstaculo !== null) {
            return ['ok' => false, 'errores' => [$obstaculo]];
        }
        $fondo = model(FondoModel::class)->where('solicitud_id', $solicitud['id'])->first();
        $db = db_connect();
        $db->transException(true)->transStart();
        if (is_array($fondo)) {
            model(FondoModel::class)->delete($fondo['id']);
        }
        $this->sacarDeNominaAbierta((int) $solicitud['id']);
        model(SolicitudModel::class)->update($solicitud['id'], [
            'estado'    => 'aceptada',
            'medio'     => '',
            'entregada' => null,
        ]);
        $db->transComplete();

        return $this->leida((int) $solicitud['id']);
    }

    private function nominaCerrada(int $solicitudId): ?string
    {
        $lineas = db_connect()->table('nomina_lineas')->where('solicitud_id', $solicitudId)->get()->getResultArray();
        foreach ($lineas as $linea) {
            $nomina = db_connect()->table('nominas')->where('id', (int) $linea['nomina_id'])->get()->getRowArray();
            if (! is_array($nomina)) {
                continue;
            }
            if (in_array((string) $nomina['estado'], ['confirmada', 'consumida', 'validada'], true)) {
                return 'El banco ya registró esta nómina. No se puede cambiar la entrega.';
            }
        }

        return null;
    }

    private function sacarDeNominaAbierta(int $solicitudId): void
    {
        $db = db_connect();
        $lineas = $db->table('nomina_lineas')->where('solicitud_id', $solicitudId)->get()->getResultArray();
        foreach ($lineas as $linea) {
            $nominaId = (int) $linea['nomina_id'];
            $nomina = $db->table('nominas')->where('id', $nominaId)->get()->getRowArray();
            if (is_array($nomina) && in_array((string) $nomina['estado'], ['confirmada', 'consumida', 'validada'], true)) {
                continue;
            }
            $db->table('nomina_lineas')->where('id', (int) $linea['id'])->delete();
            if ($nominaId > 0 && $db->table('nomina_lineas')->where('nomina_id', $nominaId)->countAllResults() === 0) {
                $db->table('nominas')->where('id', $nominaId)->delete();
            }
        }
    }

    /**
     * @param array<string, mixed> $solicitud
     * @param array<string, mixed> $actor
     */
    private function obstaculoEntrega(array $solicitud, array $actor): ?string
    {
        if (! Roles::cierraNomina($actor)) {
            return 'Tesorería deshace la entrega.';
        }
        if ((string) $solicitud['estado'] !== 'entregada') {
            return 'Solo se deshace una entrega que ya quedó marcada.';
        }
        $cerrada = $this->nominaCerrada((int) $solicitud['id']);
        if ($cerrada !== null) {
            return $cerrada;
        }
        $fondo = model(FondoModel::class)->where('solicitud_id', $solicitud['id'])->first();
        if (! is_array($fondo)) {
            return null;
        }
        if ((string) ($fondo['origen'] ?? '') !== '') {
            return 'Este fondo no salió de una solicitud. No se deshace desde aquí.';
        }
        if ((string) $fondo['estado'] !== 'abierto' || round((float) $fondo['saldo'], 2) !== round((float) $fondo['monto'], 2)) {
            return 'El fondo ya se usó. No se puede deshacer la entrega.';
        }
        $fondoId = (int) $fondo['id'];
        if (model(RendicionModel::class)->where('fondo_id', $fondoId)->countAllResults() > 0) {
            return 'Hay una rendición con este fondo. No se puede deshacer la entrega.';
        }
        if (db_connect()->table('cargos_tarjeta')->where('fondo_id', $fondoId)->countAllResults() > 0) {
            return 'Hay un cargo de tarjeta con este fondo. No se puede deshacer la entrega.';
        }
        if (db_connect()->table('caja_movimientos')->where('fondo_id', $fondoId)->countAllResults() > 0) {
            return 'Hay un movimiento de caja con este fondo. No se puede deshacer la entrega.';
        }

        return null;
    }

    /**
     * @param array<string, mixed> $usuario
     * @param array<string, mixed> $empresa
     */
    private function detencion(array $usuario, array $empresa, int $categoriaId, float $monto): string
    {
        if ($categoriaId > 0 && (int) ($empresa['detener_tipo'] ?? 1) === 1 && ! ParametrosBase::aceptado((int) $empresa['id'], (int) $usuario['id'], $categoriaId)) {
            return 'Ese gasto no está permitido para esta persona.';
        }
        if ((int) ($empresa['detener_habilitacion'] ?? 1) === 1 && (int) $usuario['activo'] !== 1) {
            return 'La persona no está habilitada.';
        }

        return '';
    }

    /**
     * La cola configurada. Si no hay nadie, acepta el administrador activo más antiguo.
     *
     * @return list<array<string, mixed>>
     */
    public function cola(int $empresaId): array
    {
        $cola = model(AceptadorModel::class)
            ->where('empresa_id', $empresaId)
            ->orderBy('orden', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
        if ($cola !== []) {
            return $cola;
        }
        $admin = model(UsuarioModel::class)
            ->where('empresa_id', $empresaId)
            ->where('rol', 'administrador')
            ->where('activo', 1)
            ->orderBy('id', 'ASC')
            ->first();
        if (! is_array($admin)) {
            return [];
        }

        return [[
            'usuario_id' => (int) $admin['id'],
            'orden'      => 0,
        ]];
    }

    /**
     * @param array<string, mixed> $solicitud
     *
     * @return array<string, mixed>|false|null
     */
    private function siguiente(array $solicitud): array|false|null
    {
        $pasado = false;
        foreach ($this->cola((int) $solicitud['empresa_id']) as $paso) {
            if (! $pasado) {
                if ((int) $paso['usuario_id'] === (int) $solicitud['turno_usuario_id'] && (int) $paso['orden'] === (int) $solicitud['turno_orden']) {
                    $pasado = true;
                }
                continue;
            }

            return $paso;
        }

        return $pasado ? null : false;
    }

    /**
     * @return array{ok: bool, errores: list<string>, solicitud?: array<string, mixed>}
     */
    private function leida(int $id): array
    {
        $solicitud = model(SolicitudModel::class)->find($id);

        return is_array($solicitud)
            ? ['ok' => true, 'errores' => [], 'solicitud' => $solicitud]
            : ['ok' => false, 'errores' => ['No encontramos la solicitud.']];
    }
}
