<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1>Clases de cuenta</h1>
        <p>El administrador las elige al cargar una cuenta. Genérica y Remuneración vienen con el sistema. Las demás las creas aquí.</p>
    </div>
</header>
<section class="bloque">
    <h2>Nueva clase</h2>
    <form method="post" action="<?= base_url('master/clases') ?>">
        <?= csrf_field() ?>
        <div class="grid-2">
            <label>Nombre
                <input name="nombre" maxlength="80" required value="<?= esc(old('nombre', '')) ?>" placeholder="Anticipo">
            </label>
            <label>Qué hace
                <select name="uso">
                    <?php foreach ($usos as $clave => $texto) : ?>
                        <option value="<?= esc($clave) ?>" <?= old('uso', 'gasto') === $clave ? 'selected' : '' ?>><?= esc($texto) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
        </div>
        <button class="boton" type="submit">Crear clase</button>
    </form>
</section>
<section class="bloque">
    <h2>Clases</h2>
    <table class="tabla">
        <thead>
            <tr>
                <th>Nombre</th>
                <th>Uso</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($clases as $clase) : ?>
                <?php $fija = (new \App\Libraries\ClasesCuenta())->esFija((string) $clase['codigo']); ?>
                <tr>
                    <td>
                        <form method="post" action="<?= base_url('master/clases/' . $clase['id']) ?>">
                            <?= csrf_field() ?>
                            <input name="nombre" maxlength="80" required value="<?= esc($clase['nombre']) ?>">
                            <button class="boton claro" type="submit">Guardar nombre</button>
                        </form>
                    </td>
                    <td><?= esc($usos[$clase['uso']] ?? $clase['uso']) ?></td>
                    <td>
                        <?php if ($fija) : ?>
                            Viene con el sistema
                        <?php else : ?>
                            <form method="post" action="<?= base_url('master/clases/' . $clase['id'] . '/quitar') ?>">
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
