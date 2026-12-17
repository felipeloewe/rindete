<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1>Conceptos de remuneración</h1>
        <p>El administrador los elige al cargar una cuenta que pasa a la liquidación y al clasificar una categoría. Viático, Asignación y Bien vienen con el sistema. Los demás los creas aquí.</p>
    </div>
</header>
<section class="bloque">
    <h2>Nuevo concepto</h2>
    <form method="post" action="<?= base_url('master/conceptos') ?>">
        <?= csrf_field() ?>
        <label>Nombre
            <input name="nombre" maxlength="80" required value="<?= esc(old('nombre', '')) ?>" placeholder="Colación">
        </label>
        <button class="boton" type="submit">Crear concepto</button>
    </form>
</section>
<section class="bloque">
    <h2>Conceptos</h2>
    <table class="tabla">
        <thead>
            <tr>
                <th>Nombre</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($conceptos as $concepto) : ?>
                <?php $fijo = (new \App\Libraries\ConceptosRemuneracion())->esFija((string) $concepto['codigo']); ?>
                <tr>
                    <td>
                        <form method="post" action="<?= base_url('master/conceptos/' . $concepto['id']) ?>">
                            <?= csrf_field() ?>
                            <input name="nombre" maxlength="80" required value="<?= esc($concepto['nombre']) ?>">
                            <button class="boton claro" type="submit">Guardar nombre</button>
                        </form>
                    </td>
                    <td>
                        <?php if ($fijo) : ?>
                            Viene con el sistema
                        <?php else : ?>
                            <form method="post" action="<?= base_url('master/conceptos/' . $concepto['id'] . '/quitar') ?>">
                                <?= csrf_field() ?>
                                <button class="boton claro" type="submit">Quitar</button>
                            </form>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
        </tbody>
    </table>
</section>
<?= $this->endSection() ?>
