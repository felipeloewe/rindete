<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>trabajo<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
    $dinero = static fn (float $monto, string $moneda): string => \App\Libraries\Montos::formato($monto, $moneda);
    $periodo = $meses[(int) $mes] . ' ' . $anio;
    $moneda = (string) ($pendientes[0]['moneda'] ?? 'CLP');
    $total = array_sum(array_map(static fn (array $s): float => (float) $s['monto'], $pendientes));
    $faltas = [];
    foreach ($pendientes as $solicitud) {
        $quien = (int) $solicitud['usuario_id'];
        $falta = [];
        if (($ruts[$quien] ?? '') === '') {
            $falta[] = 'RUT';
        }
        if (($cuentas[$quien] ?? '') === '') {
            $falta[] = 'cuenta';
        }
        if ($chile && ($bancosPersona[$quien] ?? '') === '') {
            $falta[] = 'banco';
        }
        if ($falta !== []) {
            $faltas[$quien] = ($nombres[$quien] ?? 'Una persona') . ': ' . implode(', ', $falta);
        }
    }
?>
<header class="pagina">
    <div>
        <h1>Nómina de fondos por rendir</h1>
        <p>Junta a los beneficiarios en un archivo. Crear la nómina no entrega el dinero: el fondo nace cuando ratificas que el banco pagó.</p>
    </div>
    <div class="lado">
        <span class="rol rol-admin"><?= esc($marca ?? 'Administración') ?></span>
        <a class="boton claro" href="<?= base_url('fondos/pagos?anio=' . $anio . '&mes=' . $mes) ?>">Pagos</a>
        <a class="boton" href="<?= base_url('fondos') ?>">Volver</a>
    </div>
</header>
<section class="bloque">
    <form class="filtros" method="get" action="<?= base_url('fondos/nomina') ?>">
        <label>Año
            <select name="anio">
                <?php foreach ($anios as $opcion) : ?>
                    <option value="<?= esc((string) $opcion) ?>" <?= (int) $anio === (int) $opcion ? 'selected' : '' ?>><?= esc((string) $opcion) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label>Mes
            <select name="mes">
                <?php foreach ($meses as $numero => $texto) : ?>
                    <option value="<?= esc((string) $numero) ?>" <?= (int) $mes === (int) $numero ? 'selected' : '' ?>><?= esc($texto) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <button class="boton" type="submit">Ver</button>
    </form>
</section>
<?php if (($sinRatificar ?? []) !== []) : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Nóminas sin ratificar</h2>
            <span>El archivo existe. El fondo todavía no.</span>
        </div>
        <div class="saltos">
            <?php foreach ($sinRatificar as $grupo) : ?>
                <a href="<?= base_url('fondos/nomina?anio=' . $grupo['anio'] . '&mes=' . $grupo['mes']) ?>"><?= esc($meses[$grupo['mes']] . ' ' . $grupo['anio']) ?></a>
            <?php endforeach ?>
        </div>
    </section>
<?php endif ?>
<?php if ($atrasadas !== []) : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Aceptadas en otros meses</h2>
            <span>Siguen sin nómina. Entra al mes para pagarlas.</span>
        </div>
        <div class="saltos">
            <?php foreach ($atrasadas as $grupo) : ?>
                <a href="<?= base_url('fondos/nomina?anio=' . $grupo['anio'] . '&mes=' . $grupo['mes']) ?>"><?= esc($meses[$grupo['mes']] . ' ' . $grupo['anio']) ?> · <?= esc((string) $grupo['cantidad']) ?></a>
            <?php endforeach ?>
        </div>
    </section>
