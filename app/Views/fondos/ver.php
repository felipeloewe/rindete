<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1><?= esc($solicitud['motivo']) ?></h1>
        <p><span class="<?= esc(\App\Libraries\Estados::claseSolicitud((string) $solicitud['estado']), 'attr') ?>"><?= esc(\App\Libraries\Estados::solicitud((string) $solicitud['estado'])) ?></span><?php if (in_array((string) $solicitud['estado'], ['aceptada', 'en_aprobacion'], true)) : ?> <span class="chip">No entregada</span><?php endif ?><?php if ($fondo !== null && (string) ($fondo['medio'] ?? '') === 'global' && (int) ($fondo['en_cuenta'] ?? 0) === 1) : ?> <span class="check-verde" title="La API confirmó el abono">✓</span><?php elseif ($fondo !== null && (string) ($fondo['medio'] ?? '') === 'global') : ?> <span class="chip">Abono pendiente</span><?php endif ?></p>
    </div>
    <a class="boton claro" href="<?= base_url('fondos') ?>">Volver</a>
</header>
<section class="caja">
    <div class="caja-cabeza">
        <h2>La solicitud</h2>
    </div>
    <dl class="ficha">
        <div><dt>Persona</dt><dd><?= esc($nombres[(int) $solicitud['usuario_id']] ?? '') ?></dd></div>
        <?php if (trim((string) ($solicitud['descripcion'] ?? '')) !== '') : ?>
            <div><dt>Descripción</dt><dd><?= esc((string) $solicitud['descripcion']) ?></dd></div>
        <?php endif ?>
        <?php if ($categoria !== null) : ?>
            <div><dt>Gasto</dt><dd><?= esc($categoria['nombre'] ?? '') ?></dd></div>
        <?php endif ?>
        <div><dt>Monto</dt><dd><?= esc(\App\Libraries\Montos::formato((float) $solicitud['monto'], (string) $solicitud['moneda'])) ?></dd></div>
        <div><dt>Pedida el</dt><dd><?= esc(date('d/m/Y', strtotime((string) $solicitud['creada']))) ?></dd></div>
        <?php if ($fondo !== null) : ?>
            <div><dt>Saldo por rendir</dt><dd><?= esc(\App\Libraries\Montos::formato((float) $fondo['saldo'], (string) $fondo['moneda'])) ?></dd></div>
            <?php if ((string) ($fondo['track_id'] ?? '') !== '') : ?>
                <div><dt>Transacción Global66</dt><dd><?= esc((string) $fondo['track_id']) ?></dd></div>
            <?php endif ?>
        <?php endif ?>
    </dl>
    <?php if ($solicitud['detalle'] !== '') : ?>
        <p class="aviso nota"><?= esc($solicitud['detalle']) ?></p>
    <?php endif ?>
</section>
<?php if ($flujo !== []) : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Aceptación</h2>
            <span>En el orden del flujo de la empresa.</span>
        </div>
        <ol class="flujo">
            <?php foreach ($flujo as $paso) : ?>
                <li class="flujo-<?= esc(str_replace(['ó', ' '], ['o', '-'], $paso['estado']), 'attr') ?>">
                    <strong><?= esc($nombres[$paso['usuario_id']] ?? '') ?></strong>
                    <span>
                        <?php if ($paso['estado'] === 'turno') : ?>
                            Le toca decidir
                        <?php elseif ($paso['estado'] === 'pendiente') : ?>
                            Espera su turno
                        <?php else : ?>
                            <?= esc(ucfirst($paso['estado'])) ?> el <?= esc($paso['fecha']) ?><?= $paso['detalle'] !== '' ? ': ' . esc($paso['detalle']) : '' ?>
                        <?php endif ?>
                    </span>
                </li>
            <?php endforeach ?>
        </ol>
    </section>
<?php endif ?>
<?php if ($turno && $solicitud['estado'] === 'en_aceptacion') : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Tu decisión</h2>
            <span>Al aceptar, pasa a la siguiente persona del flujo o queda lista para entregar.</span>
        </div>
        <div class="acciones">
            <form class="plano" method="post" action="<?= base_url('fondos/' . $solicitud['id'] . '/aceptar') ?>">
                <?= csrf_field() ?>
                <button class="boton" type="submit">Aceptar</button>
            </form>
            <form class="plano" method="post" action="<?= base_url('fondos/' . $solicitud['id'] . '/rechazar') ?>">
                <?= csrf_field() ?>
                <input name="detalle" maxlength="180" placeholder="Por qué la rechazas">
                <button class="boton claro" type="submit">Rechazar</button>
            </form>
        </div>
    </section>
