<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1>Fondos</h1>
        <p><?= $tesoreria ? 'Las solicitudes de toda la empresa: quién acepta, qué falta entregar y cuánto queda por rendir.' : 'Pide el dinero por rendir y sigue su aceptación.' ?></p>
    </div>
    <div class="lado">
        <?php if ($tesoreria) : ?>
            <span class="rol rol-admin"><?= esc($marca) ?></span>
            <a class="boton claro" href="<?= base_url('fondos/pagos') ?>">Pagos</a>
            <a class="boton claro" href="<?= base_url('fondos/nomina') ?>">Nómina</a>
        <?php endif ?>
        <?php if ($puedeRendir) : ?>
            <a class="boton" href="<?= base_url('fondos/nueva') ?>">Pedir fondo</a>
        <?php endif ?>
    </div>
</header>
<?php if ($enTurno !== []) : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Esperan tu aceptación</h2>
            <span>Te toca decidir en el flujo.</span>
        </div>
        <table class="tabla">
            <thead><tr><th>Solicitud</th><th>Monto</th><th>Decisión</th></tr></thead>
            <tbody>
                <?php foreach ($enTurno as $item) : ?>
                    <tr>
                        <td>
                            <a href="<?= base_url('fondos/' . $item['id']) ?>"><?= esc($item['motivo']) ?></a>
                            <small><?= esc($nombres[(int) $item['usuario_id']] ?? '') ?> · <?= esc(date('d/m/Y', strtotime((string) $item['creada']))) ?></small>
                        </td>
                        <td><?= esc(\App\Libraries\Montos::formato((float) $item['monto'], (string) $item['moneda'])) ?></td>
                        <td>
                            <form class="plano" method="post" action="<?= base_url('fondos/' . $item['id'] . '/aceptar') ?>">
                                <?= csrf_field() ?>
                                <button class="boton" type="submit">Aceptar</button>
                                <a class="boton claro" href="<?= base_url('fondos/' . $item['id']) ?>">Revisar o rechazar</a>
                            </form>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </section>
<?php endif ?>
<?php if ($porEntregar !== []) : ?>
    <section class="caja caja-admin">
        <div class="caja-cabeza">
            <h2>Por entregar</h2>
            <span>Aceptadas, esperan el dinero. Tesorería las entrega.</span>
        </div>
        <table class="tabla">
            <thead><tr><th>Solicitud</th><th>Monto</th><th>Estado</th></tr></thead>
            <tbody>
                <?php foreach ($porEntregar as $item) : ?>
                    <tr>
                        <td>
                            <a href="<?= base_url('fondos/' . $item['id']) ?>"><?= esc($item['motivo']) ?></a>
                            <small><?= esc($nombres[(int) $item['usuario_id']] ?? '') ?> · <?= esc(date('d/m/Y', strtotime((string) $item['creada']))) ?></small>
                        </td>
                        <td><?= esc(\App\Libraries\Montos::formato((float) $item['monto'], (string) $item['moneda'])) ?></td>
                        <td><span class="<?= esc(\App\Libraries\Estados::claseSolicitud((string) $item['estado']), 'attr') ?>"><?= esc(\App\Libraries\Estados::solicitud((string) $item['estado'])) ?></span></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
        <p class="nota-caja"><a class="boton" href="<?= base_url('fondos/nomina') ?>">Armar la nómina</a> Paga a todas las personas juntas y deja cada fondo por rendir.</p>
    </section>
<?php endif ?>
<?php if ($fondos !== []) : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Por rendir</h2>
            <span>Fondos entregados con su saldo.</span>
        </div>
        <table class="tabla">
            <thead><tr><th>Fondo</th><th>Saldo</th><th>Estado</th></tr></thead>
            <tbody>
                <?php foreach ($fondos as $fondo) : ?>
                    <tr>
                        <td>
                            <a href="<?= base_url('fondos/' . $fondo['solicitud_id']) ?>"><?= esc($fondo['motivo']) ?></a>
                            <?php if ($tesoreria) : ?>
                                <small><?= esc($nombres[(int) $fondo['usuario_id']] ?? '') ?></small>
                            <?php endif ?>
                        </td>
                        <td><?= esc(\App\Libraries\Montos::formato((float) $fondo['saldo'], (string) $fondo['moneda'])) ?></td>
                        <td><span class="chip chip-legalizado">Abierto</span></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </section>
<?php endif ?>
<section class="caja">
    <div class="caja-cabeza">
        <h2><?= $tesoreria ? 'Solicitudes' : 'Mis solicitudes' ?></h2>
        <span><?= $tesoreria ? 'De toda la empresa, de la más nueva a la más antigua.' : 'Las que pediste y las que esperan tu aceptación.' ?></span>
    </div>
    <?php if ($solicitudes === []) : ?>
        <p>Todavía no hay solicitudes de fondo.</p>
    <?php else : ?>
        <table class="tabla">
            <thead><tr><th>Solicitud</th><th>Monto</th><th>Estado</th></tr></thead>
            <tbody>
                <?php foreach ($solicitudes as $item) : ?>
                    <tr>
                        <td>
                            <a href="<?= base_url('fondos/' . $item['id']) ?>"><?= esc($item['motivo']) ?></a>
                            <small><?= esc($nombres[(int) $item['usuario_id']] ?? '') ?> · <?= esc(date('d/m/Y', strtotime((string) $item['creada']))) ?></small>
                        </td>
                        <td><?= esc(\App\Libraries\Montos::formato((float) $item['monto'], (string) $item['moneda'])) ?></td>
                        <td><span class="<?= esc(\App\Libraries\Estados::claseSolicitud((string) $item['estado']), 'attr') ?>"><?= esc(\App\Libraries\Estados::solicitud((string) $item['estado'])) ?></span></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>
</section>
<?= $this->endSection() ?>
