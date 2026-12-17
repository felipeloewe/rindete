<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\GastoReembolsoModel;
use App\Models\InstitucionModel;
use App\Models\ReembolsoModel;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Rendiciones del usuario hacia instituciones que no son la empresa del SaaS.
 * No escribe gastos, rendiciones ni preasientos de esa empresa.
 */
class ReembolsoServicio
{
    /**
     * @param array<string, mixed> $usuario
     *
     * @return array{ok: bool, errores: list<string>, id?: int}
     */
    public function institucion(array $usuario, string $nombre, string $nota): array
    {
        $nombre = trim($nombre);
        $nota   = trim($nota);
        if ($nombre === '' || strlen($nombre) > 140) {
            return ['ok' => false, 'errores' => ['Escribe el nombre de la institución.']];
        }
        if (strlen($nota) > 500) {
            return ['ok' => false, 'errores' => ['La nota es demasiado larga.']];
        }

        $id = model(InstitucionModel::class)->insert([
            'usuario_id' => (int) $usuario['id'],
            'nombre'     => $nombre,
            'nota'       => $nota,
            'creada'     => date('Y-m-d H:i:s'),
        ], true);

        return ['ok' => true, 'errores' => [], 'id' => (int) $id];
    }

    /**
     * @param array<string, mixed> $usuario
     * @param array<string, mixed> $institucion
     *
     * @return array{ok: bool, errores: list<string>}
     */
    public function renombrar(array $usuario, array $institucion, string $nombre, string $nota): array
    {
        if ((int) $institucion['usuario_id'] !== (int) $usuario['id']) {
            return ['ok' => false, 'errores' => ['Esa institución no es tuya.']];
        }
        $nombre = trim($nombre);
        $nota   = trim($nota);
        if ($nombre === '' || strlen($nombre) > 140) {
            return ['ok' => false, 'errores' => ['Escribe el nombre de la institución.']];
        }
        if (strlen($nota) > 500) {
            return ['ok' => false, 'errores' => ['La nota es demasiado larga.']];
        }
        model(InstitucionModel::class)->update($institucion['id'], [
            'nombre' => $nombre,
            'nota'   => $nota,
        ]);

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @param array<string, mixed> $usuario
     * @param array<string, mixed> $institucion
     *
     * @return array{ok: bool, errores: list<string>}
     */
    public function quitarInstitucion(array $usuario, array $institucion): array
    {
        if ((int) $institucion['usuario_id'] !== (int) $usuario['id']) {
            return ['ok' => false, 'errores' => ['Esa institución no es tuya.']];
        }
        $usos = model(ReembolsoModel::class)->where('institucion_id', $institucion['id'])->countAllResults();
        if ($usos > 0) {
            return ['ok' => false, 'errores' => ['Esta institución tiene reembolsos. No se puede quitar.']];
        }
        model(InstitucionModel::class)->delete($institucion['id']);

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @param array<string, mixed> $usuario
     *
     * @return array{ok: bool, errores: list<string>, id?: int}
     */
    public function crear(array $usuario, int $institucionId, string $titulo, string $nota): array
    {
        $titulo = trim($titulo);
        $nota   = trim($nota);
        $institucion = model(InstitucionModel::class)->find($institucionId);
        if (! is_array($institucion) || (int) $institucion['usuario_id'] !== (int) $usuario['id']) {
            return ['ok' => false, 'errores' => ['Elige una institución.']];
        }
        if ($titulo === '' || strlen($titulo) > 140) {
            return ['ok' => false, 'errores' => ['Escribe el nombre del proyecto o ítem.']];
        }
        if (strlen($nota) > 500) {
            return ['ok' => false, 'errores' => ['La nota es demasiado larga.']];
        }

        $id = model(ReembolsoModel::class)->insert([
            'usuario_id'     => (int) $usuario['id'],
            'institucion_id' => (int) $institucion['id'],
            'titulo'         => $titulo,
            'nota'           => $nota,
            'estado'         => 'abierta',
            'creada'         => date('Y-m-d H:i:s'),
            'lista_en'       => null,
            'reembolsada_en' => null,
        ], true);

        return ['ok' => true, 'errores' => [], 'id' => (int) $id];
    }

    /**
     * @param array<string, mixed>      $usuario
     * @param array<string, mixed>      $empresa
     * @param array<string, mixed>      $reembolso
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actual
     *
     * @return array{ok: bool, errores: list<string>, id?: int}
     */
    public function gasto(array $usuario, array $empresa, array $reembolso, array $input, ?UploadedFile $archivo, ?array $actual = null): array
    {
        if ((int) $reembolso['usuario_id'] !== (int) $usuario['id']) {
            return ['ok' => false, 'errores' => ['Ese reembolso no es tuyo.']];
        }
        if ($actual !== null && ((int) $actual['reembolso_id'] !== (int) $reembolso['id'] || (int) $actual['usuario_id'] !== (int) $usuario['id'])) {
            return ['ok' => false, 'errores' => ['Ese gasto no es de este reembolso.']];
        }
        if ((string) $reembolso['estado'] !== 'abierta') {
            return ['ok' => false, 'errores' => ['Este reembolso ya no está abierto.']];
        }

        $concepto  = trim((string) ($input['concepto'] ?? ''));
        $proveedor = trim((string) ($input['proveedor'] ?? ''));
        $fecha     = Montos::fecha((string) ($input['fecha'] ?? ''));
        $monto     = Montos::parse((string) ($input['monto'] ?? ''));
        $nota      = trim((string) ($input['nota'] ?? ''));
        $errores   = [];
        if ($concepto === '' || $proveedor === '' || strlen($concepto) > 140 || strlen($proveedor) > 140) {
            $errores[] = 'Escribe el concepto y el proveedor.';
        }
        if ($fecha === null) {
            $errores[] = 'La fecha no es válida.';
        }
        if ($monto === null || $monto <= 0) {
            $errores[] = 'El monto no es válido.';
        }
        if (strlen($nota) > 500) {
            $errores[] = 'La nota es demasiado larga.';
        }
        if ($errores !== []) {
            return ['ok' => false, 'errores' => $errores];
        }

        $comprobante = (string) ($actual['comprobante'] ?? '');
        $archivos    = new Comprobante();
        if (! empty($input['quitar_comprobante'])) {
            $archivos->borrar($comprobante);
            $comprobante = '';
        }
        $entra = ($archivo !== null && $archivo->getError() === UPLOAD_ERR_OK) ? (int) $archivo->getSize() : 0;
        if ($entra > 0) {
            $cupo    = (int) ($empresa['cupo_bytes'] ?? Planes::BYTES);
            $usado   = $archivos->usado((int) $empresa['id']);
            $liberar = $comprobante !== '' ? $archivos->tamano($comprobante) : 0;
            if (! Planes::cabe($usado - $liberar, $entra, $cupo)) {
                return ['ok' => false, 'errores' => ['Ese comprobante supera el espacio del plan Free (2 GB).']];
            }
        }
        $subida = $archivos->guardar($archivo, (int) $empresa['id']);
        if (! $subida['ok']) {
            return ['ok' => false, 'errores' => [$subida['error']]];
        }
        if ($subida['nombre'] !== '') {
            if ($comprobante !== '' && $comprobante !== $subida['nombre']) {
                $archivos->borrar($comprobante);
            }
            $comprobante = $subida['nombre'];
        }

        $pais  = Paises::pais((string) ($empresa['pais'] ?? ''));
        $fila  = [
            'reembolso_id' => (int) $reembolso['id'],
            'usuario_id'   => (int) $usuario['id'],
            'concepto'     => $concepto,
            'proveedor'    => $proveedor,
            'fecha'        => $fecha,
            'monto'        => $monto,
            'moneda'       => (string) ($actual['moneda'] ?? ($pais['moneda'] ?? 'USD')),
            'nota'         => $nota,
            'comprobante'  => $comprobante,
            'creado'       => (string) ($actual['creado'] ?? date('Y-m-d H:i:s')),
        ];
        if ($actual === null) {
            $id = model(GastoReembolsoModel::class)->insert($fila, true);
        } else {
            $id = (int) $actual['id'];
            model(GastoReembolsoModel::class)->update($id, $fila);
        }

        return ['ok' => true, 'errores' => [], 'id' => (int) $id];
    }

    /**
     * @param array<string, mixed> $usuario
     * @param array<string, mixed> $reembolso
     * @param array<string, mixed> $gasto
     *
     * @return array{ok: bool, errores: list<string>}
     */
    public function quitarGasto(array $usuario, array $reembolso, array $gasto): array
    {
        if ((int) $reembolso['usuario_id'] !== (int) $usuario['id'] || (int) $gasto['usuario_id'] !== (int) $usuario['id'] || (int) $gasto['reembolso_id'] !== (int) $reembolso['id']) {
            return ['ok' => false, 'errores' => ['Ese gasto no es de este reembolso.']];
        }
        if ((string) $reembolso['estado'] !== 'abierta') {
            return ['ok' => false, 'errores' => ['Este reembolso ya no está abierto.']];
        }
        (new Comprobante())->borrar((string) $gasto['comprobante']);
        model(GastoReembolsoModel::class)->delete($gasto['id']);

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @param array<string, mixed> $reembolso
     *
     * @return array{ok: bool, errores: list<string>}
     */
    public function dejarLista(array $reembolso): array
    {
        if ((string) $reembolso['estado'] !== 'abierta') {
            return ['ok' => false, 'errores' => ['Este reembolso ya no está abierto.']];
        }
        $cantidad = model(GastoReembolsoModel::class)->where('reembolso_id', $reembolso['id'])->countAllResults();
        if ($cantidad < 1) {
            return ['ok' => false, 'errores' => ['Agrega al menos un gasto antes de dejarlo lista.']];
        }
        model(ReembolsoModel::class)->update($reembolso['id'], [
            'estado'   => 'lista',
            'lista_en' => date('Y-m-d H:i:s'),
        ]);

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @param array<string, mixed> $reembolso
     *
     * @return array{ok: bool, errores: list<string>}
     */
    public function reembolsar(array $reembolso): array
    {
        if (! in_array((string) $reembolso['estado'], ['lista', 'enviada'], true)) {
            return ['ok' => false, 'errores' => ['Déjala lista antes de marcarla reembolsada.']];
        }
        model(ReembolsoModel::class)->update($reembolso['id'], [
            'estado'         => 'reembolsada',
            'reembolsada_en' => date('Y-m-d H:i:s'),
        ]);

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @param array<string, mixed> $reembolso
     *
     * @return array{ok: bool, errores: list<string>}
     */
    public function marcarEnviada(array $reembolso, string $canal, string $destino = ''): array
    {
        if (! in_array((string) $reembolso['estado'], ['lista', 'enviada'], true)) {
            return ['ok' => false, 'errores' => ['Déjala lista antes de enviarla.']];
        }
        if (! in_array($canal, ['correo', 'whatsapp'], true)) {
            return ['ok' => false, 'errores' => ['Elige correo o WhatsApp.']];
        }
        model(ReembolsoModel::class)->update($reembolso['id'], [
            'estado'     => 'enviada',
            'canal'      => $canal,
            'enviada_en' => date('Y-m-d H:i:s'),
            'destino'    => mb_substr(trim($destino), 0, 160),
        ]);

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @param array<string, mixed> $reembolso
     *
     * @return array{ok: bool, errores: list<string>}
     */
    public function reabrir(array $reembolso): array
    {
        if (! in_array((string) $reembolso['estado'], ['lista', 'enviada'], true)) {
            return ['ok' => false, 'errores' => ['Solo puedes volver a abrir una rendición lista.']];
        }
        model(ReembolsoModel::class)->update($reembolso['id'], [
            'estado'     => 'abierta',
            'lista_en'   => null,
            'canal'      => null,
            'enviada_en' => null,
            'destino'    => '',
        ]);

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @return array<int, array{cantidad: int, monto: float, moneda: string}>
     */
    public function resumen(int $usuarioId): array
    {
        $por = [];
        foreach (model(GastoReembolsoModel::class)->where('usuario_id', $usuarioId)->findAll() as $fila) {
            $id = (int) $fila['reembolso_id'];
            if (! isset($por[$id])) {
                $por[$id] = ['cantidad' => 0, 'monto' => 0.0, 'moneda' => (string) $fila['moneda']];
            }
            $por[$id]['cantidad']++;
            $por[$id]['monto'] += (float) $fila['monto'];
        }

        return $por;
    }
}
