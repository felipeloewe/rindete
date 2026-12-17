<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Administrador, usuario y tesorero. El tesorero cierra la nómina
 * y no entra al cupo del plan, salvo que además quede marcado para rendir.
 */
final class Roles
{
    public const ADMINISTRADOR = 'administrador';
    public const USUARIO       = 'rendidor';
    public const TESORERO      = 'tesorero';

    /**
     * @param array<string, mixed> $usuario
     */
    public static function esAdministrador(array $usuario): bool
    {
        return (string) ($usuario['rol'] ?? '') === self::ADMINISTRADOR;
    }

    /**
     * @param array<string, mixed> $usuario
     */
    public static function esTesorero(array $usuario): bool
    {
        return (string) ($usuario['rol'] ?? '') === self::TESORERO;
    }

    /**
     * @param array<string, mixed> $usuario
     */
    public static function cierraNomina(array $usuario): bool
    {
        return self::esAdministrador($usuario) || self::esTesorero($usuario);
    }

    public static function fueraDelCupo(string $rol): bool
    {
        return $rol === self::ADMINISTRADOR || $rol === self::TESORERO;
    }

    public static function etiqueta(string $rol, bool $rinde = false): string
    {
        if ($rol === self::ADMINISTRADOR) {
            return $rinde ? 'Administrador y usuario' : 'Administrador';
        }
        if ($rol === self::TESORERO) {
            return $rinde ? 'Tesorero y usuario' : 'Tesorero';
        }

        return 'Usuario';
    }
}
