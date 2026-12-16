<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
    $estado = (string) $reembolso['estado'];
    $abierta = $estado === 'abierta';
?>
<header class="pagina">
    <div>
        <h1><?= esc($reembolso['titulo']) ?></h1>
        <p><?= esc($institucion['nombre']) ?><?php if ((string) $reembolso['nota'] !== '') : ?> · <?= esc($reembolso['nota']) ?><?php endif ?></p>
    </div>
    <span class="<?= esc(\App\Libraries\Estados::claseReembolso($estado), 'attr') ?>"><?= esc(\App\Libraries\Estados::reembolso($estado)) ?></span>
</header>

<section class="bloque">
    <dl class="ficha">
        <div><dt>Total a reembolsar</dt><dd><?= esc(\App\Libraries\Montos::formato((float) $total, $moneda)) ?></dd></div>
        <div><dt>Gastos</dt><dd><?= count($gastos) ?></dd></div>
    </dl>
    <?php if ($abierta) : ?>
        <p>Mientras está abierta puedes sumar y corregir gastos. Al dejarla lista queda armada para enviarla afuera.</p>
    <?php elseif ($estado === 'lista') : ?>
        <p>Lista para enviarla a la institución. Cuando te paguen, márcala reembolsada. Si falta algo, puedes volver a abrirla.</p>
    <?php else : ?>
        <p>La marcaste reembolsada. Queda como registro tuyo.</p>
    <?php endif ?>
    <div class="acciones">
        <a class="boton claro" href="<?= base_url('reembolsos') ?>">Volver</a>
        <?php if ($abierta) : ?>
            <form class="plano" method="post" action="<?= base_url('reembolsos/' . $reembolso['id'] . '/lista') ?>">
                <?= csrf_field() ?>
                <button class="boton" type="submit">Dejar lista</button>
            </form>
        <?php elseif ($estado === 'lista') : ?>
            <form class="plano" method="post" action="<?= base_url('reembolsos/' . $reembolso['id'] . '/abrir') ?>">
                <?= csrf_field() ?>
                <button class="boton claro" type="submit">Volver a abrir</button>
            </form>
            <form class="plano" method="post" action="<?= base_url('reembolsos/' . $reembolso['id'] . '/reembolsada') ?>">
                <?= csrf_field() ?>
                <button class="boton" type="submit">Marcar reembolsada</button>
            </form>
        <?php endif ?>
    </div>
</section>

<?php if ($abierta) : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Agregar gasto</h2>
            <span>Queda solo en este reembolso.</span>
        </div>
        <form method="post" enctype="multipart/form-data" action="<?= base_url('reembolsos/' . $reembolso['id'] . '/gastos') ?>">
            <?= csrf_field() ?>
            <div class="grid-2">
                <label>Concepto
                    <input name="concepto" required maxlength="140" value="<?= esc(old('concepto', '')) ?>" placeholder="Peaje, almuerzo, pasaje…">
                </label>
                <label>Proveedor
                    <input name="proveedor" required maxlength="140" value="<?= esc(old('proveedor', '')) ?>" placeholder="Quién emitió el comprobante">
                </label>
            </div>
            <div class="grid-2">
                <label>Fecha del gasto
                    <input type="date" name="fecha" required value="<?= esc(old('fecha', date('Y-m-d'))) ?>">
                </label>
                <label>Monto (<?= esc($moneda) ?>)
                    <input name="monto" inputmode="decimal" required value="<?= esc(old('monto', '')) ?>" placeholder="0">
                </label>
            </div>
            <label>Nota
                <textarea name="nota" maxlength="500" placeholder="Para qué fue."><?= esc(old('nota', '')) ?></textarea>
            </label>
            <label>Comprobante
                <input type="file" name="comprobante" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf">
                <small>JPG, PNG, WEBP o PDF. Máximo 5 MB. El archivo usa el espacio de la empresa y no entra a su contabilidad.</small>
            </label>
            <button class="boton" type="submit">Agregar gasto</button>
        </form>
    </section>
<?php endif ?>

<section class="caja">
    <div class="caja-cabeza">
        <h2>Gastos de este reembolso</h2>
        <span><?= esc($institucion['nombre']) ?></span>
    </div>
    <?php if ($gastos === []) : ?>
        <p>Todavía no hay gastos.</p>
    <?php else : ?>
        <table class="tabla">
            <thead>
                <tr><th>Gasto</th><th>Fecha</th><th>Monto</th><th></th></tr>
            </thead>
            <tbody>
                <?php foreach ($gastos as $gasto) : ?>
                    <tr>
                        <td>
                            <?= esc($gasto['concepto']) ?>
                            <small><?= esc($gasto['proveedor']) ?><?php if ((string) $gasto['nota'] !== '') : ?> · <?= esc($gasto['nota']) ?><?php endif ?></small>
                        </td>
                        <td><?= esc(date('d/m/Y', strtotime((string) $gasto['fecha']))) ?></td>
                        <td><?= esc(\App\Libraries\Montos::formato((float) $gasto['monto'], (string) $gasto['moneda'])) ?></td>
                        <td>
                            <?php if ((string) $gasto['comprobante'] !== '') : ?>
                                <a href="<?= base_url('reembolsos/' . $reembolso['id'] . '/gastos/' . $gasto['id'] . '/comprobante') ?>">Comprobante</a>
                            <?php endif ?>
                            <?php if ($abierta) : ?>
                                <a href="<?= base_url('reembolsos/' . $reembolso['id'] . '/gastos/' . $gasto['id'] . '/editar') ?>">Editar</a>
                                <form class="plano" method="post" action="<?= base_url('reembolsos/' . $reembolso['id'] . '/gastos/' . $gasto['id'] . '/eliminar') ?>">
                                    <?= csrf_field() ?>
                                    <button class="boton claro" type="submit">Quitar</button>
                                </form>
                            <?php endif ?>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>
</section>
<?= $this->endSection() ?>
