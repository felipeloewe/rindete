<?php

declare(strict_types=1);

namespace App\Libraries;

class GastoEvaluador
{
    /**
     * @param array<string, mixed>                $gasto
     * @param array<string, mixed>                $empresa
     * @param array<string, mixed>|null           $categoria
     * @param list<array<string, mixed>>          $otros
     *
     * @return array<string, mixed>
     */
    public function evaluar(
        array $gasto,
        array $empresa,
        ?array $categoria,
        array $otros,
        ?int $exceptoId = null,
        bool $aceptado = true,
        float $topeTipo = 0,
        bool $permiteSin = false,
    ): array
    {
        $duplicado = false;
        if ((int) ($empresa['detectar_duplicados'] ?? 1) === 1) {
            $dias = (int) ($empresa['dias_duplicado'] ?? 3);
            foreach ($otros as $otro) {
                if ($exceptoId !== null && (int) $otro['id'] === $exceptoId) {
                    continue;
                }
                if ($this->esDuplicadoDe($gasto, $otro, $dias)) {
                    $duplicado = true;
                    break;
                }
            }
        }

        $monto  = (float) $gasto['monto'];
        $fuera  = $categoria !== null && (float) $categoria['tope'] > 0 && $monto > (float) $categoria['tope'];
        $desde  = (float) ($empresa['comprobante_desde'] ?? 1);
        $sin    = ((string) ($gasto['comprobante'] ?? '')) === '' && $monto >= $desde;
        if ($permiteSin && ($topeTipo <= 0 || $monto <= $topeTipo)) {
            $sin = false;
        }
        $fueraTipo = $topeTipo > 0 && $monto > $topeTipo;
        $fiscal = trim((string) ($gasto['id_fiscal'] ?? '')) === ''
            || trim((string) ($gasto['num_doc'] ?? '')) === ''
            || trim((string) ($gasto['tipo_doc'] ?? '')) === '';
        $estado = (string) ($gasto['estado'] ?? 'legalizado');
        if (! in_array($estado, ['en_rendicion', 'aprobado'], true)) {
            $estado = ($duplicado || $fuera || $sin || $fueraTipo || ! $aceptado) ? 'observado' : 'legalizado';
        }

        $gasto['duplicado']          = $duplicado ? 1 : 0;
        $gasto['fuera_politica']     = $fuera ? 1 : 0;
        $gasto['sin_comprobante']    = $sin ? 1 : 0;
        $gasto['fiscal_incompleto']  = $fiscal ? 1 : 0;
        $gasto['no_aceptado']        = $aceptado ? 0 : 1;
        $gasto['fuera_tipo']         = $fueraTipo ? 1 : 0;
        $gasto['estado']             = $estado;

        return $gasto;
    }

    /**
     * @param array<string, mixed> $gasto
     * @param array<string, mixed> $otro
     */
    public function esDuplicadoDe(array $gasto, array $otro, int $dias): bool
    {
        $mismoDocumento = trim((string) $gasto['num_doc']) !== ''
            && Montos::texto((string) $otro['num_doc']) === Montos::texto((string) $gasto['num_doc'])
            && Montos::texto((string) $otro['id_fiscal']) === Montos::texto((string) $gasto['id_fiscal']);
        $fecha       = strtotime((string) $gasto['fecha']) ?: 0;
        $mismaCuenta = Montos::texto((string) $otro['proveedor']) === Montos::texto((string) $gasto['proveedor'])
            && abs((float) $otro['monto'] - (float) $gasto['monto']) < 0.001
            && abs((strtotime((string) $otro['fecha']) ?: 0) - $fecha) <= ($dias * 86400);

        return $mismoDocumento || $mismaCuenta;
    }
}
