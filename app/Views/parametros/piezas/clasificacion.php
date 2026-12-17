<?php foreach ($categorias as $categoria) : ?>
    <?php $cuentaActual = (int) ($enlaces[(int) $categoria['id']] ?? 0); ?>
    <form method="post" action="<?= base_url('parametros/clasificacion') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="categoria_id" value="<?= esc($categoria['id']) ?>">
        <div class="grid-2">
            <label>Categoría
                <input value="<?= esc($categoria['nombre']) ?>" readonly>
            </label>
            <label>Cuenta genérica
                <select name="cuenta_id">
                    <option value="0">Sin cuenta</option>
                    <?php foreach ($cuentas as $cuenta) : ?>
                        <?php if (! (new \App\Libraries\ClasesCuenta())->esGasto((string) $cuenta['clase'])) continue; ?>
                        <option value="<?= esc($cuenta['id']) ?>" <?= $cuentaActual === (int) $cuenta['id'] ? 'selected' : '' ?>><?= esc($cuenta['codigo']) ?> <?= esc($cuenta['nombre']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
        </div>
        <label>Concepto de remuneración
            <select name="concepto">
                <option value="">No se traspasa</option>
                <?php foreach ($conceptos as $clave => $texto) : ?>
                    <option value="<?= esc($clave) ?>" <?= (string) ($categoria['concepto'] ?? '') === $clave ? 'selected' : '' ?>><?= esc($texto) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <button class="boton" type="submit">Guardar</button>
    </form>
<?php endforeach ?>
