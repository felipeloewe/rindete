<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Comprobante;
use App\Libraries\Planes;
use App\Libraries\Roles;
use App\Libraries\GastoServicio;
use App\Libraries\Recepcion;
use App\Libraries\Paises;
use App\Libraries\Sesion;
use App\Models\CategoriaModel;
use App\Models\GastoModel;
use App\Models\UsuarioModel;

class Gastos extends BaseController
{
    public function index()
    {
        $sesion  = new Sesion();
        $usuario = $sesion->usuario();
        $empresa = $sesion->empresa();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }
        (new GastoServicio())->asegurarCategorias($empresa);

        $q         = trim((string) $this->request->getGet('q'));
        $estado    = (string) $this->request->getGet('estado');
        $categoria = (string) $this->request->getGet('categoria');
        $modelo    = model(GastoModel::class);
        $modelo->where('empresa_id', $empresa['id']);
        if (! Roles::esAdministrador($usuario)) {
            $modelo->where('usuario_id', $usuario['id']);
        }
        if ($estado !== '') {
            $modelo->where('estado', $estado);
        }
        if ($categoria !== '') {
            $modelo->where('categoria_id', $categoria);
        }
        if ($q !== '') {
            $modelo->groupStart()
                ->like('concepto', $q)
                ->orLike('proveedor', $q)
                ->orLike('id_fiscal', $q)
                ->orLike('num_doc', $q)
                ->orLike('codigo_fiscal', $q)
                ->groupEnd();
        }
        $items = $modelo->orderBy('fecha', 'DESC')->orderBy('id', 'DESC')->paginate(20);
        $pager = $modelo->pager;
        $pager->only(['q', 'estado', 'categoria']);

