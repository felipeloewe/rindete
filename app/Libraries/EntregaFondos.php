<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Las tres formas de entregar un fondo y la exclusividad gerencial.
 */
final class EntregaFondos
{
    public const MODOS = [
        'global' => 'Abono TD Global',
        'banco'  => 'Nómina bancaria',
        'mano'   => 'Mano (caja chica)',
    ];

    /**
     * @param array<string, mixed> $persona
     */
    public static function exclusiva(array $persona): bool
    {
        return (int) ($persona['entrega_exclusiva'] ?? 0) === 1;
    }

    /**
     * @param array<string, mixed> $persona
     */
    public static function modo(array $persona): string
    {
        $modo = (string) ($persona['entrega_modo'] ?? '');

        return isset(self::MODOS[$modo]) ? $modo : '';
    }

    /**
     * @param array<string, mixed> $persona
     */
    public static function permite(array $persona, string $modo): bool
    {
        if (! isset(self::MODOS[$modo])) {
            return false;
        }
        if (! self::exclusiva($persona)) {
            return true;
        }

        return self::modo($persona) === $modo;
    }

    /**
     * Tope de la persona si tiene uno, y si no el de la empresa. Cero es sin tope.
     *
     * @param array<string, mixed> $persona
     * @param array<string, mixed> $empresa
     */
    public static function limite(array $persona, array $empresa): float
    {
        $propio = $persona['monto_maximo_rendicion'] ?? null;
        if ($propio !== null && $propio !== '') {
            return (float) $propio;
        }

        return (float) ($empresa['monto_maximo_rendicion'] ?? 0);
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, errores: list<string>, exclusiva: int, modo: string}
     */
    public static function leer(array $input): array
    {
        $exclusiva = ! empty($input['entrega_exclusiva']);
        $modo = (string) ($input['entrega_modo'] ?? '');
        if (! $exclusiva) {
            return ['ok' => true, 'errores' => [], 'exclusiva' => 0, 'modo' => ''];
        }
        if (! isset(self::MODOS[$modo])) {
            return ['ok' => false, 'errores' => ['Elige la modalidad exclusiva.'], 'exclusiva' => 1, 'modo' => ''];
        }

        return ['ok' => true, 'errores' => [], 'exclusiva' => 1, 'modo' => $modo];
    }
}
