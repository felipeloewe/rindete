<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1>Pedir fondo</h1>
        <p>Motivo, descripción y monto. Si una regla lo detiene, la solicitud queda ahí.</p>
    </div>
</header>
<section class="bloque">
    <form method="post" action="<?= base_url('fondos') ?>">
        <?= csrf_field() ?>
        <label>Motivo
            <input name="motivo" required maxlength="180" value="<?= esc(old('motivo', '')) ?>" placeholder="Viaje a Concepción, noviembre">
        </label>
        <label>Descripción larga
            <textarea name="descripcion" required maxlength="100" rows="3" placeholder="Qué cubre este fondo"><?= esc(old('descripcion', '')) ?></textarea>
            <small>Hasta 100 caracteres.</small>
        </label>
        <label>Monto (<?= esc($moneda) ?>)
            <input name="monto" inputmode="decimal" required value="<?= esc(old('monto', '')) ?>" placeholder="0">
            <?php if ($maximo > 0) : ?>
                <small>El máximo de una rendición es <?= esc(\App\Libraries\Montos::formato($maximo, $moneda)) ?>.</small>
            <?php endif ?>
        </label>
        <details class="informate"<?= old('categoria_id') ? ' open' : '' ?>>
            <summary>La rendición es de un solo ítem</summary>
            <label>Gasto
                <select name="categoria_id">
                    <option value="">Selecciona</option>
                    <?php foreach ($categorias as $categoria) : ?>
                        <option value="<?= esc($categoria['id']) ?>" <?= old('categoria_id') === (string) $categoria['id'] ? 'selected' : '' ?>><?= esc($categoria['nombre']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <p>Elige ese gasto. Si la rendición lleva varios, el gasto se anota al rendir cada uno.</p>
        </details>
        <div class="acciones">
            <a class="boton claro" href="<?= base_url('fondos') ?>">Cancelar</a>
            <button class="boton" type="submit">Enviar solicitud</button>
        </div>
    </form>
</section>
<?= $this->endSection() ?>