<?php endif ?>
<section class="caja">
    <div class="caja-cabeza">
        <h2>Por pagar en <?= esc($periodo) ?></h2>
        <span>Solicitudes aceptadas ese mes que todavía no entran a una nómina.</span>
    </div>
    <?php if ($pendientes === []) : ?>
        <p><?= ($globales ?? []) !== [] ? 'Las solicitudes de este mes con billetera van a la nómina de Global66.' : 'No hay solicitudes aceptadas de este mes fuera de una nómina.' ?></p>
    <?php else : ?>
        <div class="tabla-ancha">
            <table class="tabla">
                <thead><tr><th>Persona</th><th>RUT</th><th>Banco</th><th>Cuenta del banco</th><th>Motivo</th><th>Aceptada</th><th>Monto</th></tr></thead>
                <tbody>
                    <?php foreach ($pendientes as $solicitud) : ?>
                        <?php $quien = (int) $solicitud['usuario_id']; $codigoBanco = $bancosPersona[$quien] ?? ''; ?>
                        <tr>
                            <td><?= esc($nombres[$quien] ?? '') ?></td>
                            <td><?= ($ruts[$quien] ?? '') !== '' ? esc($ruts[$quien]) : '<span class="falta">Falta</span>' ?></td>
                            <td><?= $codigoBanco !== '' ? esc($codigoBanco . ' ' . ($bancos[$codigoBanco] ?? '')) : '<span class="falta">Sin banco</span>' ?></td>
                            <td><?= ($cuentas[$quien] ?? '') !== '' ? esc($cuentas[$quien]) : '<span class="falta">Sin cuenta</span>' ?></td>
                            <td><a href="<?= base_url('fondos/' . $solicitud['id']) ?>"><?= esc($solicitud['motivo']) ?></a></td>
                            <td><?= esc(date('d/m/Y', strtotime((string) ($solicitud['resuelta'] ?? $solicitud['creada'])))) ?></td>
                            <td><?= esc($dinero((float) $solicitud['monto'], (string) $solicitud['moneda'])) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="6"><?= esc((string) count($pendientes)) ?> <?= count($pendientes) === 1 ? 'pago' : 'pagos' ?></td>
                        <td><?= esc($dinero((float) $total, $moneda)) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php if ($faltas !== []) : ?>
            <p class="aviso mal"><?php if (($marca ?? '') === 'Tesorería') : ?>Antes de crearla, el administrador tiene que completar los datos de pago.<?php else : ?>Antes de crearla, completa los datos de pago en <a href="<?= base_url('personas') ?>">Usuarios</a>.<?php endif ?> <?= esc(implode(' · ', $faltas)) ?>.</p>
        <?php endif ?>
        <form method="post" action="<?= base_url('fondos/nomina') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="anio" value="<?= esc((string) $anio) ?>">
            <input type="hidden" name="mes" value="<?= esc((string) $mes) ?>">
            <button class="boton" type="submit" <?= $faltas !== [] ? 'disabled' : '' ?>>Crear nómina</button>
        </form>
    <?php endif ?>
</section>
<?php
    $globales = $globales ?? [];
    $nominasGlobal = $nominasGlobal ?? [];
    $monedaGlobal = (string) ($globales[0]['moneda'] ?? 'CLP');
    $totalGlobal = array_sum(array_map(static fn (array $s): float => (float) $s['monto'], $globales));
?>
<?php if ($globales !== [] || $nominasGlobal !== []) : ?>
<section class="caja">
    <div class="caja-cabeza">
        <h2>Nómina Global66</h2>
        <span>Agrupa a quienes tienen billetera. El total se carga en la cuenta principal para pasar a cada cuenta secundaria. No va al banco.</span>
    </div>
    <?php if ($globales === []) : ?>
        <p>No hay solicitudes con billetera fuera de una nómina.</p>
    <?php else : ?>
        <div class="tabla-ancha">
            <table class="tabla">
                <thead><tr><th>Persona</th><th>Billetera</th><th>Motivo</th><th>Monto</th></tr></thead>
                <tbody>
                    <?php foreach ($globales as $solicitud) : ?>
                        <tr>
                            <td><?= esc($nombres[(int) $solicitud['usuario_id']] ?? '') ?></td>
                            <td><?= esc((string) $solicitud['billetera']) ?></td>
                            <td><a href="<?= base_url('fondos/' . $solicitud['id']) ?>"><?= esc($solicitud['motivo']) ?></a></td>
                            <td><?= esc($dinero((float) $solicitud['monto'], (string) $solicitud['moneda'])) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3">Para la cuenta principal · <?= esc((string) count($globales)) ?> <?= count($globales) === 1 ? 'pago' : 'pagos' ?></td>
                        <td><?= esc($dinero((float) $totalGlobal, $monedaGlobal)) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <form method="post" action="<?= base_url('fondos/nomina/global') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="anio" value="<?= esc((string) $anio) ?>">
            <input type="hidden" name="mes" value="<?= esc((string) $mes) ?>">
            <button class="boton" type="submit">Crear nómina Global</button>
        </form>
    <?php endif ?>
