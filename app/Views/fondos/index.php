<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1>Fondos</h1>
        <p><?= $tesoreria && $puedeRendir ? 'Mis fondos es el dinero que recibes y rindes. Fondos autorizados es el que apruebas y entregas a otras personas.' : ($tesoreria ? 'Fondos que autorizas: aceptados, entregados y a dónde se entregaron.' : 'Pide el dinero y sigue el saldo de cada modalidad.') ?></p>
    </div>
    <div class="lado">
        <?php if ($tesoreria) : ?>
            <span class="rol rol-admin"><?= esc($marca) ?></span>
            <a class="boton claro" href="<?= base_url('fondos/pagos') ?>">Pagos</a>
            <a class="boton claro" href="<?= base_url('fondos/nomina') ?>">Nómina</a>
        <?php endif ?>
        <?php if ($puedeRendir) : ?>
            <button class="boton" type="button" onclick="document.getElementById('pedir-fondo').showModal()">Pedir fondo</button>
        <?php endif ?>
        <?php if ($tesoreria) : ?>
            <button class="boton<?= $puedeRendir ? ' claro' : '' ?>" type="button" onclick="document.getElementById('crear-fondo').showModal()">Crear fondo</button>
        <?php endif ?>
    </div>
</header>
<?php if ($puedeRendir) : ?>
    <?= view('fondos/pedido', ['dialogo' => 'pedir-fondo', 'titulo' => 'Pedir fondo', 'paraOtro' => false, 'personas' => $personas, 'categorias' => $categorias, 'moneda' => $moneda, 'maximo' => $maximo]) ?>
<?php endif ?>
<?php if ($tesoreria) : ?>
    <?= view('fondos/pedido', ['dialogo' => 'crear-fondo', 'titulo' => 'Crear fondo', 'paraOtro' => true, 'personas' => $personas, 'categorias' => $categorias, 'moneda' => $moneda, 'maximo' => $maximo]) ?>
<?php endif ?>
<?php
    $yo = (int) ($entrega['id'] ?? 0);
    $mias = array_values(array_filter(
        $solicitudes,
        static fn (array $item): bool => (int) $item['usuario_id'] === $yo,
    ));
    $entregados = array_values(array_filter(
        $solicitudes,
        static function (array $item) use ($yo, $puedeRendir): bool {
            if ((string) $item['estado'] !== 'entregada') {
                return false;
            }

            return ! $puedeRendir || (int) $item['usuario_id'] !== $yo;
        },
    ));
    $etiquetaMedio = static function (array $item): string {
        $medio = (string) ($item['medio'] ?? '');

        return \App\Libraries\EntregaFondos::MODOS[$medio] ?? 'Sin elegir';
    };
    $rendiciones = $rendiciones ?? [];
    $anulables = $anulables ?? [];
?>
<?php if ($puedeRendir) : ?>
    <?php
        $exclusivaVista = \App\Libraries\EntregaFondos::exclusiva($entrega);
        $modoVista = \App\Libraries\EntregaFondos::modo($entrega);
        $propios = array_values(array_filter(
            $fondos,
            static fn (array $fondo): bool => (int) $fondo['usuario_id'] === $yo,
        ));
        $visibles = [];
        foreach ($propios as $fondo) {
            $medioFondo = (string) ($fondo['medio'] ?? '');
            if (! isset(\App\Libraries\EntregaFondos::MODOS[$medioFondo])) {
                $medioFondo = 'banco';
            }
            if ($medioFondo === 'global' && (int) ($fondo['en_cuenta'] ?? 0) !== 1) {
                continue;
            }
            if ($medioFondo === $bolsillo) {
                $visibles[] = $fondo;
            }
        }
        $nombreBolsillo = $bolsillo === 'global' ? 'TD Global' : ($bolsillo === 'mano' ? 'Efectivo' : 'Mi banco');
    ?>
    <header class="corte">
        <h2>Mis fondos</h2>
        <p>El dinero que recibes y rindes, según de dónde salió.</p>
    </header>
    <nav class="pestanas" aria-label="Origen del dinero">
        <?php foreach (\App\Libraries\EntregaFondos::MODOS as $clave => $texto) : ?>
            <?php $apagada = $exclusivaVista && $modoVista !== $clave; ?>
            <?php $nombre = $clave === 'banco' ? 'Mi banco' : ($clave === 'mano' ? 'Efectivo' : 'TD Global'); ?>
            <?php if ($apagada) : ?>
                <span class="pestana pestana-off" aria-disabled="true"><?= esc($nombre) ?></span>
            <?php else : ?>
                <a class="pestana<?= $bolsillo === $clave ? ' activa' : '' ?>" href="<?= base_url('fondos?bolsillo=' . $clave) ?>"><?= esc($nombre) ?></a>
            <?php endif ?>
        <?php endforeach ?>
    </nav>
    <section class="caja">
        <div class="caja-cabeza">
            <h2><?= esc($nombreBolsillo) ?></h2>
            <span>Saldo por rendir en esta modalidad.</span>
        </div>
        <?php if ($visibles === []) : ?>
            <p>No hay saldo en esta modalidad.</p>
        <?php else : ?>
            <table class="tabla">
                <thead><tr><th>Fondo</th><th>Saldo</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($visibles as $fondo) : ?>
                        <tr>
                            <td><a href="<?= base_url('fondos/' . $fondo['solicitud_id']) ?>"><?= esc($fondo['motivo']) ?></a></td>
                            <td><?= esc(\App\Libraries\Montos::formato((float) $fondo['saldo'], (string) $fondo['moneda'])) ?></td>
                            <td>
                                <?php if (! empty($rendiciones[(int) $fondo['id']])) : ?>
                                    <a class="boton claro" href="<?= base_url('rendiciones/' . $rendiciones[(int) $fondo['id']]) ?>">Ver rendición</a>
                                <?php else : ?>
                                    <form class="plano" method="post" action="<?= base_url('fondos/' . $fondo['solicitud_id'] . '/rendir') ?>">
                                        <?= csrf_field() ?>
                                        <button class="boton" type="submit">Rendir</button>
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
            <h2>Mis solicitudes</h2>
            <span>Las que pediste.</span>
        </div>
        <?php if ($mias === []) : ?>
            <p>Todavía no pides un fondo.</p>
        <?php else : ?>
            <table class="tabla">
                <thead><tr><th>Solicitud</th><th>Monto</th><th>Estado</th></tr></thead>
                <tbody>
                    <?php foreach ($mias as $item) : ?>
                        <tr>
                            <td>
                                <a href="<?= base_url('fondos/' . $item['id']) ?>"><?= esc($item['motivo']) ?></a>
                                <small><?= esc(date('d/m/Y', strtotime((string) $item['creada']))) ?></small>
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
<?php endif ?>
<?php if (! $tesoreria && $enTurno !== []) : ?>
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
<?php if ($tesoreria) : ?>
    <header class="corte">
        <h2>Fondos autorizados</h2>
        <p>Aceptados, entregados y a dónde se entregaron. El saldo por rendir de cada persona queda en su propia cuenta.</p>
    </header>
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
<?php
    $porEntregarOtros = array_values(array_filter(
        $porEntregar,
        static fn (array $item): bool => ! $puedeRendir || (int) $item['usuario_id'] !== $yo,
    ));