<?php endif ?>
<?php if (! empty($puedeDeshacer)) : ?>
    <section class="caja caja-admin">
        <div class="caja-cabeza">
            <h2>La entrega quedó marcada</h2>
            <span>El dinero no salió por la nómina.</span>
        </div>
        <p>Si el dinero no salió, anula la entrega. La solicitud vuelve a aceptada y puedes elegir otra modalidad.</p>
        <div class="acciones">
            <form class="plano" method="post" action="<?= base_url('fondos/' . $solicitud['id'] . '/deshacer') ?>">
                <?= csrf_field() ?>
                <button class="boton claro" type="submit">Anular entrega</button>
            </form>
        </div>
    </section>
<?php endif ?>
<?php if ($tesoreria && $solicitud['estado'] === 'en_aprobacion') : ?>
    <section class="caja caja-admin">
        <div class="caja-cabeza">
            <h2>Aprobación</h2>
            <span>Supera el límite configurado.</span>
        </div>
        <dl class="ficha">
            <div><dt>Límite</dt><dd><?= esc(\App\Libraries\Montos::formato((float) $limite, (string) $solicitud['moneda'])) ?></dd></div>
            <div><dt>Exceso</dt><dd><?= esc(\App\Libraries\Montos::formato(max(0, (float) $solicitud['monto'] - (float) $limite), (string) $solicitud['moneda'])) ?></dd></div>
        </dl>
        <form method="post" action="<?= base_url('fondos/' . $solicitud['id'] . '/aprobar') ?>">
            <?= csrf_field() ?>
            <button class="boton" type="submit">Aprobar</button>
        </form>
    </section>
<?php endif ?>
<?php if ($tesoreria && $solicitud['estado'] === 'aceptada') : ?>
    <?php $medioElegido = (string) ($solicitud['medio'] ?? ''); ?>
    <section class="caja caja-admin" id="entrega">
        <div class="caja-cabeza">
            <h2>Forma de entrega</h2>
            <span><?= esc(\App\Libraries\EntregaFondos::MODOS[$medioElegido] ?? 'Sin elegir') ?>. Se puede cambiar hasta ratificar.</span>
        </div>
        <?php if (! empty($tdValidada)) : ?>
            <p>La tarjeta TD Global de esta persona está validada.</p>
        <?php else : ?>
            <p>La TD Global queda disponible cuando la tarjeta de esta persona está validada en Usuarios.</p>
        <?php endif ?>
        <div class="acciones">
            <?php foreach (\App\Libraries\EntregaFondos::MODOS as $clave => $texto) : ?>
                <?php if (! \App\Libraries\EntregaFondos::permite($persona ?? [], $clave)) continue; ?>
                <form class="plano" method="post" action="<?= base_url('fondos/' . $solicitud['id'] . '/medio') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="medio" value="<?= esc($clave) ?>">
                    <button class="boton<?= $medioElegido === $clave ? '' : ' claro' ?>" type="submit"><?= esc($texto) ?></button>
                </form>
            <?php endforeach ?>
        </div>
        <?php if ($medioElegido === 'banco') : ?>
            <p>Entra a la nómina. El fondo nace cuando ratificas que el banco pagó.</p>
            <p><a class="boton" href="<?= base_url('fondos/nomina') ?>">Ir a la nómina</a></p>
        <?php elseif (isset(\App\Libraries\EntregaFondos::MODOS[$medioElegido])) : ?>
            <form method="post" action="<?= base_url('fondos/' . $solicitud['id'] . '/ratificar') ?>">
                <?= csrf_field() ?>
                <button class="boton" type="submit">Ratificar entrega</button>
            </form>
        <?php else : ?>
            <p>Elige la modalidad. La entrega queda ratificada en un segundo paso.</p>
        <?php endif ?>
    </section>