        return view('gastos/index', [
            'items'      => $items,
            'pager'      => $pager,
            'q'          => $q,
            'estado'     => $estado,
            'categoria'  => $categoria,
            'categorias' => $this->categorias((int) $empresa['id']),
            'nombres'    => $this->nombres((int) $empresa['id']),
            'personas'   => $this->personas((int) $empresa['id']),
            'entradas'   => (new Recepcion())->pendientes($usuario),
            'yo'         => (int) $usuario['id'],
            'esAdmin'    => ($usuario['rol'] ?? '') === 'administrador',
            'puedeRendir' => Planes::esRendidor($usuario),
        ]);
    }

    public function legalizados()
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }
        if (($usuario['rol'] ?? '') !== 'administrador') {
            return redirect()->to('/gastos')->with('error', 'Esa tabla es del administrador.');
        }

        $q        = trim((string) $this->request->getGet('q'));
        $consulta = model(GastoModel::class)
            ->where('empresa_id', $empresa['id'])
            ->where('estado', 'legalizado');
        if ($q !== '') {
            $consulta->groupStart()
                ->like('proveedor', $q)
                ->orLike('tipo_doc', $q)
                ->orLike('id_fiscal', $q)
                ->orLike('num_doc', $q)
                ->orLike('codigo_fiscal', $q)
                ->groupEnd();
        }

        return view('gastos/legalizados', [
            'items'    => $consulta->orderBy('fecha', 'DESC')->orderBy('id', 'DESC')->findAll(),
            'q'        => $q,
            'pais'     => Paises::pais((string) $empresa['pais']),
            'personas' => $this->personas((int) $empresa['id']),
        ]);
    }

    public function nuevo()
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }
        if (! Planes::esRendidor($usuario)) {
            return redirect()->to('/gastos')->with('error', Planes::SIN_MARCA);
        }
        (new GastoServicio())->asegurarCategorias($empresa);

        $datos = $this->formulario($empresa, $usuario, null);
        $entrada = (new Recepcion())->paraGasto($usuario, (int) $this->request->getGet('entrada'));
        $datos['entrada'] = $entrada;
        $leido = [];
        if (is_array($entrada) && (string) ($entrada['lectura'] ?? '') !== '') {
            $json = json_decode((string) $entrada['lectura'], true);
            $leido = is_array($json) ? $json : [];
        }
        $datos['lectura'] = $leido;
        if ($leido !== []) {
            $base = $datos['valor'];
            $datos['valor'] = static function (string $campo, string $defecto = '') use ($base, $leido): string {
                $actual = $base($campo, '');
                if ($actual !== '') {
                    return $actual;
                }

                return (string) ($leido[$campo] ?? $defecto);
            };
        }

        return view('gastos/form', $datos);
    }

    public function crear()
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return redirect()->to('/login');
        }
        (new GastoServicio())->asegurarCategorias($empresa);
        $archivo = $this->request->getFile('comprobante');
        [$post, $leidos] = $this->completarLectura($this->request->getPost() ?? [], $archivo);
        [$post, $leidos] = $this->recibido($usuario, $post, $leidos);
        $resultado = (new GastoServicio())->crear($usuario, $empresa, $post, $archivo);
        if (! $resultado['ok']) {
            return redirect()->back()->withInput()->with('errores', $resultado['errores']);
        }
        $this->cerrarEntrada($usuario, $post, $resultado['gasto']);
        if ($leidos !== []) {
            return redirect()->to('/gastos/' . $resultado['gasto']['id'] . '/editar')
                ->with('ok', 'Leímos el comprobante y completamos ' . implode(', ', $leidos) . '. Confirma o corrige.');
        }

        return redirect()->to('/gastos/' . $resultado['gasto']['id'])->with('ok', $this->aviso($resultado['gasto']));
    }

    public function entrada(int $id)
    {
        [$usuario] = $this->cuenta();
        if ($usuario === null) {
            return redirect()->to('/login');
        }
        $entrada = (new Recepcion())->visible($usuario, $id);
        $ruta = $entrada === null ? null : (new Comprobante())->ruta((string) ($entrada['comprobante'] ?? ''));
        if ($ruta === null) {
            return redirect()->to('/gastos')->with('error', 'No encontramos ese archivo.');
        }

        return $this->response->download($ruta, null)->setFileName('boleta-' . $id . '.' . pathinfo($ruta, PATHINFO_EXTENSION));
    }

    public function tomarEntrada(int $id)
    {
        [$usuario] = $this->cuenta();
        if ($usuario === null) {
            return redirect()->to('/login');
        }
        $ok = (new Recepcion())->tomar($usuario, $id);

        return redirect()->to('/gastos')->with(
            $ok ? 'ok' : 'error',
            $ok ? 'La boleta quedó marcada.' : 'No encontramos esa boleta.',
        );
    }

    public function ver(int $id)
    {
        [$usuario, $empresa, $gasto] = $this->gastoVisible($id);
        if ($gasto === null) {
            return redirect()->to('/gastos')->with('error', 'No encontramos ese gasto.');
        }
        $pais      = Paises::pais((string) $empresa['pais']);
        $categoria = model(CategoriaModel::class)->find($gasto['categoria_id']);
        $persona   = model(UsuarioModel::class)->find($gasto['usuario_id']);

        return view('gastos/ver', [
            'gasto'       => $gasto,
            'pais'        => $pais,
            'categoria'   => $categoria,
            'persona'     => $persona,
            'preasiento'  => \App\Libraries\PreAsiento::deGasto((int) $gasto['id']),
            'puedeEditar' => ! (new GastoServicio())->bloqueado($gasto) && (Roles::esAdministrador($usuario) || (int) $gasto['usuario_id'] === (int) $usuario['id']),
        ]);
    }

    public function editar(int $id)
    {
        [$usuario, $empresa, $gasto] = $this->gastoVisible($id);
        if ($gasto === null) {
            return redirect()->to('/gastos')->with('error', 'No encontramos ese gasto.');
        }
        if ((new GastoServicio())->bloqueado($gasto)) {
            return redirect()->to('/gastos/' . $id)->with('error', 'Este gasto está en una rendición y no se puede editar.');
        }

        return view('gastos/form', $this->formulario($empresa, $usuario, $gasto));
    }

    public function actualizar(int $id)
    {
        [$usuario, $empresa, $gasto] = $this->gastoVisible($id);
        if ($gasto === null) {
            return redirect()->to('/gastos')->with('error', 'No encontramos ese gasto.');
        }
        $archivo = $this->request->getFile('comprobante');
        [$post, $leidos] = $this->completarLectura($this->request->getPost() ?? [], $archivo);
        unset($post['comprobante_recibido']);
        $resultado = (new GastoServicio())->actualizar($usuario, $empresa, $gasto, $post, $archivo);
        if (! $resultado['ok']) {
            return redirect()->back()->withInput()->with('errores', $resultado['errores']);
        }
        if ($leidos !== []) {
            return redirect()->to('/gastos/' . $id . '/editar')
                ->with('ok', 'Leímos el comprobante y completamos ' . implode(', ', $leidos) . '. Confirma o corrige.');
        }

        return redirect()->to('/gastos/' . $id)->with('ok', $this->aviso($resultado['gasto']));
    }

    public function eliminar(int $id)
    {
        [$usuario, $empresa, $gasto] = $this->gastoVisible($id);
        unset($usuario, $empresa);
        if ($gasto === null) {
            return redirect()->to('/gastos')->with('error', 'No encontramos ese gasto.');
        }
        $resultado = (new GastoServicio())->eliminar($gasto);
        if (! $resultado['ok']) {
            return redirect()->to('/gastos/' . $id)->with('errores', $resultado['errores']);
        }

        return redirect()->to('/gastos')->with('ok', 'Gasto eliminado.');
    }

    public function comprobante(int $id)
    {
        [, , $gasto] = $this->gastoVisible($id);
        if ($gasto === null) {
            return $this->response->setStatusCode(404);
        }
        $ruta = (new Comprobante())->ruta((string) $gasto['comprobante']);
        if ($ruta === null) {
            return $this->response->setStatusCode(404);
        }

        return $this->response
            ->setHeader('Content-Type', (new Comprobante())->mime((string) $gasto['comprobante']))
            ->setHeader('Content-Disposition', 'attachment; filename="' . basename($ruta) . '"')
            ->setBody(file_get_contents($ruta) ?: '');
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
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: array<string, mixed>|null}
     */
    private function gastoVisible(int $id): array
    {
        [$usuario, $empresa] = $this->cuenta();
        if ($usuario === null || $empresa === null) {
            return [null, null, null];
        }
        $gasto = model(GastoModel::class)->find($id);
        if (! is_array($gasto) || (int) $gasto['empresa_id'] !== (int) $empresa['id']) {
            return [$usuario, $empresa, null];
        }
        if (! Roles::esAdministrador($usuario) && (int) $gasto['usuario_id'] !== (int) $usuario['id']) {
            return [$usuario, $empresa, null];
        }

        return [$usuario, $empresa, $gasto];
    }

    /**
     * @param array<string, mixed>      $empresa
     * @param array<string, mixed>      $usuario
     * @param array<string, mixed>|null $gasto
     *
     * @return array<string, mixed>
     */
    private function formulario(array $empresa, array $usuario, ?array $gasto): array
    {
        \App\Libraries\ParametrosBase::sembrar($empresa);
        $pais  = Paises::pais((string) $empresa['pais']);
        $dueno = $gasto === null ? (int) $usuario['id'] : (int) $gasto['usuario_id'];
        $valor = static function (string $campo, string $defecto = '') use ($gasto): string {
            $previo = old($campo);
            if ($previo !== null) {
                return (string) $previo;
            }
            if ($gasto !== null && array_key_exists($campo, $gasto)) {
                return (string) $gasto[$campo];
            }

            return $defecto;
        };
        $categorias = [];
        foreach (model(CategoriaModel::class)->where('empresa_id', $empresa['id'])->orderBy('nombre', 'ASC')->findAll() as $categoria) {
            $esActual = $gasto !== null && (int) $gasto['categoria_id'] === (int) $categoria['id'];
            if ($esActual || \App\Libraries\ParametrosBase::aceptado((int) $empresa['id'], $dueno, (int) $categoria['id'])) {
                $categorias[] = $categoria;
            }
        }
        $tipos = [];
        foreach (\App\Libraries\ParametrosBase::tipos((int) $empresa['id']) as $tipo) {
            if ((int) $tipo['activo'] === 1 || ($gasto !== null && (string) $gasto['tipo_doc'] === (string) $tipo['nombre'])) {
                $tipos[] = $tipo;
            }
        }
        if ($tipos === []) {
            foreach ($pais['docs'] ?? [] as $nombre) {
                $tipos[] = ['nombre' => $nombre, 'monto_aceptado' => 0, 'sin_comprobante' => 0, 'activo' => 1];
            }
        }

        $lugares = new \App\Libraries\Lugares();
        $centros = $lugares->ofrece($empresa, 'centro') ? $lugares->lista((int) $empresa['id'], 'centro', true) : [];
        $sucursales = $lugares->ofrece($empresa, 'sucursal') ? $lugares->lista((int) $empresa['id'], 'sucursal', true) : [];
        $conceptos = $lugares->ofrece($empresa, 'concepto') ? $lugares->lista((int) $empresa['id'], 'concepto', true) : [];

        return [
            'gasto'      => $gasto,
            'centros'    => $centros,
            'sucursales' => $sucursales,
            'conceptos'  => $conceptos,
            'usaCentro'   => $centros !== [],
            'usaSucursal' => $sucursales !== [],
            'usaConcepto' => $conceptos !== [],
            'pais'       => $pais,
            'moneda'     => (string) ($gasto['moneda'] ?? ($pais['moneda'] ?? 'USD')),
            'valor'      => $valor,
            'categorias' => $categorias,
            'tipos'      => $tipos,
            'entrada'    => null,
        ];
    }

    /**
     * @param array<string, mixed> $usuario
     * @param array<string, mixed> $post
     * @param list<string>         $leidos
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function recibido(array $usuario, array $post, array $leidos): array
    {
        unset($post['comprobante_recibido']);
        $entradaId = (int) ($post['entrada_id'] ?? 0);
        if ($entradaId < 1) {
            return [$post, $leidos];
        }
        $entrada = (new Recepcion())->paraGasto($usuario, $entradaId);
        if ($entrada === null) {
            unset($post['entrada_id']);

            return [$post, $leidos];
        }
        $post['comprobante_recibido'] = (string) ($entrada['comprobante'] ?? '');
        $json = json_decode((string) ($entrada['lectura'] ?? ''), true);
        if (is_array($json)) {
            [$post, $extra] = $this->aplicarLectura($post, $json);
            $leidos = array_values(array_unique(array_merge($leidos, $extra)));
        }

        return [$post, $leidos];
    }

    /**
     * @param array<string, mixed> $usuario
     * @param array<string, mixed> $post
     * @param array<string, mixed> $gasto
     */
    private function cerrarEntrada(array $usuario, array $post, array $gasto): void
    {
        $entradaId = (int) ($post['entrada_id'] ?? 0);
        if ($entradaId > 0) {
            (new Recepcion())->adjuntar($usuario, $entradaId, $gasto);
        }
    }

    /**
     * @param array<string, mixed> $post
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function completarLectura(array $post, $archivo): array
    {
        return $this->aplicarLectura($post, (new \App\Libraries\LectorComprobante())->leer($archivo));
    }

    /**
     * Copia al gasto los datos leídos que el formulario dejó vacíos.
     * La fecha de hoy es el valor que trae el formulario, así que la factura la reemplaza.
     *
     * @param array<string, mixed>  $post
     * @param array<string, mixed>  $leido
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function aplicarLectura(array $post, array $leido): array
    {
        $usados = [];
        foreach ([
            'proveedor'     => 'el proveedor',
            'tipo_doc'      => 'el tipo de documento',
            'id_fiscal'     => 'la identificación',
            'num_doc'       => 'el número',
            'codigo_fiscal' => 'el folio',
            'fecha'         => 'la fecha',
            'monto'         => 'el monto',
        ] as $campo => $etiqueta) {
            $propuesto = trim((string) ($leido[$campo] ?? ''));
            if ($propuesto === '') {
                continue;
            }
            $actual = trim((string) ($post[$campo] ?? ''));
            $vacio  = $actual === '';
            if ($campo === 'fecha' && $actual === date('Y-m-d') && $propuesto !== $actual) {
                $vacio = true;
            }
            if (! $vacio) {
                continue;
            }
            $post[$campo] = $propuesto;
            $usados[] = $etiqueta;
        }

        return [$post, $usados];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function categorias(int $empresaId): array
    {
        return model(CategoriaModel::class)->where('empresa_id', $empresaId)->orderBy('nombre', 'ASC')->findAll();
    }

    /**
     * @return array<int, string>
     */
    private function nombres(int $empresaId): array
    {
        $nombres = [];
        foreach ($this->categorias($empresaId) as $categoria) {
            $nombres[(int) $categoria['id']] = (string) $categoria['nombre'];
        }

        return $nombres;
    }

    /**
     * @return array<int, string>
     */
    private function personas(int $empresaId): array
    {
        $personas = [];
        foreach (model(UsuarioModel::class)->where('empresa_id', $empresaId)->findAll() as $persona) {
            $personas[(int) $persona['id']] = (string) $persona['nombre'];
        }

        return $personas;
    }

    /**
     * @param array<string, mixed> $gasto
     */
    private function aviso(array $gasto): string
    {
        return (string) $gasto['estado'] === 'observado'
            ? 'Gasto guardado con observaciones. Revísalas antes de rendir.'
            : 'Gasto legalizado. Ya puedes incluirlo en una rendición.';
    }
}
