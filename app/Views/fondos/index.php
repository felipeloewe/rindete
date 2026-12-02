<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1>Fondos</h1>
        <p><?= $tesoreria ? 'Las solicitudes de toda la empresa: quién acepta, qué falta entregar y cuánto queda por rendir.' : 'Pide el dinero por rendir y sigue su aceptación.' ?></p>
    </div>
    <div class="lado">
        <?php if ($tesoreria) : ?>
            <span class="rol rol-admin"><?= esc($marca) ?></span>
            <a class="boton claro" href="<?= base_url('fondos/pagos') ?>">Pagos</a>
            <a class="boton claro" href="<?= base_url('fondos/nomina') ?>">Nómina</a>
        <?php endif ?>
        <?php if ($puedeRendir || $tesoreria) : ?>
            <button class="boton" type="button" onclick="document.getElementById('pedir-fondo').showModal()"><?= $puedeRendir ? 'Pedir fondo' : 'Crear fondo' ?></button>
        <?php endif ?>
    </div>
</header>
<?php if ($puedeRendir || $tesoreria) : ?>
    <dialog class="popup popup-ancho" id="pedir-fondo">
        <h2><?= $tesoreria ? 'Pedir o crear un fondo' : 'Pedir fondo' ?></h2>
        <p>Motivo, descripción y monto. Si supera el límite, queda en aprobación.</p>
        <form method="post" action="<?= base_url('fondos') ?>">
            <?= csrf_field() ?>
            <?php if ($tesoreria) : ?>
                <label>Persona
                    <select name="usuario_id">
                        <?php foreach ($personas as $persona) : ?>
                            <option value="<?= esc((string) $persona['id']) ?>"><?= esc($persona['nombre']) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            <?php endif ?>
            <label>Motivo
                <input name="motivo" required maxlength="180" placeholder="Viaje a Concepción, noviembre">
            </label>
            <label>Descripción larga
                <textarea name="descripcion" required maxlength="100" rows="3" placeholder="Qué cubre este fondo"></textarea>
                <small>Hasta 100 caracteres.</small>
            </label>
            <label>Monto (<?= esc($moneda) ?>)
                <input name="monto" inputmode="decimal" required placeholder="0">
                <?php if ($maximo > 0) : ?>
                    <small>Tu límite es <?= esc(\App\Libraries\Montos::formato($maximo, $moneda)) ?>.</small>
                <?php endif ?>
            </label>
            <details class="informate">
                <summary>La rendición es de un solo ítem</summary>
                <label>Gasto
                    <select name="categoria_id">
                        <option value="">Selecciona</option>
                        <?php foreach ($categorias as $categoria) : ?>
                            <option value="<?= esc($categoria['id']) ?>"><?= esc($categoria['nombre']) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            </details>
            <div class="acciones">
                <button class="boton claro" type="button" onclick="document.getElementById('pedir-fondo').close()">Cancelar</button>
                <button class="boton" type="submit">Enviar solicitud</button>
            </div>
        </form>
    </dialog>
<?php endif ?>
<?php if ($enAprobacion !== []) : ?>
    <section class="caja caja-admin">
        <div class="caja-cabeza">
            <h2>En aprobación</h2>
            <span>Superan el límite. Falta entregarlas.</span>
        </div>
        <table class="tabla">
            <thead><tr><th>Solicitud</th><th>Límite</th><th>Exceso</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($enAprobacion as $item) : ?>
                    <?php $tope = (float) ($limites[(int) $item['usuario_id']] ?? 0); $exceso = max(0, (float) $item['monto'] - $tope); ?>
                    <tr>
                        <td>
                            <a href="<?= base_url('fondos/' . $item['id']) ?>"><?= esc($item['motivo']) ?></a>
                            <small><?= esc($nombres[(int) $item['usuario_id']] ?? '') ?></small>
                        </td>
                        <td><?= esc(\App\Libraries\Montos::formato($tope, (string) $item['moneda'])) ?></td>
                        <td><?= esc(\App\Libraries\Montos::formato($exceso, (string) $item['moneda'])) ?></td>
                        <td>
                            <form class="plano" method="post" action="<?= base_url('fondos/' . $item['id'] . '/aprobar') ?>">
                                <?= csrf_field() ?>
                                <button class="boton" type="submit">Aprobar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </section>