<?php endif ?>
<?php if ($tesoreria && $fondo !== null && (string) ($fondo['medio'] ?? '') === 'global' && (int) ($fondo['en_cuenta'] ?? 0) !== 1) : ?>
    <section class="caja caja-admin">
        <div class="caja-cabeza">
            <h2>Abono en la TD Global</h2>
            <span>La entrega está ratificada. Falta que la API vea el dinero.</span>
        </div>
        <p>Consulta la billetera entre el día de la solicitud y el día en que se ratificó la entrega. Si esa billetera no lista movimientos, también se revisa la cuenta principal. El check aparece si hay un abono del mismo monto y la misma moneda, pagado o aceptado, y el saldo de la billetera ya lo cubre.</p>
        <form method="post" action="<?= base_url('fondos/' . $solicitud['id'] . '/consultar') ?>">
            <?= csrf_field() ?>
            <button class="boton" type="submit">Consultar billetera</button>
        </form>
    </section>
<?php endif ?>
<?php if (($tesoreria || (! empty($esDueno) && ! empty($puedeRendir))) && $fondo !== null && (string) ($fondo['medio'] ?? '') === 'global' && (string) $fondo['estado'] === 'abierto') : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Cargos de la tarjeta</h2>
            <span>Se asocian a un gasto de este fondo.</span>
        </div>
        <p>Trae los movimientos desde que se entregó el fondo. Un traspaso entre cuentas de Global66 no es un gasto. El cargo de la tarjeta sí: eliges la categoría y queda en la rendición, todavía sin comprobante.</p>
        <form method="post" action="<?= base_url('fondos/' . $solicitud['id'] . '/movimientos') ?>">
            <?= csrf_field() ?>
            <button class="boton" type="submit">Traer movimientos</button>
        </form>
        <?php if (($cargos ?? []) === []) : ?>
            <p>No hay cargos de la tarjeta pendientes en este fondo.</p>
        <?php else : ?>
            <table class="tabla">
                <thead><tr><th>Fecha</th><th>Movimiento</th><th>Monto</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($cargos as $cargo) : ?>
                        <tr>
                            <td><?= esc(date('d/m/Y', strtotime((string) $cargo['ocurrido']))) ?></td>
                            <td><?= esc((string) $cargo['detalle']) ?></td>
                            <td><?= esc(\App\Libraries\Montos::formato((float) $cargo['monto'], (string) $cargo['moneda'])) ?></td>
                            <td>
                                <?php if (($categorias ?? []) === []) : ?>
                                    <span>Falta una categoría de gasto.</span>
                                <?php else : ?>
                                    <form method="post" action="<?= base_url('fondos/' . $solicitud['id'] . '/movimientos/' . $cargo['id'] . '/rendir') ?>">
                                        <?= csrf_field() ?>
                                        <select name="categoria_id">
                                            <?php foreach ($categorias as $categoriaGasto) : ?>
                                                <option value="<?= esc($categoriaGasto['id']) ?>"><?= esc($categoriaGasto['nombre']) ?></option>
                                            <?php endforeach ?>
                                        </select>
                                        <button class="boton" type="submit">Asociar al fondo</button>
                                    </form>
                                <?php endif ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        <?php endif ?>
    </section>
<?php endif ?>
<?php if (! empty($puedeRendir) && ! empty($esDueno) && $fondo !== null && (string) $fondo['estado'] === 'abierto') : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Rendir</h2>
            <span>Suma los gastos legalizados a este fondo.</span>
        </div>
        <?php if ((int) ($rendicionId ?? 0) > 0) : ?>
            <a class="boton" href="<?= base_url('rendiciones/' . $rendicionId) ?>">Ver rendición</a>
        <?php else : ?>
            <form method="post" action="<?= base_url('fondos/' . $solicitud['id'] . '/rendir') ?>">
                <?= csrf_field() ?>
                <button class="boton" type="submit">Rendir este fondo</button>
            </form>
        <?php endif ?>
    </section>
<?php elseif (! empty($esDueno) && in_array((string) $solicitud['estado'], ['aceptada', 'en_aprobacion'], true)) : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Rendir</h2>
        </div>
        <p>Cuando se ratifique la entrega, aquí podrás rendir el fondo con los gastos legalizados.</p>
    </section>
<?php endif ?>
<?= $this->endSection() ?>
