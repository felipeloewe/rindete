<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1>Nuevo reembolso</h1>
        <p>Elige la institución y el proyecto o ítem. No parte de un fondo: el total es la suma de los gastos.</p>
    </div>
</header>
<?php if ($instituciones === []) : ?>
    <p class="bloque">Antes anota la institución a la que le vas a pedir el reembolso.</p>
    <p class="acciones"><a class="boton" href="<?= base_url('reembolsos') ?>">Ir a instituciones</a></p>
<?php else : ?>
    <section class="bloque">
        <form method="post" action="<?= base_url('reembolsos') ?>">
            <?= csrf_field() ?>
            <label>Institución
                <select name="institucion_id" required>
                    <option value="">Selecciona</option>
                    <?php foreach ($instituciones as $institucion) : ?>
                        <option value="<?= esc((string) $institucion['id']) ?>"<?= (string) old('institucion_id') === (string) $institucion['id'] ? ' selected' : '' ?>><?= esc($institucion['nombre']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Proyecto o ítem
                <input name="titulo" required maxlength="140" value="<?= esc(old('titulo', '')) ?>" placeholder="Terreno norte, marzo">
            </label>
            <label>Nota
                <textarea name="nota" maxlength="500" placeholder="Qué cubre este reembolso."><?= esc(old('nota', '')) ?></textarea>
            </label>
            <p class="acciones">
                <a class="boton claro" href="<?= base_url('reembolsos') ?>">Cancelar</a>
                <button class="boton" type="submit">Abrir reembolso</button>
            </p>
        </form>
    </section>
<?php endif ?>
<?= $this->endSection() ?>
