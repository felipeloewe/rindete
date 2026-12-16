<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
    $valor = static function (string $campo, string $defecto = '') use ($gasto): string {
        return (string) old($campo, $gasto[$campo] ?? $defecto);
    };
?>
<header class="pagina">
    <div>
        <h1>Editar gasto</h1>
        <p><?= esc($reembolso['titulo']) ?>. Este gasto no entra a la empresa.</p>
    </div>
</header>
<section class="bloque">
    <form method="post" enctype="multipart/form-data" action="<?= base_url('reembolsos/' . $reembolso['id'] . '/gastos/' . $gasto['id']) ?>">
        <?= csrf_field() ?>
        <div class="grid-2">
            <label>Concepto
                <input name="concepto" required maxlength="140" value="<?= esc($valor('concepto')) ?>">
            </label>
            <label>Proveedor
                <input name="proveedor" required maxlength="140" value="<?= esc($valor('proveedor')) ?>">
            </label>
        </div>
        <div class="grid-2">
            <label>Fecha del gasto
                <input type="date" name="fecha" required value="<?= esc($valor('fecha')) ?>">
            </label>
            <label>Monto (<?= esc($moneda) ?>)
                <input name="monto" inputmode="decimal" required value="<?= esc($valor('monto')) ?>">
            </label>
        </div>
        <label>Nota
            <textarea name="nota" maxlength="500"><?= esc($valor('nota')) ?></textarea>
        </label>
        <label>Comprobante
            <input type="file" name="comprobante" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf">
            <small>JPG, PNG, WEBP o PDF. Máximo 5 MB.</small>
        </label>
        <?php if ((string) $gasto['comprobante'] !== '') : ?>
            <p><a href="<?= base_url('reembolsos/' . $reembolso['id'] . '/gastos/' . $gasto['id'] . '/comprobante') ?>">Ver comprobante actual</a></p>
            <label class="cheque"><input type="checkbox" name="quitar_comprobante" value="1"> Quitar comprobante actual</label>
        <?php endif ?>
        <p class="acciones">
            <a class="boton claro" href="<?= base_url('reembolsos/' . $reembolso['id']) ?>">Cancelar</a>
            <button class="boton" type="submit">Guardar gasto</button>
        </p>
    </form>
</section>
<?= $this->endSection() ?>