?>
<?php if ($porEntregarOtros !== []) : ?>
    <section class="caja caja-admin">
        <div class="caja-cabeza">
            <h2>Aceptados, sin entregar</h2>
            <span>Esperan que elijas la modalidad.</span>
        </div>
        <table class="tabla">
            <thead><tr><th>Solicitud</th><th>Monto</th><th>Entrega prevista</th></tr></thead>
            <tbody>
                <?php foreach ($porEntregarOtros as $item) : ?>
                    <tr>
                        <td>
                            <a href="<?= base_url('fondos/' . $item['id']) ?>"><?= esc($item['motivo']) ?></a>
                            <small><?= esc($nombres[(int) $item['usuario_id']] ?? '') ?> · <?= esc(date('d/m/Y', strtotime((string) $item['creada']))) ?></small>
                        </td>
                        <td><?= esc(\App\Libraries\Montos::formato((float) $item['monto'], (string) $item['moneda'])) ?></td>
                        <td><a href="<?= base_url('fondos/' . $item['id']) ?>#entrega"><?= esc($etiquetaMedio($item)) ?></a></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
        <p class="nota-caja"><a class="boton" href="<?= base_url('fondos/nomina') ?>">Armar la nómina</a> Entrega juntas las que quedaron en nómina bancaria.</p>
    </section>
<?php endif ?>
<section class="caja caja-admin">
    <div class="caja-cabeza">
        <h2>Entregados</h2>
        <span>A dónde se entregó cada fondo autorizado.</span>
    </div>
    <?php if ($entregados === []) : ?>
        <p>Todavía no hay fondos entregados a otras personas.</p>
    <?php else : ?>
        <table class="tabla">
            <thead><tr><th>Solicitud</th><th>Monto</th><th>Entrega</th></tr></thead>
            <tbody>
                <?php foreach ($entregados as $item) : ?>
                    <tr>
                        <td>
                            <a href="<?= base_url('fondos/' . $item['id']) ?>"><?= esc($item['motivo']) ?></a>
                            <small><?= esc($nombres[(int) $item['usuario_id']] ?? '') ?> · <?= esc(date('d/m/Y', strtotime((string) $item['creada']))) ?></small>
                        </td>
                        <td><?= esc(\App\Libraries\Montos::formato((float) $item['monto'], (string) $item['moneda'])) ?></td>
                        <td>
                            <?= esc($etiquetaMedio($item)) ?>
                            <?php if (! empty($enCuenta[(int) $item['id']])) : ?>
                                <span class="check-verde" title="La API confirmó el abono">✓</span>
                            <?php elseif ((string) ($item['medio'] ?? '') === 'global') : ?>
                                <span class="chip">Abono pendiente</span>
                                <form class="plano" method="post" action="<?= base_url('fondos/' . $item['id'] . '/consultar') ?>">
                                    <?= csrf_field() ?>
                                    <button class="boton" type="submit">Consultar billetera</button>
                                </form>
                            <?php endif ?>
                            <?php if (! empty($anulables[(int) $item['id']])) : ?>
                                <form class="plano" method="post" action="<?= base_url('fondos/' . $item['id'] . '/deshacer') ?>">
                                    <?= csrf_field() ?>
                                    <button class="boton claro" type="submit">Anular entrega</button>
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
<?= $this->endSection() ?>
