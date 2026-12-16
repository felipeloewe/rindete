<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1>Reembolsos</h1>
        <p>Gastos que hiciste para otra institución y quieres que te devuelvan. No entran a los gastos ni a las rendiciones de la empresa.</p>
    </div>
    <a class="boton" href="<?= base_url('reembolsos/nuevo') ?>">Nuevo reembolso</a>
</header>

<section class="caja">
    <div class="caja-cabeza">
        <h2>Instituciones</h2>
        <span>Las anotas tú. No son empresas del sistema.</span>
    </div>
    <form method="post" action="<?= base_url('reembolsos/instituciones') ?>">
        <?= csrf_field() ?>
        <div class="grid-2">
            <label>Nombre
                <input name="nombre" required maxlength="140" value="<?= esc(old('nombre', '')) ?>" placeholder="Municipalidad, fundación, cliente…">
            </label>
            <label>Nota
                <input name="nota" maxlength="500" value="<?= esc(old('nota', '')) ?>" placeholder="Contacto o convenio, si quieres recordarlo.">
            </label>
        </div>
        <button class="boton" type="submit">Anotar institución</button>
    </form>
    <?php if ($instituciones === []) : ?>
        <p>Todavía no hay instituciones. Anota la primera y después abre un reembolso.</p>
    <?php else : ?>
        <table class="tabla">
            <thead>
                <tr><th>Institución</th><th>Reembolsos</th><th></th></tr>
            </thead>
            <tbody>
                <?php foreach ($instituciones as $institucion) : ?>
                    <tr>
                        <td>
                            <?= esc($institucion['nombre']) ?>
                            <?php if ((string) $institucion['nota'] !== '') : ?>
                                <small><?= esc($institucion['nota']) ?></small>
                            <?php endif ?>
                            <details>
                                <summary>Corregir</summary>
                                <form method="post" action="<?= base_url('reembolsos/instituciones/' . $institucion['id']) ?>">
                                    <?= csrf_field() ?>
                                    <label>Nombre
                                        <input name="nombre" required maxlength="140" value="<?= esc($institucion['nombre']) ?>">
                                    </label>
                                    <label>Nota
                                        <input name="nota" maxlength="500" value="<?= esc($institucion['nota']) ?>">
                                    </label>
                                    <button class="boton claro" type="submit">Guardar</button>
                                </form>
                            </details>
                        </td>
                        <td><?= esc((string) ($conteo[(int) $institucion['id']] ?? 0)) ?></td>
                        <td>
                            <?php if (($conteo[(int) $institucion['id']] ?? 0) === 0) : ?>
                                <form class="plano" method="post" action="<?= base_url('reembolsos/instituciones/' . $institucion['id'] . '/eliminar') ?>">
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

<section class="caja">
    <div class="caja-cabeza">
        <h2>Por proyecto</h2>
        <span>Cada reembolso junta los gastos de un proyecto o ítem.</span>
    </div>
    <?php if ($instituciones !== []) : ?>
        <form class="filtros" method="get" action="<?= base_url('reembolsos') ?>">
            <label>Institución
                <select name="institucion">
                    <option value="0">Todas</option>
                    <?php foreach ($instituciones as $institucion) : ?>
                        <option value="<?= esc((string) $institucion['id']) ?>"<?= $filtro === (int) $institucion['id'] ? ' selected' : '' ?>><?= esc($institucion['nombre']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <button class="boton claro" type="submit">Filtrar</button>
        </form>
    <?php endif ?>
    <?php if ($items === []) : ?>
        <p><?= $filtro > 0 ? 'Esa institución no tiene reembolsos.' : 'Todavía no hay reembolsos.' ?></p>
    <?php else : ?>
        <table class="tabla">
            <thead>
                <tr><th>Reembolso</th><th>Gastos</th><th>Total</th><th>Estado</th></tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item) : ?>
                    <?php $total = $totales[(int) $item['id']] ?? ['cantidad' => 0, 'monto' => 0, 'moneda' => $moneda]; ?>
                    <tr>
                        <td>
                            <a href="<?= base_url('reembolsos/' . $item['id']) ?>"><?= esc($item['titulo']) ?></a>
                            <small><?= esc($nombres[(int) $item['institucion_id']] ?? 'Institución') ?> · <?= esc(date('d/m/Y', strtotime((string) $item['creada']))) ?></small>
                        </td>
                        <td><?= esc((string) $total['cantidad']) ?></td>
                        <td><?= esc(\App\Libraries\Montos::formato((float) $total['monto'], (string) $total['moneda'])) ?></td>
                        <td><span class="<?= esc(\App\Libraries\Estados::claseReembolso((string) $item['estado']), 'attr') ?>"><?= esc(\App\Libraries\Estados::reembolso((string) $item['estado'])) ?></span></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>
</section>
<?= $this->endSection() ?>
