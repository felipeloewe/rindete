<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\CategoriaModel;
use App\Models\ConceptoRemuneracionModel;
use App\Models\CuentaModel;

/**
 * El superadmin define los conceptos que pasan a la liquidación.
 * Viático, Asignación y Bien vienen con el sistema.
 */
final class ConceptosRemuneracion
{
    /**
     * @return list<array<string, mixed>>
     */
    public function lista(bool $soloActivas = false): array
    {
        $filas = [];
        foreach ($this->todas() as $fila) {
            if ($soloActivas && (int) ($fila['activa'] ?? 0) !== 1) {
                continue;
            }
            $filas[] = $fila;
        }

        return $filas;
    }

    /**
     * @return array<string, string>
     */
    public function mapa(): array
    {
        $mapa = [];
        foreach ($this->lista(true) as $fila) {
            $mapa[(string) $fila['codigo']] = (string) $fila['nombre'];
        }

        return $mapa;
    }

    /**
     * @return list<string>
     */
    public function codigos(): array
    {
        return array_keys($this->mapa());
    }

    public function nombre(string $codigo): string
    {
        return $this->mapa()[$codigo] ?? $codigo;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function porCodigo(string $codigo): ?array
    {
        foreach ($this->todas() as $fila) {
            if ((string) $fila['codigo'] === $codigo) {
                return $fila;
            }
        }

        return null;
    }

    public function esFija(string $codigo): bool
    {
        return in_array($codigo, ['viatico', 'asignacion', 'bien'], true);
    }

    /**
     * @return array{ok: bool, errores: list<string>}
     */
    public function crear(string $nombre): array
    {
        $nombre = trim($nombre);
        if ($nombre === '' || mb_strlen($nombre) > 80) {
            return ['ok' => false, 'errores' => ['Escribe el nombre del concepto.']];
        }
        $codigo = $this->codigo($nombre);
        if ($codigo === '') {
            return ['ok' => false, 'errores' => ['Escribe el nombre del concepto.']];
        }
        if ($this->porCodigo($codigo) !== null) {
            return ['ok' => false, 'errores' => ['Ese concepto ya está.']];
        }
        $orden = 0;
        foreach ($this->todas() as $fila) {
            $orden = max($orden, (int) $fila['orden']);
        }
        model(ConceptoRemuneracionModel::class)->insert([
            'codigo' => $codigo,
            'nombre' => $nombre,
            'activa' => 1,
            'orden'  => $orden + 1,
        ]);

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @return array{ok: bool, errores: list<string>}
     */
    public function renombrar(int $id, string $nombre): array
    {
        $fila = $this->porId($id);
        if ($fila === null) {
            return ['ok' => false, 'errores' => ['No encontramos ese concepto.']];
        }
        $nombre = trim($nombre);
        if ($nombre === '' || mb_strlen($nombre) > 80) {
            return ['ok' => false, 'errores' => ['Escribe el nombre del concepto.']];
        }
        model(ConceptoRemuneracionModel::class)->update($id, ['nombre' => $nombre]);

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @return array{ok: bool, errores: list<string>}
     */
    public function quitar(int $id): array
    {
        $fila = $this->porId($id);
        if ($fila === null) {
            return ['ok' => false, 'errores' => ['No encontramos ese concepto.']];
        }
        if ($this->esFija((string) $fila['codigo'])) {
            return ['ok' => false, 'errores' => ['Viático, Asignación y Bien vienen con el sistema. Puedes cambiarles el nombre.']];
        }
        $codigo = (string) $fila['codigo'];
        $usadas = model(CuentaModel::class)->where('concepto', $codigo)->countAllResults()
            + model(CategoriaModel::class)->where('concepto', $codigo)->countAllResults();
        if ($usadas > 0) {
            return ['ok' => false, 'errores' => ['Hay cuentas o categorías con ese concepto. No se puede quitar.']];
        }
        model(ConceptoRemuneracionModel::class)->delete($id);

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function porId(int $id): ?array
    {
        foreach ($this->todas() as $fila) {
            if ((int) $fila['id'] === $id) {
                return $fila;
            }
        }

        return null;
    }

    private function codigo(string $nombre): string
    {
        $base = mb_strtolower(trim($nombre));
        $base = strtr($base, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);
        $base = strtolower((string) preg_replace('/[^a-z0-9]+/', '_', $base));

        return mb_substr(trim($base, '_'), 0, 20);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function todas(): array
    {
        if (! db_connect()->tableExists('conceptos_remuneracion')) {
            return [
                ['id' => 0, 'codigo' => 'viatico', 'nombre' => 'Viático', 'activa' => 1, 'orden' => 1],
                ['id' => 0, 'codigo' => 'asignacion', 'nombre' => 'Asignación', 'activa' => 1, 'orden' => 2],
                ['id' => 0, 'codigo' => 'bien', 'nombre' => 'Bien', 'activa' => 1, 'orden' => 3],
            ];
        }

        return model(ConceptoRemuneracionModel::class)->orderBy('orden', 'ASC')->orderBy('id', 'ASC')->findAll();
    }
}