</section>
<?php foreach ($nominasGlobal as $nomina) : ?>
    <?php
        $sumaGlobal = array_sum(array_map(static fn (array $l): float => (float) $l['monto'], $nomina['lineas']));
        $pendienteGlobal = false;
        foreach ($nomina['lineas'] as $linea) {
            if (trim((string) ($linea['track_id'] ?? '')) === '') {
                $pendienteGlobal = true;
            }
        }
    ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Nómina Global · <?= esc($periodo) ?></h2>
            <span><?= esc(\App\Libraries\Estados::nomina((string) $nomina['estado'])) ?></span>
        </div>
        <p>El total se carga en la cuenta principal. Al consultar, la API confirma que el monto está en cada billetera.</p>
        <?php if ($pendienteGlobal) : ?>
            <form method="post" action="<?= base_url('fondos/nomina/' . $nomina['id'] . '/consultar') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="anio" value="<?= esc((string) $anio) ?>">
                <input type="hidden" name="mes" value="<?= esc((string) $mes) ?>">
                <button class="boton" type="submit">Consultar billeteras</button>
            </form>
        <?php endif ?>
        <div class="tabla-ancha">
            <table class="tabla">
                <thead><tr><th>Persona</th><th>Billetera</th><th>Motivo</th><th>En la billetera</th><th>Monto</th></tr></thead>
                <tbody>
                    <?php foreach ($nomina['lineas'] as $linea) : ?>
                        <tr>
                            <td><?= esc($linea['nombre']) ?></td>
                            <td><?= esc((string) ($linea['billetera'] ?? '')) ?></td>
                            <td><?= esc($linea['motivo']) ?></td>
                            <td><?= trim((string) ($linea['track_id'] ?? '')) !== '' ? 'En la billetera' : 'Pendiente' ?></td>
                            <td><?= esc($dinero((float) $linea['monto'], (string) $linea['moneda'])) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4">Para la cuenta principal</td>
                        <td><?= esc($dinero($sumaGlobal, (string) ($nomina['lineas'][0]['moneda'] ?? 'CLP'))) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>
<?php endforeach ?>
<?php endif ?>
<?php if ($repetidas !== []) : ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Solicitudes repetidas</h2>
            <span>Queda la primera. El resto no entra a la nómina.</span>
        </div>
        <table class="tabla">
            <thead><tr><th>Persona</th><th>Motivo</th><th>Monto</th></tr></thead>
            <tbody>
                <?php foreach ($repetidas as $solicitud) : ?>
                    <tr>
                        <td><?= esc($nombres[(int) $solicitud['usuario_id']] ?? '') ?></td>
                        <td><a href="<?= base_url('fondos/' . $solicitud['id']) ?>"><?= esc($solicitud['motivo']) ?></a></td>
                        <td><?= esc($dinero((float) $solicitud['monto'], (string) $solicitud['moneda'])) ?></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </section>
<?php endif ?>
<?php foreach ($nominas as $nomina) : ?>
    <?php $sumaNomina = array_sum(array_map(static fn (array $l): float => (float) $l['monto'], $nomina['lineas'])); ?>
    <section class="caja">
        <div class="caja-cabeza">
            <h2>Nómina creada · <?= esc($periodo) ?></h2>
            <span><?= esc(\App\Libraries\Estados::nomina((string) $nomina['estado'])) ?><?= ($nomina['erp_ref'] ?? '') !== '' ? ' · ' . esc((string) $nomina['erp_ref']) : '' ?></span>
        </div>
        <?php if (in_array((string) $nomina['estado'], ['en_banco', 'cerrada'], true)) : ?>
            <form method="post" action="<?= base_url('fondos/nomina/' . $nomina['id'] . '/ratificar') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="anio" value="<?= esc((string) $anio) ?>">
                <input type="hidden" name="mes" value="<?= esc((string) $mes) ?>">
                <button class="boton" type="submit">Ratificar entrega</button>
            </form>
        <?php endif ?>
        <?php if ($chile) : ?>
            <p><a class="boton claro" href="<?= base_url('fondos/nomina/' . $nomina['id'] . '/archivo') ?>">Descargar archivo</a></p>
        <?php endif ?>
        <div class="tabla-ancha">
            <table class="tabla">
                <thead><tr><th>Persona</th><th>RUT</th><th>Banco</th><th>Cuenta del banco</th><th>Motivo</th><th>Monto</th></tr></thead>
                <tbody>
                    <?php foreach ($nomina['lineas'] as $linea) : ?>
                        <?php $codigo = (string) ($linea['banco_destino'] ?? ''); ?>
                        <tr>
                            <td><?= esc($linea['nombre']) ?></td>
                            <td><?= esc((string) $linea['rut']) ?></td>
                            <td><?= esc(trim($codigo . ' ' . ($bancos[$codigo] ?? ''))) ?></td>
                            <td><?= esc((string) ($linea['cuenta_banco'] ?? '')) ?></td>
                            <td><?= esc($linea['motivo']) ?></td>
                            <td><?= esc($dinero((float) $linea['monto'], (string) $linea['moneda'])) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="5"><?= esc((string) count($nomina['lineas'])) ?> <?= count($nomina['lineas']) === 1 ? 'pago' : 'pagos' ?></td>
                        <td><?= esc($dinero($sumaNomina, (string) ($nomina['lineas'][0]['moneda'] ?? 'CLP'))) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>
<?php endforeach ?>
<?= $this->endSection() ?>
