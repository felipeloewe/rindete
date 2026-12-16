<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1><?= esc($empresa['nombre'] ?? 'Tu empresa') ?></h1>
        <p>Hola, <?= esc($usuario['nombre'] ?? '') ?>. Esta es la cuenta de la empresa.</p>
    </div>
    <?php if ($puedeRendir) : ?>
        <a class="boton" href="<?= base_url('gastos/nuevo') ?>">Registrar un gasto</a>
    <?php endif ?>
</header>
<?php
    $esAdmin = \App\Libraries\Roles::esAdministrador($usuario ?? []);
    $esTesorero = \App\Libraries\Roles::esTesorero($usuario ?? []);
?>
<section class="caja">
    <div class="caja-cabeza">
        <h2>Acciones pendientes</h2>
        <span>Lo que hoy espera una revisión.</span>
    </div>
    <div class="pendientes">
        <a href="<?= base_url('rendiciones') ?>"><strong><?= count($tablero['abiertas']) ?></strong><span>Rendiciones abiertas</span></a>
        <a href="<?= base_url('rendiciones') ?>"><strong><?= count($tablero['proceso']) ?></strong><span>Rendiciones en proceso</span></a>
        <a href="<?= base_url('rendiciones') ?>"><strong><?= count($tablero['cerradas']) ?></strong><span>Rendiciones cerradas</span></a>
        <a href="<?= base_url('gastos') ?>"><strong><?= count($tablero['duplicados']) ?></strong><span>Posible duplicado (gasto)</span></a>
        <?php if ($porAceptar > 0 || $aceptador) : ?>
            <a href="<?= base_url('fondos') ?>"><strong><?= esc((string) $porAceptar) ?></strong><span>Fondos por aceptar</span></a>
        <?php endif ?>
        <?php if ($esAdmin || $esTesorero) : ?>
            <?php if (($porAprobar ?? 0) > 0) : ?>
                <a href="<?= base_url('fondos') ?>"><strong><?= esc((string) $porAprobar) ?></strong><span>Fondos en aprobación</span></a>
            <?php endif ?>
            <a href="<?= base_url('fondos/nomina') ?>"><strong><?= esc((string) $porEntregar) ?></strong><span>Fondos por entregar</span></a>
        <?php endif ?>
    </div>
    <?php if ($entradas !== []) : ?>
        <p><a href="<?= base_url('gastos') ?>">Hay <?= count($entradas) ?> boleta<?= count($entradas) === 1 ? '' : 's' ?> por confirmar.</a> Llegaron por WhatsApp o por correo y faltan los datos del gasto.</p>
    <?php endif ?>
</section>
<section class="caja">
    <div class="caja-cabeza">
        <h2><?= $esAdmin ? 'Operación' : 'Mi trabajo' ?></h2>
        <span><?= $esAdmin ? 'Lo mismo que ve cada persona, con los datos de toda la empresa.' : 'Tus gastos, rendiciones y fondos.' ?></span>
    </div>
<div class="mosaico">
    <a class="losa losa-gastos" href="<?= base_url('gastos') ?>">
        <strong>Gastos</strong>
        <span>Comprobantes, topes y estados.</span>
    </a>
    <a class="losa losa-rendiciones" href="<?= base_url('rendiciones') ?>">
        <strong>Rendiciones</strong>
        <span>Junta los gastos legalizados.</span>
    </a>
    <a class="losa losa-fondos" href="<?= base_url('fondos') ?>">
        <strong>Fondos</strong>
        <span>Pide el dinero y sigue el saldo.</span>
    </a>
    <a class="losa losa-informes" href="<?= base_url('informes') ?>">
        <strong>Informes</strong>
        <span>Cartola y rendiciones del mes.</span>
    </a>
    <a class="losa losa-reembolsos" href="<?= base_url('reembolsos') ?>">
        <strong>Reembolsos</strong>
        <span>Gastos para otras instituciones.</span>
    </a>
</div>
</section>
<?php if ($esTesorero) : ?>
<section class="caja caja-admin">
    <div class="caja-cabeza">
        <h2>Tesorería</h2>
        <span>Nómina y pagos de fondos.</span>
    </div>
    <div class="mosaico">
        <?= $this->include('tesoreria_accesos') ?>
    </div>
</section>
<?php endif ?>
<?php if ($esAdmin) : ?>
<section class="caja caja-admin">
    <div class="caja-cabeza">
        <h2>Administración</h2>
        <span>Solo la ve el administrador.</span>
    </div>
<div class="mosaico">
    <?= $this->include('admin_accesos') ?>
</div>
</section>
<?php endif ?>
<?php if ($esAdmin && $empresa && $pais) : ?>
    <section class="bloque">
        <dl class="ficha">
            <div><dt>País</dt><dd><?= esc($pais['nombre']) ?></dd></div>
            <div><dt><?= esc($pais['id_fiscal']) ?></dt><dd><?= esc($empresa['id_fiscal']) ?></dd></div>
            <div><dt>Moneda</dt><dd><?= esc($pais['moneda']) ?></dd></div>
            <div><dt>Plan</dt><dd><?= esc(\App\Libraries\Modulos::resumen()) ?></dd></div>
            <div><dt>Correo</dt><dd><?= esc($usuario['email'] ?? '') ?></dd></div>
        </dl>
    </section>
<?php endif ?>
<?= $this->endSection() ?>
