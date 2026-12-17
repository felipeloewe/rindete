<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ClaseCuentaModel;
use App\Models\CuentaModel;

/**
 * El superadmin define las clases de cuenta. Genérica y Remuneración vienen con el sistema.
 * Una clase clasifica el gasto o pasa el concepto a la liquidación.
 */
final class ClasesCuenta
{
    public const GASTO        = 'gasto';
    public const REMUNERACION = 'remuneracion';

    public const USOS = [
        self::GASTO        => 'Clasifica el gasto',
        self::REMUNERACION => 'Pasa a la liquidación',
    ];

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

    public function esGasto(string $codigo): bool
    {
        $fila = $this->porCodigo($codigo);

        return $fila === null ? $codigo === 'generica' : (string) $fila['uso'] === self::GASTO;
    }

    public function esRemuneracion(string $codigo): bool
    {
        $fila = $this->porCodigo($codigo);

        return $fila === null ? $codigo === 'remuneracion' : (string) $fila['uso'] === self::REMUNERACION;
    }

    /**
     * @return list<string>
     */
    public function codigos(string $uso): array
    {
        $codigos = [];
        foreach ($this->todas() as $fila) {
            if ((string) $fila['uso'] === $uso) {
                $codigos[] = (string) $fila['codigo'];
            }
        }
        if ($codigos === [] && $uso === self::REMUNERACION) {
            return ['remuneracion'];
        }
        if ($codigos === [] && $uso === self::GASTO) {
            return ['generica'];
        }

        return $codigos;
    }

    public function esFija(string $codigo): bool
    {
        return in_array($codigo, ['generica', 'remuneracion'], true);
    }

    /**
     * @return array{ok: bool, errores: list<string>}
     */
    public function crear(string $nombre, string $uso): array
    {
        $nombre = trim($nombre);
        $errores = $this->validar($nombre, $uso);
        $codigo = $this->codigo($nombre);
        if ($codigo === '' && $errores === []) {
            $errores[] = 'Escribe el nombre de la clase.';
        }
        if ($codigo !== '' && $this->porCodigo($codigo) !== null) {
            $errores[] = 'Esa clase ya está.';
        }
        if ($errores !== []) {
            return ['ok' => false, 'errores' => $errores];
        }
        $orden = 0;
        foreach ($this->todas() as $fila) {
            $orden = max($orden, (int) $fila['orden']);
        }
        model(ClaseCuentaModel::class)->insert([
            'codigo' => $codigo,
            'nombre' => $nombre,
            'uso'    => $uso,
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
            return ['ok' => false, 'errores' => ['No encontramos esa clase.']];
        }
        $nombre = trim($nombre);
        if ($nombre === '' || mb_strlen($nombre) > 80) {
            return ['ok' => false, 'errores' => ['Escribe el nombre de la clase.']];
        }
        model(ClaseCuentaModel::class)->update($id, ['nombre' => $nombre]);

        return ['ok' => true, 'errores' => []];
    }

    /**
     * @return array{ok: bool, errores: list<string>}
     */
    public function quitar(int $id): array
    {
        $fila = $this->porId($id);
        if ($fila === null) {
            return ['ok' => false, 'errores' => ['No encontramos esa clase.']];
        }
        if ($this->esFija((string) $fila['codigo'])) {
            return ['ok' => false, 'errores' => ['Genérica y Remuneración vienen con el sistema. Puedes cambiarles el nombre.']];
        }
        $usadas = model(CuentaModel::class)->where('clase', (string) $fila['codigo'])->countAllResults();
        if ($usadas > 0) {
            return ['ok' => false, 'errores' => ['Hay cuentas con esa clase. No se puede quitar.']];
        }
        model(ClaseCuentaModel::class)->delete($id);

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

    /**
     * @return list<string>
     */
    private function validar(string $nombre, string $uso): array
    {
        $errores = [];
        if ($nombre === '' || mb_strlen($nombre) > 80) {
            $errores[] = 'Escribe el nombre de la clase.';
        }
        if (! isset(self::USOS[$uso])) {
            $errores[] = 'Elige si clasifica el gasto o si pasa a la liquidación.';
        }

        return $errores;
    }

    private function codigo(string $nombre): string
    {
        $base = mb_strtolower(trim($nombre));
        $base = strtr($base, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);
        $base = strtolower((string) preg_replace('/[^a-z0-9]+/', '_', $base));
        $base = trim($base, '_');

        return mb_substr($base, 0, 32);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function todas(): array
    {
        if (! db_connect()->tableExists('clases_cuenta')) {
            return [
                ['id' => 0, 'codigo' => 'generica', 'nombre' => 'Genérica', 'uso' => self::GASTO, 'activa' => 1, 'orden' => 1],
                ['id' => 0, 'codigo' => 'remuneracion', 'nombre' => 'Remuneración', 'uso' => self::REMUNERACION, 'activa' => 1, 'orden' => 2],
            ];
        }

        return model(ClaseCuentaModel::class)->orderBy('orden', 'ASC')->orderBy('id', 'ASC')->findAll();
    }
}
