<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($titulo ?? 'Rindete') ?></title>
    <link rel="icon" href="<?= base_url('favicon.svg') ?>" type="image/svg+xml">
    <link rel="icon" href="<?= base_url('favicon.ico') ?>" sizes="32x32">
    <link rel="apple-touch-icon" href="<?= base_url('apple-touch-icon.png') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600&family=Urbanist:wght@500;600;700&display=swap">
    <link rel="stylesheet" href="<?= base_url('css/app.css') ?>?v=<?= (int) (@filemtime(FCPATH . 'css/app.css') ?: 1) ?>">
</head>
<?php
    $etapa = trim($this->renderSection('etapa'));
    $ruta  = trim(uri_string(), '/');
    $seccion = 'entrada';
    if ($ruta === 'panel') {
        $seccion = 'panel';
    } elseif ($ruta === 'gastos' || str_starts_with($ruta, 'gastos/')) {
        $seccion = 'gastos';
    } elseif ($ruta === 'rendiciones' || str_starts_with($ruta, 'rendiciones/')) {
        $seccion = 'rendiciones';
    } elseif ($ruta === 'reembolsos' || str_starts_with($ruta, 'reembolsos/')) {
        $seccion = 'reembolsos';
    } elseif ($ruta === 'fondos' || str_starts_with($ruta, 'fondos/') || in_array($ruta, ['documentos', 'cargos', 'caja', 'socios'], true) || str_starts_with($ruta, 'documentos/') || str_starts_with($ruta, 'socios/')) {
        $seccion = 'fondos';
    } elseif ($ruta === 'modulos' || str_starts_with($ruta, 'modulos/')) {
        $seccion = 'parametros';
    } elseif ($ruta === 'informes' || str_starts_with($ruta, 'informes/')) {
        $seccion = 'informes';
    } elseif ($ruta === 'categorias' || str_starts_with($ruta, 'categorias/')) {
        $seccion = 'categorias';
    } elseif ($ruta === 'parametros' || str_starts_with($ruta, 'parametros/')) {
        $seccion = [
            'parametros/cuentas'       => 'gastos',
            'parametros/clasificacion' => 'rendiciones',
            'parametros/conexiones'    => 'categorias',
            'parametros/tarjetas'      => 'empresa',
            'parametros/medios'        => 'empresa',
            'parametros/aceptados'     => 'cuenta',
            'parametros/tipos'         => 'param-tipos',
            'parametros/preasientos'   => 'informes',
        ][$ruta] ?? 'parametros';
    } elseif ($ruta === 'personas' || str_starts_with($ruta, 'personas/')) {
        $seccion = 'personas';
    } elseif ($ruta === 'empresa' || str_starts_with($ruta, 'empresa/')) {
        $seccion = 'empresa';
    } elseif ($ruta === 'politicas' || str_starts_with($ruta, 'politicas/') || $ruta === 'condiciones') {
        $seccion = 'cuenta';
    } elseif ($ruta === 'cuenta' || str_starts_with($ruta, 'cuenta/')) {
        $seccion = 'cuenta';
    } elseif ($ruta === 'master' || str_starts_with($ruta, 'master/')) {
        $seccion = 'cuenta';
    }
    $esMaestro = (bool) session('maestro_id') && ($ruta === 'master' || str_starts_with($ruta, 'master/'));
    $esAdmin = false;
    $esTesorero = false;
    if (session('usuario_id')) {
        $personaNav = (new \App\Libraries\Sesion())->usuario();
        $esAdmin = is_array($personaNav) && \App\Libraries\Roles::esAdministrador($personaNav);
        $esTesorero = is_array($personaNav) && \App\Libraries\Roles::esTesorero($personaNav);
    }
    $marca = static function (string $prefijo) use ($ruta): string {
        $activa = $prefijo === 'panel'
            ? $ruta === 'panel'
            : ($ruta === $prefijo || str_starts_with($ruta, $prefijo . '/'));

        return $activa ? ' class="activa"' : '';
    };
