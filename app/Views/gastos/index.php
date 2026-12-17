<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <h1>Gastos</h1>
    <div class="lado">
        <?php if (! empty($esAdmin)) : ?>
            <a class="boton claro" href="<?= base_url('gastos/legalizados') ?>">Documentos legalizados</a>
        <?php endif ?>
        <?php if (! empty($puedeRendir)) : ?>
            <a class="boton" href="<?= base_url('gastos/nuevo') ?>">Nuevo gasto</a>
        <?php endif ?>
    </div>
</header>
<section class="bloque">
    <form class="filtros" method="get" action="<?= base_url('gastos') ?>">
        <label>Buscar
            <input name="q" value="<?= esc($q) ?>" placeholder="Concepto, proveedor o documento">
        </label>
        <label>Estado
            <select name="estado">
                <option value="">Todos</option>
                <?php foreach (['observado' => 'Observado', 'legalizado' => 'Legalizado', 'en_rendicion' => 'En rendición', 'aprobado' => 'Aprobado'] as $codigo => $etiqueta) : ?>
                    <option value="<?= esc($codigo) ?>" <?= $estado === $codigo ? 'selected' : '' ?>><?= esc($etiqueta) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label>Categoría
            <select name="categoria">
                <option value="">Todas</option>
                <?php foreach ($categorias as $cat) : ?>
                    <option value="<?= esc($cat['id']) ?>" <?= (string) $categoria === (string) $cat['id'] ? 'selected' : '' ?>><?= esc($cat['nombre']) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <button class="boton claro" type="submit">Filtrar</button>
    </form>
</section>
<?php if (($entradas ?? []) !== []) : ?>
    <section class="bloque">
        <h2>Boletas por confirmar</h2>
        <?php foreach ($entradas as $entrada) : ?>
            <article>
                <p>
                    <?= $entrada['canal'] === 'correo' ? 'Llegó al correo desde ' . esc($entrada['emisor']) : 'Llegó por WhatsApp desde ' . esc($entrada['emisor']) ?>.
                    <?php if ($entrada['usuario_id'] === null) : ?>
                        El teléfono de origen no está en las personas.
                    <?php endif ?>
                </p>
                <?php if ((string) ($entrada['texto'] ?? '') !== '') : ?>
                    <p><?= esc($entrada['texto']) ?></p>
                <?php endif ?>
                <p class="lado">
                    <?php if ((string) ($entrada['comprobante'] ?? '') !== '') : ?>
                        <a class="boton claro" href="<?= base_url('gastos/entradas/' . $entrada['id']) ?>">Ver archivo</a>
                    <?php endif ?>
                    <?php if ((int) ($entrada['usuario_id'] ?? 0) === (int) ($yo ?? 0)) : ?>
                        <a class="boton" href="<?= base_url('gastos/nuevo?entrada=' . $entrada['id']) ?>">Cargar como gasto</a>
                    <?php endif ?>
                </p>
                <form method="post" action="<?= base_url('gastos/entradas/' . $entrada['id'] . '/tomar') ?>">
                    <?= csrf_field() ?>
                    <button class="boton claro" type="submit">Ya quedó en un gasto</button>
                </form>
            </article>
        <?php endforeach ?>
    </section>
<?php endif ?>
<?php if ($items === []) : ?>
    <p class="bloque">Todavía no hay gastos con ese filtro.</p>
<?php else : ?>
    <table class="tabla">
        <thead>
            <tr><th>Gasto</th><th>Fecha</th><th>Monto</th><th>Estado</th></tr>
        </thead>
        <tbody>
            <?php foreach ($items as $gasto) : ?>
                <tr>
                    <td>
                        <a href="<?= base_url('gastos/' . $gasto['id']) ?>"><?= esc($gasto['concepto']) ?></a>
                        <small><?= esc($gasto['proveedor']) ?> · <?= esc($nombres[(int) $gasto['categoria_id']] ?? '') ?> · <?= esc($personas[(int) $gasto['usuario_id']] ?? '') ?></small>
                    </td>
                    <td><?= esc(date('d/m/Y', strtotime((string) $gasto['fecha']))) ?></td>
                    <td><?= esc(\App\Libraries\Montos::formato((float) $gasto['monto'], (string) $gasto['moneda'])) ?></td>
                    <td><span class="<?= esc(\App\Libraries\Estados::clase((string) $gasto['estado']), 'attr') ?>"><?= esc(\App\Libraries\Estados::gasto((string) $gasto['estado'])) ?></span></td>
                </tr>
            <?php endforeach ?>
        </tbody>
    </table>
    <?php if ($pager->getPageCount() > 1) : ?>
        <nav class="paginacion" aria-label="Páginas de gastos">
            <?= $pager->links() ?>
        </nav>
    <?php endif ?>
<?php endif ?>
<?= $this->endSection() ?>
