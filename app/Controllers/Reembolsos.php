<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Comprobante;
use App\Libraries\CorreoReembolso;
use App\Libraries\LogoEmpresa;
use App\Libraries\Montos;
use App\Libraries\Paises;
use App\Libraries\PdfRendicion;
use App\Libraries\ReembolsoServicio;
use App\Libraries\Sesion;
use App\Models\GastoReembolsoModel;
use App\Models\InstitucionModel;
use App\Models\ReembolsoModel;

class Reembolsos extends BaseController
{
    public function index()
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }
        $instituciones = model(InstitucionModel::class)
            ->where('usuario_id', $usuario['id'])
            ->orderBy('nombre', 'ASC')
            ->findAll();
        $filtro = (int) $this->request->getGet('institucion');
        $todos  = model(ReembolsoModel::class)
            ->where('usuario_id', $usuario['id'])
            ->orderBy('creada', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();
        $conteo = [];
        $items  = [];
        foreach ($todos as $fila) {
            $clave          = (int) $fila['institucion_id'];
            $conteo[$clave] = ($conteo[$clave] ?? 0) + 1;
            if ($filtro === 0 || $clave === $filtro) {
                $items[] = $fila;
            }
        }

        return view('reembolsos/index', [
            'instituciones' => $instituciones,
            'conteo'        => $conteo,
            'items'         => $items,
            'totales'       => (new ReembolsoServicio())->resumen((int) $usuario['id']),
            'nombres'       => $this->nombres($instituciones),
            'filtro'        => $filtro,
            'moneda'        => $this->moneda($empresa),
        ]);
    }

    public function crearInstitucion()
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }
        $resultado = (new ReembolsoServicio())->institucion(
            $usuario,
            (string) $this->request->getPost('nombre'),
            (string) $this->request->getPost('nota'),
        );
        if (! $resultado['ok']) {
            return redirect()->to('/reembolsos')->withInput()->with('errores', $resultado['errores']);
        }

        return redirect()->to('/reembolsos')->with('ok', 'Institución anotada.');
    }

    public function actualizarInstitucion(int $id)
    {
        [$usuario, $institucion] = $this->institucionPropia($id);
        if ($usuario === null || $institucion === null) {
            return redirect()->to('/reembolsos')->with('error', 'No encontramos esa institución.');
        }
        $resultado = (new ReembolsoServicio())->renombrar(
            $usuario,
            $institucion,
            (string) $this->request->getPost('nombre'),
            (string) $this->request->getPost('nota'),
        );
        if (! $resultado['ok']) {
            return redirect()->to('/reembolsos')->withInput()->with('errores', $resultado['errores']);
        }

        return redirect()->to('/reembolsos')->with('ok', 'Institución actualizada.');
    }

    public function eliminarInstitucion(int $id)
    {
        [$usuario, $institucion] = $this->institucionPropia($id);
        if ($usuario === null || $institucion === null) {
            return redirect()->to('/reembolsos')->with('error', 'No encontramos esa institución.');
        }
        $resultado = (new ReembolsoServicio())->quitarInstitucion($usuario, $institucion);
        if (! $resultado['ok']) {
            return redirect()->to('/reembolsos')->with('errores', $resultado['errores']);
        }

        return redirect()->to('/reembolsos')->with('ok', 'Institución quitada.');
    }

    public function nuevo()
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }

        return view('reembolsos/nuevo', [
            'instituciones' => model(InstitucionModel::class)
                ->where('usuario_id', $usuario['id'])
                ->orderBy('nombre', 'ASC')
                ->findAll(),
        ]);
    }

    public function crear()
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }
        $resultado = (new ReembolsoServicio())->crear(
            $usuario,
            (int) $this->request->getPost('institucion_id'),
            (string) $this->request->getPost('titulo'),
            (string) $this->request->getPost('nota'),
        );
        if (! $resultado['ok']) {
            return redirect()->back()->withInput()->with('errores', $resultado['errores']);
        }

        return redirect()->to('/reembolsos/' . $resultado['id'])->with('ok', 'Reembolso abierto.');
    }

    public function ver(int $id)
    {
        [$usuario, $empresa, $reembolso] = $this->propio($id);
        if ($reembolso === null || $empresa === null) {
            return redirect()->to('/reembolsos')->with('error', 'No encontramos ese reembolso.');
        }
        $gastos = model(GastoReembolsoModel::class)
            ->where('reembolso_id', $reembolso['id'])
            ->orderBy('fecha', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();
        $total = 0.0;
        foreach ($gastos as $gasto) {
            $total += (float) $gasto['monto'];
        }
        $institucion = model(InstitucionModel::class)->find($reembolso['institucion_id']);

        return view('reembolsos/ver', [
            'reembolso'   => $reembolso,
            'institucion' => is_array($institucion) ? $institucion : ['nombre' => 'Institución', 'nota' => ''],
            'gastos'      => $gastos,
            'total'       => $total,
            'moneda'      => $this->moneda($empresa),
        ]);
    }

    public function crearGasto(int $id)
    {
        [$usuario, $empresa, $reembolso] = $this->propio($id);
        if ($reembolso === null || $usuario === null || $empresa === null) {
            return redirect()->to('/reembolsos')->with('error', 'No encontramos ese reembolso.');
        }
        $resultado = (new ReembolsoServicio())->gasto(
            $usuario,
            $empresa,
            $reembolso,
            $this->request->getPost() ?? [],
            $this->request->getFile('comprobante'),
        );
        if (! $resultado['ok']) {
            return redirect()->back()->withInput()->with('errores', $resultado['errores']);
        }

        return redirect()->to('/reembolsos/' . $id)->with('ok', 'Gasto agregado al reembolso.');
    }

    public function editarGasto(int $id, int $gastoId)
    {
        [$usuario, $empresa, $reembolso, $gasto] = $this->gastoPropio($id, $gastoId);
        if ($gasto === null || $reembolso === null || $empresa === null) {
            return redirect()->to('/reembolsos')->with('error', 'No encontramos ese gasto.');
        }
        if ((string) $reembolso['estado'] !== 'abierta') {
            return redirect()->to('/reembolsos/' . $id)->with('error', 'Este reembolso ya no está abierto.');
        }

        return view('reembolsos/gasto', [
            'reembolso' => $reembolso,
            'gasto'     => $gasto,
            'moneda'    => $this->moneda($empresa),
        ]);
    }

    public function actualizarGasto(int $id, int $gastoId)
    {
        [$usuario, $empresa, $reembolso, $gasto] = $this->gastoPropio($id, $gastoId);
        if ($gasto === null || $reembolso === null || $usuario === null || $empresa === null) {
            return redirect()->to('/reembolsos')->with('error', 'No encontramos ese gasto.');
        }
        $resultado = (new ReembolsoServicio())->gasto(
            $usuario,
            $empresa,
            $reembolso,
            $this->request->getPost() ?? [],
            $this->request->getFile('comprobante'),
            $gasto,
        );
        if (! $resultado['ok']) {
            return redirect()->back()->withInput()->with('errores', $resultado['errores']);
        }

        return redirect()->to('/reembolsos/' . $id)->with('ok', 'Gasto actualizado.');
    }

    public function eliminarGasto(int $id, int $gastoId)
    {
        [$usuario, $empresa, $reembolso, $gasto] = $this->gastoPropio($id, $gastoId);
        if ($gasto === null || $reembolso === null || $usuario === null) {
            return redirect()->to('/reembolsos')->with('error', 'No encontramos ese gasto.');
        }
        $resultado = (new ReembolsoServicio())->quitarGasto($usuario, $reembolso, $gasto);
        if (! $resultado['ok']) {
            return redirect()->to('/reembolsos/' . $id)->with('errores', $resultado['errores']);
        }

        return redirect()->to('/reembolsos/' . $id)->with('ok', 'Gasto quitado.');
    }

    public function comprobante(int $id, int $gastoId)
    {
        [, , , $gasto] = $this->gastoPropio($id, $gastoId);
        if ($gasto === null) {
            return $this->response->setStatusCode(404);
        }
        $ruta = (new Comprobante())->ruta((string) $gasto['comprobante']);
        if ($ruta === null) {
            return $this->response->setStatusCode(404);
        }

        return $this->response
            ->setHeader('Content-Type', (new Comprobante())->mime((string) $gasto['comprobante']))
            ->setHeader('Content-Disposition', 'inline; filename="' . basename($ruta) . '"')
            ->setBody(file_get_contents($ruta) ?: '');
    }

    public function pdf(int $id)
    {
        [$usuario, $empresa, $reembolso] = $this->propio($id);
        if ($reembolso === null || $usuario === null || $empresa === null) {
            return redirect()->to('/reembolsos')->with('error', 'No encontramos ese reembolso.');
        }
        $pdf = $this->documento($usuario, $empresa, $reembolso);
        if ($pdf === null) {
            return redirect()->to('/reembolsos/' . $id)->with('error', 'Agrega un gasto antes de armar el PDF.');
        }

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="rendicion-' . $id . '.pdf"')
            ->setBody($pdf);
    }

    public function enviar(int $id)
    {
        [$usuario, $empresa, $reembolso] = $this->propio($id);
        if ($reembolso === null || $usuario === null || $empresa === null) {
            return redirect()->to('/reembolsos')->with('error', 'No encontramos ese reembolso.');
        }
        $pdf = $this->documento($usuario, $empresa, $reembolso);
        if ($pdf === null) {
            return redirect()->to('/reembolsos/' . $id)->with('error', 'Agrega un gasto antes de armar el PDF.');
        }
        $institucion = model(InstitucionModel::class)->find($reembolso['institucion_id']);
        $nombre      = is_array($institucion) ? (string) $institucion['nombre'] : '';
        $total       = Montos::formato($this->suma($reembolso), $this->moneda($empresa));
        $correo      = (new CorreoReembolso())->enviar(
            (string) $this->request->getPost('destino'),
            (string) $reembolso['titulo'],
            $nombre,
            $total,
            $pdf,
        );
        if (! $correo['ok']) {
            return redirect()->to('/reembolsos/' . $id)->withInput()->with('errores', $correo['errores']);
        }
        $marca = (new ReembolsoServicio())->marcarEnviada($reembolso, 'correo', (string) $this->request->getPost('destino'));
        if (! $marca['ok']) {
            return redirect()->to('/reembolsos/' . $id)->with('errores', $marca['errores']);
        }

        return redirect()->to('/reembolsos/' . $id)->with('ok', 'Rendición enviada por correo.');
    }

    public function whatsapp(int $id)
    {
        [, , $reembolso] = $this->propio($id);
        if ($reembolso === null) {
            return redirect()->to('/reembolsos')->with('error', 'No encontramos ese reembolso.');
        }
        $marca = (new ReembolsoServicio())->marcarEnviada($reembolso, 'whatsapp');
        if (! $marca['ok']) {
            return redirect()->to('/reembolsos/' . $id)->with('errores', $marca['errores']);
        }

        return redirect()->to('/reembolsos/' . $id)->with('ok', 'Quedó marcada como enviada por WhatsApp.');
    }

    public function dejarLista(int $id)
    {
        return $this->transicion($id, static fn (array $reembolso): array => (new ReembolsoServicio())->dejarLista($reembolso), 'Reembolso listo para enviarlo.');
    }

    public function marcarReembolsada(int $id)
    {
        return $this->transicion($id, static fn (array $reembolso): array => (new ReembolsoServicio())->reembolsar($reembolso), 'Quedó marcado como reembolsado.');
    }

    public function reabrir(int $id)
    {
        return $this->transicion($id, static fn (array $reembolso): array => (new ReembolsoServicio())->reabrir($reembolso), 'Reembolso abierto de nuevo.');
    }

    /**
     * @param callable(array<string, mixed>): array{ok: bool, errores: list<string>} $accion
     */
    private function transicion(int $id, callable $accion, string $ok)
    {
        [, , $reembolso] = $this->propio($id);
        if ($reembolso === null) {
            return redirect()->to('/reembolsos')->with('error', 'No encontramos ese reembolso.');
        }
        $resultado = $accion($reembolso);
        if (! $resultado['ok']) {
            return redirect()->to('/reembolsos/' . $id)->with('errores', $resultado['errores']);
        }

        return redirect()->to('/reembolsos/' . $id)->with('ok', $ok);
    }

    /**
     * @param array<string, mixed> $usuario
     * @param array<string, mixed> $empresa
     * @param array<string, mixed> $reembolso
     */
    private function documento(array $usuario, array $empresa, array $reembolso): ?string
    {
        $gastos = model(GastoReembolsoModel::class)
            ->where('reembolso_id', $reembolso['id'])
            ->orderBy('fecha', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
        if ($gastos === []) {
            return null;
        }
        $institucion = model(InstitucionModel::class)->find($reembolso['institucion_id']);

        return (new PdfRendicion())->armar(
            $reembolso,
            is_array($institucion) ? $institucion : ['nombre' => 'Institución'],
            (string) ($usuario['nombre'] ?? ''),
            $gastos,
            $this->moneda($empresa),
            (string) ($empresa['nombre'] ?? ''),
            (new LogoEmpresa())->bytes((int) $empresa['id']),
        );
    }

    /**
     * @param array<string, mixed> $reembolso
     */
    private function suma(array $reembolso): float
    {
        $total = 0.0;
        foreach (model(GastoReembolsoModel::class)->where('reembolso_id', $reembolso['id'])->findAll() as $gasto) {
            $total += (float) $gasto['monto'];
        }

        return $total;
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null}
     */
    private function cuenta(): array
    {
        $sesion = new Sesion();

        return [$sesion->usuario(), $sesion->empresa()];
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null}
     */
    private function institucionPropia(int $id): array
    {
        [$usuario] = $this->cuenta();
        if ($usuario === null) {
            return [null, null];
        }
        $institucion = model(InstitucionModel::class)->find($id);
        if (! is_array($institucion) || (int) $institucion['usuario_id'] !== (int) $usuario['id']) {
            return [$usuario, null];
        }

        return [$usuario, $institucion];
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: array<string, mixed>|null}
     */
    private function propio(int $id): array
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return [null, null, null];
        }
        $reembolso = model(ReembolsoModel::class)->find($id);
        if (! is_array($reembolso) || (int) $reembolso['usuario_id'] !== (int) $usuario['id']) {
            return [$usuario, $empresa, null];
        }

        return [$usuario, $empresa, $reembolso];
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: array<string, mixed>|null, 3: array<string, mixed>|null}
     */
    private function gastoPropio(int $id, int $gastoId): array
    {
        [$usuario, $empresa, $reembolso] = $this->propio($id);
        if ($reembolso === null) {
            return [$usuario, $empresa, null, null];
        }
        $gasto = model(GastoReembolsoModel::class)->find($gastoId);
        if (! is_array($gasto) || (int) $gasto['reembolso_id'] !== (int) $reembolso['id'] || (int) $gasto['usuario_id'] !== (int) $usuario['id']) {
            return [$usuario, $empresa, $reembolso, null];
        }

        return [$usuario, $empresa, $reembolso, $gasto];
    }

    /**
     * @param list<array<string, mixed>> $instituciones
     *
     * @return array<int, string>
     */
    private function nombres(array $instituciones): array
    {
        $nombres = [];
        foreach ($instituciones as $fila) {
            $nombres[(int) $fila['id']] = (string) $fila['nombre'];
        }

        return $nombres;
    }

    /**
     * @param array<string, mixed> $empresa
     */
    private function moneda(array $empresa): string
    {
        $pais = Paises::pais((string) ($empresa['pais'] ?? ''));

        return (string) ($pais['moneda'] ?? 'USD');
    }
}
