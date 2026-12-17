<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1><?= esc($pieza['titulo']) ?></h1>
        <p><?= esc($periodo) ?>. Cada rendidor tiene su cuenta Global66. Al consultar la nómina Global, la API confirma el abono en cada billetera. El cargo queda aquí hasta que esa persona lo rinde en ese fondo.</p>
    </div>
    <a class="boton" href="<?= base_url('informes?' . $consulta) ?>">Volver</a>
</header>
<section class="bloque"><?= $this->include('informes/filtros') ?></section>
<?php if ($filas === []) : ?>
    <p class="bloque">Este período no tiene movimientos de Global66 ni de MACH.</p>
<?php else : ?>
    <table class="tabla">
        <thead><tr><th>Persona</th><th>Tarjeta</th><th>Movimiento</th><th>Sentido</th><th>Monto</th><th>Estado</th><th></th></tr></thead>
        <tbody>
            <?php
                $estados = [
                    'trazado' => 'Trazado',
                    'por_rendir' => 'Por rendir',
                    'en_rendicion' => 'En rendición',
                    'en_cuenta' => 'Llegó a la cuenta',
                    'sin_nomina' => 'Llegó sin solicitud',
                    'comercio' => 'Pago de comercio',
                ];
            ?>
            <?php foreach ($filas as $fila) : ?>
                <tr>
                    <td><?= esc($fila['persona'] ?? '') ?></td>
                    <td>
                        <?= esc($fila['tarjeta'] ?? 'Sin tarjeta identificada') ?>
                        <?= ($fila['ultimos4'] ?? '') !== '' ? '<small>****' . esc($fila['ultimos4']) . '</small>' : '' ?>
                    </td>
                    <td><?= esc($fila['detalle']) ?></td>
                    <td><?= (string) $fila['sentido'] === 'abono' ? 'Abono' : 'Cargo' ?></td>
                    <td><?= (float) $fila['monto'] > 0 ? esc(\App\Libraries\Montos::formato((float) $fila['monto'], (string) $fila['moneda'])) : 'Sin monto' ?></td>
                    <td><?= esc($estados[$fila['estado']] ?? $fila['estado']) ?></td>
                    <td>
                        <?php if ((string) $fila['estado'] === 'por_rendir' && $categorias !== []) : ?>
                            <?php
                                $opciones = [];
                                foreach ($fondos[(int) ($fila['usuario_id'] ?? 0)] ?? [] as $fondo) {
                                    if (strtoupper((string) $fondo['moneda']) !== strtoupper((string) $fila['moneda'])) {
                                        continue;
                                    }
                                    if ((float) $fondo['saldo'] + 0.009 < (float) $fila['monto']) {
                                        continue;
                                    }
                                    $opciones[] = $fondo;
                                }
                            ?>
                            <?php if ($opciones === []) : ?>
                                <span>Sin fondo abierto</span>
                            <?php else : ?>
                                <form method="post" action="<?= base_url('informes/medios/' . $fila['id'] . '/rendir') ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="anio" value="<?= esc((string) $anio) ?>">
                                    <input type="hidden" name="mes" value="<?= esc((string) $mes) ?>">
                                    <?php if (count($opciones) === 1) : ?>
                                        <input type="hidden" name="fondo_id" value="<?= esc((string) $opciones[0]['id']) ?>">
                                    <?php else : ?>
                                        <select name="fondo_id">
                                            <?php foreach ($opciones as $fondo) : ?>
                                                <option value="<?= esc((string) $fondo['id']) ?>"><?= esc((string) $fondo['motivo']) ?> · <?= esc(\App\Libraries\Montos::formato((float) $fondo['saldo'], (string) $fondo['moneda'])) ?></option>
                                            <?php endforeach ?>
                                        </select>
                                    <?php endif ?>
                                    <select name="categoria_id">
                                        <?php foreach ($categorias as $categoria) : ?>
                                            <option value="<?= esc($categoria['id']) ?>"><?= esc($categoria['nombre']) ?></option>
                                        <?php endforeach ?>
                                    </select>
                                    <button class="boton" type="submit">Rendir en el fondo</button>
                                </form>
                            <?php endif ?>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
        </tbody>
    </table>
<?php endif ?>
<?= $this->endSection() ?>