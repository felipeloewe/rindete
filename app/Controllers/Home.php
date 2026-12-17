<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Paises;
use App\Libraries\Planes;
use App\Libraries\Roles;
use App\Libraries\Recepcion;
use App\Libraries\Sesion;
use App\Libraries\TableroInicio;
use App\Models\AceptadorModel;
use App\Models\SolicitudModel;

class Home extends BaseController
{
    public function index()
    {
        if ((new Sesion())->usuario() !== null) {
            return redirect()->to('/panel');
        }

        return view('home');
    }

    public function panel()
    {
        $sesion   = new Sesion();
        $usuario  = $sesion->usuario();
        $empresa  = $sesion->empresa();
        $pais     = $empresa === null ? null : Paises::pais((string) $empresa['pais']);

        $tablero = $usuario === null ? ['abiertas' => [], 'proceso' => [], 'cerradas' => [], 'duplicados' => []] : (new TableroInicio())->armar($usuario);
        $entradas = $usuario === null ? [] : (new Recepcion())->pendientes($usuario);

        $porAceptar = 0;
        $aceptador = false;
        $porEntregar = 0;
        $porAprobar = 0;
        if ($usuario !== null) {
            $porAceptar = model(SolicitudModel::class)
                ->where('empresa_id', (int) $usuario['empresa_id'])
                ->where('estado', 'en_aceptacion')
                ->where('turno_usuario_id', (int) $usuario['id'])
                ->countAllResults();
            $aceptador = model(AceptadorModel::class)
                ->where('empresa_id', (int) $usuario['empresa_id'])
                ->where('usuario_id', (int) $usuario['id'])
                ->countAllResults() > 0;
            if (Roles::cierraNomina($usuario)) {
                $porEntregar = model(SolicitudModel::class)
                    ->where('empresa_id', (int) $usuario['empresa_id'])
                    ->where('estado', 'aceptada')
                    ->countAllResults();
                $porAprobar = model(SolicitudModel::class)
                    ->where('empresa_id', (int) $usuario['empresa_id'])
                    ->where('estado', 'en_aprobacion')
                    ->countAllResults();
            }
        }

        return view('panel', [
            'porAceptar'  => $porAceptar,
            'aceptador'   => $aceptador,
            'porEntregar' => $porEntregar,
            'porAprobar'  => $porAprobar,
            'puedeRendir' => $usuario !== null && Planes::esRendidor($usuario),
            'usuario'  => $usuario,
            'empresa'  => $empresa,
            'pais'     => $pais,
            'tablero'  => $tablero,
            'entradas' => $entradas,
            'moneda'   => (string) ($pais['moneda'] ?? 'CLP'),
        ]);
    }
}
