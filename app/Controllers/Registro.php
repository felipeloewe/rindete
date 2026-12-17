<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\AltaEmpresa;
use App\Libraries\AuthThrottle;
use App\Libraries\Paises;
use App\Libraries\Planes;
use App\Libraries\Sesion;

class Registro extends BaseController
{
    public function index()
    {
        if ((new Sesion())->usuario() !== null) {
            return redirect()->to('/panel');
        }

        return view('auth/registro', [
            'plan'   => Planes::texto(),
            'paises' => Paises::catalogo(),
            'old'    => [
                'pais'      => old('pais', 'CL'),
                'empresa'   => old('empresa', ''),
                'id_fiscal' => old('id_fiscal', ''),
                'nombre'    => old('nombre', ''),
                'email'     => old('email', ''),
                'doble_rol' => old('doble_rol', '0'),
            ],
        ]);
    }

    public function store()
    {
        $email    = strtolower(trim((string) $this->request->getPost('email')));
        $ip       = $this->request->getIPAddress();
        $throttle = new AuthThrottle();

        if ($throttle->registroBloqueado($ip, $email)) {
            return redirect()->back()->withInput()->with('errores', [$throttle->mensajeBloqueo()]);
        }

        $throttle->registrarIntentoRegistro($ip, $email);

        $input = [
            'pais'      => (string) $this->request->getPost('pais'),
            'empresa'   => (string) $this->request->getPost('empresa'),
            'id_fiscal' => (string) $this->request->getPost('id_fiscal'),
            'nombre'    => (string) $this->request->getPost('nombre'),
            'email'     => (string) $this->request->getPost('email'),
            'password'        => (string) $this->request->getPost('password'),
            'acepta_politica' => (string) $this->request->getPost('acepta_politica'),
            'doble_rol'       => (string) $this->request->getPost('doble_rol'),
        ];
        $alta = (new AltaEmpresa())->registrar($input);
        if (! $alta['ok']) {
            return redirect()->back()->withInput()->with('errores', $alta['errores']);
        }

        (new Sesion())->entrar($alta['usuario']);

        return redirect()->to('/panel')->with('ok', 'Empresa creada en el plan Free (4 usuarios y 2 GB). Ya puedes entrar con el correo y la clave que elegiste.');
    }
}
