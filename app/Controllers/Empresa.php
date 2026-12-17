<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\IdFiscal;
use App\Libraries\Identidad;
use App\Libraries\LogoEmpresa;
use App\Libraries\Paises;
use App\Libraries\Sesion;
use App\Libraries\ZonaHoraria;
use App\Models\EmpresaModel;

class Empresa extends BaseController
{
    public function index()
    {
        $sesion  = new Sesion();
        $usuario = $sesion->usuario();
        $empresa = $sesion->empresa();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }
        if (($usuario['rol'] ?? '') !== 'administrador') {
            return redirect()->to('/panel');
        }

        return view('empresa/index', [
            'empresa'   => $empresa,
            'usuario'   => $sesion->usuario(),
            'paises'    => Paises::catalogo(),
            'tieneLogo' => (new LogoEmpresa())->ruta((int) $empresa['id']) !== null,
            'timezones' => ZonaHoraria::opciones(),
        ]);
    }

    public function update()
    {
        $sesion  = new Sesion();
        $usuario = $sesion->usuario();
        $empresa = $sesion->empresa();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }
        if ($usuario['rol'] !== 'administrador') {
            return redirect()->to('/empresa')->with('error', 'Solo el administrador puede editar la empresa.');
        }

        $nombre = trim((string) $this->request->getPost('nombre'));
        $pais   = strtoupper(trim((string) $this->request->getPost('pais')));
        $fiscal = IdFiscal::validar($pais, (string) $this->request->getPost('id_fiscal'));
        $errores = [];
        if ($nombre === '' || strlen($nombre) > 120) {
            $errores[] = 'Escribe el nombre de la empresa.';
        }
        if (Paises::pais($pais) === null) {
            $errores[] = 'Elige un país de la lista.';
        }
        if (! $fiscal['ok']) {
            $errores[] = $fiscal['error'];
        } else {
            $otra = model(EmpresaModel::class)->porFiscal($pais, $fiscal['valor']);
            if (is_array($otra) && (int) $otra['id'] !== (int) $empresa['id']) {
                $errores[] = 'Ese ' . Paises::pais($pais)['id_fiscal'] . ' ya tiene una cuenta.';
            }
        }
        $identidad = new Identidad();
        $whatsapp = null;
        if ($this->request->getPost('whatsapp') !== null) {
            $whatsapp = Identidad::telefono((string) $this->request->getPost('whatsapp'));
            if (! Identidad::telefonoValido($whatsapp)) {
                $errores[] = 'El WhatsApp de la empresa no es válido.';
            } elseif ($whatsapp !== '' && $identidad->whatsappOcupado($whatsapp, (int) $empresa['id'])) {
                $errores[] = 'Ese WhatsApp ya recibe para otra empresa.';
            }
        }
        $correo = null;
        if ($this->request->getPost('correo_boletas') !== null) {
            $correo = Identidad::correo((string) $this->request->getPost('correo_boletas'));
            if ($correo !== '' && ! IdFiscal::emailValido($correo)) {
                $errores[] = 'El correo de las boletas no es válido.';
            } elseif ($correo !== '' && $identidad->correoBoletasOcupado($correo, (int) $empresa['id'])) {
                $errores[] = 'Ese correo ya recibe boletas de otra empresa.';
            }
        }
        $logo     = $this->request->getFile('logo');
        $subeLogo = $logo !== null && $logo->getError() !== UPLOAD_ERR_NO_FILE;
        if ($subeLogo) {
            $errores = array_merge($errores, (new LogoEmpresa())->revisar($logo)['errores']);
        }
        $politicas = $this->politicasDesdePost();
        if ($politicas['errores'] !== []) {
            $errores = array_merge($errores, $politicas['errores']);
        }
        if ($errores !== []) {
            return redirect()->back()->withInput()->with('errores', $errores);
        }

        $datos = array_merge([
            'nombre'    => $nombre,
            'pais'      => $pais,
            'id_fiscal' => $fiscal['valor'],
        ], $politicas['datos']);
        if ($whatsapp !== null) {
            $datos['whatsapp'] = $whatsapp;
        }
        if ($correo !== null) {
            $datos['correo_boletas'] = $correo;
        }
        model(EmpresaModel::class)->update($empresa['id'], $datos);
        if ($subeLogo) {
            $guardado = (new LogoEmpresa())->guardar((int) $empresa['id'], $logo);
            if (! $guardado['ok']) {
                return redirect()->to('/empresa')->with('errores', $guardado['errores']);
            }
        } elseif ($this->request->getPost('quitar_logo') !== null) {
            (new LogoEmpresa())->borrar((int) $empresa['id']);
        }

        return redirect()->to('/empresa')->with('ok', 'Empresa actualizada.');
    }

    public function logo()
    {
        $empresa = (new Sesion())->empresa();
        if ($empresa === null) {
            return $this->response->setStatusCode(404);
        }
        $ruta = (new LogoEmpresa())->ruta((int) $empresa['id']);
        if ($ruta === null) {
            return $this->response->setStatusCode(404);
        }

        return $this->response
            ->setHeader('Content-Type', 'image/jpeg')
            ->setHeader('Cache-Control', 'private, max-age=300')
            ->setBody((string) file_get_contents($ruta));
    }

    /**
     * @return array{datos: array<string, mixed>, errores: list<string>}
     */
    private function politicasDesdePost(): array
    {
        $errores = [];
        $detectar = (int) $this->request->getPost('detectar_duplicados') === 1 ? 1 : 0;
        $dias     = (int) $this->request->getPost('dias_duplicado');
        $desdeRaw = str_replace(',', '.', trim((string) $this->request->getPost('comprobante_desde')));
        $timezone = trim((string) $this->request->getPost('timezone'));

        if ($dias < 0 || $dias > 90) {
            $errores[] = 'Los días para detectar duplicados deben estar entre 0 y 90.';
        }
        if ($desdeRaw === '' || ! is_numeric($desdeRaw) || (float) $desdeRaw < 0) {
            $errores[] = 'El monto mínimo con comprobante no es válido.';
            $desde = 1.0;
        } else {
            $desde = round((float) $desdeRaw, 2);
        }
        if (! ZonaHoraria::valida($timezone) || ! in_array($timezone, ZonaHoraria::opciones(), true)) {
            $errores[] = 'Elige una zona horaria de la lista.';
            $timezone  = ZonaHoraria::DEFAULT;
        }

        return [
            'datos' => [
                'detectar_duplicados' => $detectar,
                'dias_duplicado'      => $dias,
                'comprobante_desde'   => $desde,
                'timezone'            => $timezone,
            ],
            'errores' => $errores,
        ];
    }
}