<?php endif ?>
<?php if ($enTurno !== []) : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Esperan tu aceptación</h2>
            <span>Te toca decidir en el flujo.</span>
        </div>
        <table class="tabla">
            <thead><tr><th>Solicitud</th><th>Monto</th><th>Decisión</th></tr></thead>
            <tbody>
                <?php foreach ($enTurno as $item) : ?>
                    <tr>
                        <td>
                            <a href="<?= base_url('fondos/' . $item['id']) ?>"><?= esc($item['motivo']) ?></a>
                            <small><?= esc($nombres[(int) $item['usuario_id']] ?? '') ?> · <?= esc(date('d/m/Y', strtotime((string) $item['creada']))) ?></small>
                        </td>
                        <td><?= esc(\App\Libraries\Montos::formato((float) $item['monto'], (string) $item['moneda'])) ?></td>
                        <td>
                            <form class="plano" method="post" action="<?= base_url('fondos/' . $item['id'] . '/aceptar') ?>">
                                <?= csrf_field() ?>
                                <button class="boton" type="submit">Aceptar</button>
                                <a class="boton claro" href="<?= base_url('fondos/' . $item['id']) ?>">Revisar o rechazar</a>
                            </form>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </section>
<?php endif ?>
<?php if ($porEntregar !== []) : ?>
    <section class="caja caja-admin">
        <div class="caja-cabeza">
            <h2>Por entregar</h2>
            <span>Aceptadas, esperan el dinero. Tesorería las entrega.</span>
        </div>
        <table class="tabla">
            <thead><tr><th>Solicitud</th><th>Monto</th><th>Estado</th></tr></thead>
            <tbody>
                <?php foreach ($porEntregar as $item) : ?>
                    <tr>
                        <td>
                            <a href="<?= base_url('fondos/' . $item['id']) ?>"><?= esc($item['motivo']) ?></a>
                            <small><?= esc($nombres[(int) $item['usuario_id']] ?? '') ?> · <?= esc(date('d/m/Y', strtotime((string) $item['creada']))) ?></small>
                        </td>
                        <td><?= esc(\App\Libraries\Montos::formato((float) $item['monto'], (string) $item['moneda'])) ?></td>
                        <td>
                            <span class="<?= esc(\App\Libraries\Estados::claseSolicitud((string) $item['estado']), 'attr') ?>"><?= esc(\App\Libraries\Estados::solicitud((string) $item['estado'])) ?></span>
                            <span class="chip">No entregada</span>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
        <p class="nota-caja"><a class="boton" href="<?= base_url('fondos/nomina') ?>">Armar la nómina</a> Paga a todas las personas juntas y deja cada fondo por rendir.</p>
    </section>
<?php endif ?>
<?php if (! $tesoreria) : ?>
    <?php
        $exclusivaVista = \App\Libraries\EntregaFondos::exclusiva($entrega);
        $modoVista = \App\Libraries\EntregaFondos::modo($entrega);
        $visibles = [];
        foreach ($fondos as $fondo) {
            $medioFondo = (string) ($fondo['medio'] ?? '');
            if ($medioFondo === '') {
                $medioFondo = 'banco';
            }
            if ($medioFondo === 'global' && (int) ($fondo['en_cuenta'] ?? 0) !== 1) {
                continue;
            }
            if ($medioFondo === $bolsillo) {
                $visibles[] = $fondo;
            }
        }
    ?>
    <nav class="pestanas" aria-label="Origen del dinero">
        <?php foreach (\App\Libraries\EntregaFondos::MODOS as $clave => $texto) : ?>
            <?php $apagada = $exclusivaVista && $modoVista !== $clave; ?>
            <?php if ($apagada) : ?>
                <span class="pestana pestana-off" aria-disabled="true"><?= esc($texto === 'Nómina bancaria' ? 'Mi banco' : ($texto === 'Mano (caja chica)' ? 'Efectivo' : 'TD Global')) ?></span>
            <?php else : ?>
                <a class="pestana<?= $bolsillo === $clave ? ' activa' : '' ?>" href="<?= base_url('fondos?bolsillo=' . $clave) ?>"><?= esc($texto === 'Nómina bancaria' ? 'Mi banco' : ($texto === 'Mano (caja chica)' ? 'Efectivo' : 'TD Global')) ?></a>
            <?php endif ?>
        <?php endforeach ?>
    </nav>
    <section class="caja">
        <div class="caja-cabeza">
            <h2><?= esc($bolsillo === 'global' ? 'TD Global' : ($bolsillo === 'mano' ? 'Efectivo' : 'Mi banco')) ?></h2>
            <span>Fondos entregados en esta modalidad.</span>
        </div>
        <?php if ($visibles === []) : ?>
            <p>No hay saldo en esta modalidad.</p>
        <?php else : ?>
            <table class="tabla">
                <thead><tr><th>Fondo</th><th>Saldo</th></tr></thead>
                <tbody>
                    <?php foreach ($visibles as $fondo) : ?>
                        <tr>
                            <td><a href="<?= base_url('fondos/' . $fondo['solicitud_id']) ?>"><?= esc($fondo['motivo']) ?></a></td>
                            <td><?= esc(\App\Libraries\Montos::formato((float) $fondo['saldo'], (string) $fondo['moneda'])) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        <?php endif ?>
    </section>
