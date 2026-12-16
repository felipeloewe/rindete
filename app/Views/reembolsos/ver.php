<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
    $estado = (string) $reembolso['estado'];
    $abierta = $estado === 'abierta';
    $puedeEnviar = in_array($estado, ['lista', 'enviada'], true);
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
        <p>Mientras está abierta puedes sumar y corregir gastos. Al dejarla lista se arma la rendición en PDF.</p>
    <?php elseif ($estado === 'lista') : ?>
        <p>Lista para descargar o enviar. Cuando te paguen, márcala reembolsada. Si falta algo, puedes volver a abrirla.</p>
    <?php elseif ($estado === 'enviada') : ?>
        <p>Enviada<?= (string) ($reembolso['canal'] ?? '') === 'correo' ? ' por correo a ' . esc((string) ($reembolso['destino'] ?? '')) : ' por WhatsApp' ?>. Cuando te paguen, márcala reembolsada.</p>
    <?php else : ?>
        <p>La marcaste reembolsada. Queda como registro tuyo.</p>
    <?php endif ?>
    <div class="acciones">
        <a class="boton claro" href="<?= base_url('reembolsos') ?>">Volver</a>
        <?php if ($gastos !== []) : ?>
            <a class="boton" href="<?= base_url('reembolsos/' . $reembolso['id'] . '/pdf') ?>">Descargar PDF</a>
        <?php endif ?>
        <?php if ($abierta) : ?>
            <form class="plano" method="post" action="<?= base_url('reembolsos/' . $reembolso['id'] . '/lista') ?>">
                <?= csrf_field() ?>
                <button class="boton" type="submit">Dejar lista</button>
            </form>
        <?php elseif ($puedeEnviar) : ?>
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

<?php if ($puedeEnviar && $gastos !== []) : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Enviar la rendición</h2>
            <span>El PDF lleva el detalle y un cuadro con la copia de cada respaldo.</span>
        </div>
        <form method="post" action="<?= base_url('reembolsos/' . $reembolso['id'] . '/enviar') ?>">
            <?= csrf_field() ?>
            <label>Correo de destino
                <input type="email" name="destino" required maxlength="160" value="<?= esc(old('destino', (string) ($reembolso['destino'] ?? ''))) ?>" placeholder="institucion@correo.cl">
            </label>
            <button class="boton" type="submit">Enviar por correo</button>
        </form>
        <form method="post" action="<?= base_url('reembolsos/' . $reembolso['id'] . '/whatsapp') ?>">
            <?= csrf_field() ?>
            <p>WhatsApp no sale desde Rindete. Descarga el PDF, mándalo tú y deja el registro aquí.</p>
            <button class="boton claro" type="submit">La envié por WhatsApp</button>
        </form>
    </section>
<?php endif ?>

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