?>
<body class="etapa-<?= esc($etapa !== '' ? $etapa : 'trabajo') ?> sec-<?= esc($seccion) ?>">
    <div class="franja"></div>
    <header class="top">
        <a class="marca" href="<?= base_url($esMaestro ? 'master' : (session('usuario_id') ? 'panel' : '/')) ?>">
            <svg class="logo" viewBox="0 0 32 32" width="28" height="28" aria-hidden="true">
                <rect x="3" y="8" width="16" height="18" rx="4" fill="#8fd6cf"/>
                <rect x="13" y="4" width="16" height="18" rx="4" fill="#0e5c62"/>
            </svg>
            Rindete
        </a>
        <nav>
            <?php if ($esMaestro) : ?>
                <a<?= $ruta === 'master' ? ' class="activa"' : '' ?> href="<?= base_url('master') ?>">Empresas</a>
                <a<?= $ruta === 'master/clases' ? ' class="activa"' : '' ?> href="<?= base_url('master/clases') ?>">Clases</a>
                <a<?= $ruta === 'master/conceptos' ? ' class="activa"' : '' ?> href="<?= base_url('master/conceptos') ?>">Conceptos</a>
            <?php elseif (session('usuario_id')) : ?>
                <a<?= ($ruta === 'gastos' || (str_starts_with($ruta, 'gastos/') && $ruta !== 'gastos/legalizados')) ? ' class="activa"' : '' ?> href="<?= base_url('gastos') ?>">Gastos</a>
                <a<?= $marca('rendiciones') ?> href="<?= base_url('rendiciones') ?>">Rendiciones</a>
                <a<?= $marca('fondos') ?> href="<?= base_url('fondos') ?>">Fondos</a>
                <a<?= $marca('reembolsos') ?> href="<?= base_url('reembolsos') ?>">Reembolsos</a>
                <a<?= $marca('informes') ?> href="<?= base_url('informes') ?>">Informes</a>
            <?php endif ?>
        </nav>
        <div class="lado">
            <?php if ($esMaestro) : ?>
                <a class="enlace" href="<?= base_url('master/salir') ?>">Salir</a>
            <?php elseif (session('usuario_id')) : ?>
                <?php if ($esAdmin) : ?>
                    <?php
                        $enAdmin = $ruta === 'gastos/legalizados';
                        foreach (['documentos', 'caja', 'socios', 'cargos', 'categorias', 'parametros', 'personas', 'modulos', 'empresa'] as $prefijoAdmin) {
                            $enAdmin = $enAdmin || $ruta === $prefijoAdmin || str_starts_with($ruta, $prefijoAdmin . '/');
                        }
                    ?>
                    <details class="menu-admin">
                        <summary class="boton claro<?= $enAdmin ? ' activa' : '' ?>">Administración</summary>
                        <div class="menu-admin-panel">
                            <div class="caja-cabeza">
                                <h2>Administración</h2>
                                <span>Solo la ve el administrador.</span>
                            </div>
                            <div class="mosaico">
                                <?= $this->include('admin_accesos') ?>
                            </div>
                        </div>
                    </details>
                <?php elseif ($esTesorero) : ?>
                    <?php $enTesoreria = $ruta === 'fondos/nomina' || $ruta === 'fondos/pagos' || str_starts_with($ruta, 'fondos/nomina/'); ?>
                    <details class="menu-admin menu-tesoreria">
                        <summary class="boton claro<?= $enTesoreria ? ' activa' : '' ?>">Tesorería</summary>
                        <div class="menu-admin-panel">
                            <div class="caja-cabeza">
                                <h2>Tesorería</h2>
                                <span>Nómina y pagos de fondos.</span>
                            </div>
                            <div class="mosaico">
                                <?= $this->include('tesoreria_accesos') ?>
                            </div>
                        </div>
                    </details>
                <?php endif ?>
                <a class="boton perfil<?= $ruta === 'cuenta' || str_starts_with($ruta, 'cuenta/') ? ' activa' : '' ?>" href="<?= base_url('cuenta') ?>">Mi perfil</a>
                <form class="plano salir" method="post" action="<?= base_url('logout') ?>">
                    <?= csrf_field() ?>
                    <button type="submit">Salir</button>
                </form>
            <?php else : ?>
                <a class="enlace" href="<?= base_url('login') ?>">Entrar</a>
                <a class="boton" href="<?= base_url('registro') ?>">Crear empresa</a>
            <?php endif ?>
        </div>
    </header>
    <main>
        <?php if (session('ok')) : ?>
            <p class="aviso ok"><?= esc(session('ok')) ?></p>
        <?php endif ?>
        <?php if (session('error')) : ?>
            <p class="aviso mal"><?= esc(session('error')) ?></p>
        <?php endif ?>
        <?php foreach (session('errores') ?? [] as $mensaje) : ?>
            <p class="aviso mal"><?= esc($mensaje) ?></p>
        <?php endforeach ?>
        <?php foreach (session('avisos') ?? [] as $mensaje) : ?>
            <p class="aviso nota"><?= esc($mensaje) ?></p>
        <?php endforeach ?>
        <?= $this->renderSection('content') ?>
    </main>
    <dialog id="aviso-campos" class="popup">
        <h2>Falta información</h2>
        <p>Debe completar toda la información solicitada.</p>
        <ul></ul>
        <form method="dialog">
            <button class="boton" type="submit">Entendido</button>
        </form>
    </dialog>
    <script src="<?= base_url('js/validacion.js') ?>"></script>
    <script>
        document.addEventListener('click', function (evento) {
            document.querySelectorAll('.menu-admin[open]').forEach(function (menu) {
                if (!menu.contains(evento.target)) {
                    menu.removeAttribute('open');
                }
            });
        });
    </script>
</body>
</html>