<?php elseif ($fondos !== []) : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Por rendir</h2>
            <span>Fondos entregados con su saldo.</span>
        </div>
        <table class="tabla">
            <thead><tr><th>Fondo</th><th>Saldo</th><th>Estado</th></tr></thead>
            <tbody>
                <?php foreach ($fondos as $fondo) : ?>
                    <tr>
                        <td>
                            <a href="<?= base_url('fondos/' . $fondo['solicitud_id']) ?>"><?= esc($fondo['motivo']) ?></a>
                            <?php if ($tesoreria) : ?>
                                <small><?= esc($nombres[(int) $fondo['usuario_id']] ?? '') ?></small>
                            <?php endif ?>
                        </td>
                        <td><?= esc(\App\Libraries\Montos::formato((float) $fondo['saldo'], (string) $fondo['moneda'])) ?></td>
                        <td>
                            <span class="chip chip-legalizado">Abierto</span>
                            <?php if ((string) ($fondo['medio'] ?? '') === 'global' && (int) ($fondo['en_cuenta'] ?? 0) === 1) : ?>
                                <span class="check-verde" title="La API confirmó el abono">✓</span>
                            <?php endif ?>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </section>
<?php endif ?>
<section class="caja">
    <div class="caja-cabeza">
        <h2><?= $tesoreria ? 'Solicitudes' : 'Mis solicitudes' ?></h2>
        <span><?= $tesoreria ? 'De toda la empresa, de la más nueva a la más antigua.' : 'Las que pediste y las que esperan tu aceptación.' ?></span>
    </div>
    <?php if ($solicitudes === []) : ?>
        <p>Todavía no hay solicitudes de fondo.</p>
    <?php else : ?>
        <table class="tabla">
            <thead><tr><th>Solicitud</th><th>Monto</th><th>Estado</th></tr></thead>
            <tbody>
                <?php foreach ($solicitudes as $item) : ?>
                    <tr>
                        <td>
                            <a href="<?= base_url('fondos/' . $item['id']) ?>"><?= esc($item['motivo']) ?></a>
                            <small><?= esc($nombres[(int) $item['usuario_id']] ?? '') ?> · <?= esc(date('d/m/Y', strtotime((string) $item['creada']))) ?></small>
                        </td>
                        <td><?= esc(\App\Libraries\Montos::formato((float) $item['monto'], (string) $item['moneda'])) ?></td>
                        <td>
                            <span class="<?= esc(\App\Libraries\Estados::claseSolicitud((string) $item['estado']), 'attr') ?>"><?= esc(\App\Libraries\Estados::solicitud((string) $item['estado'])) ?></span>
                            <?php if (in_array((string) $item['estado'], ['aceptada', 'en_aprobacion'], true)) : ?>
                                <span class="chip">No entregada</span>
                            <?php endif ?>
                            <?php if (! empty($enCuenta[(int) $item['id']])) : ?>
                                <span class="check-verde" title="La API confirmó el abono">✓</span>
                            <?php endif ?>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>
</section>
<?= $this->endSection() ?>
