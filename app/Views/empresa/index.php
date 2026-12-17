<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>politica<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1>Empresa</h1>
        <p><?= esc(\App\Libraries\Planes::texto()) ?></p>
    </div>
</header>
<section class="bloque">
    <?php
    $paisActual = old('pais', $empresa['pais'] ?? 'CL');
    $esAdmin    = ($usuario['rol'] ?? '') === 'administrador';
    ?>
    <form method="post" action="<?= base_url('empresa') ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <label>Nombre
            <input name="nombre" value="<?= esc(old('nombre', $empresa['nombre'] ?? '')) ?>" maxlength="120" required <?= $esAdmin ? '' : 'disabled' ?>>
        </label>
        <label>País
            <select name="pais" <?= $esAdmin ? '' : 'disabled' ?>>
                <?php foreach ($paises as $codigo => $pais) : ?>
                    <option value="<?= esc($codigo) ?>" <?= $paisActual === $codigo ? 'selected' : '' ?>><?= esc($pais['nombre']) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label>Identificación fiscal
            <input name="id_fiscal" value="<?= esc(old('id_fiscal', $empresa['id_fiscal'] ?? '')) ?>" maxlength="40" required <?= $esAdmin ? '' : 'disabled' ?>>
        </label>
        <label>WhatsApp Business, el que recibe
            <input name="whatsapp" value="<?= esc(old('whatsapp', $empresa['whatsapp'] ?? '')) ?>" maxlength="20" placeholder="+56 9 1111 2222">
        </label>
        <p>Quien rinde manda la boleta desde su teléfono de envío. Este número es el WhatsApp Business que la recibe.</p>
        <label>Correo que recibe boletas y facturas
            <input name="correo_boletas" type="email" value="<?= esc(old('correo_boletas', $empresa['correo_boletas'] ?? '')) ?>" maxlength="160" placeholder="boletas@empresa.cl">
        </label>
        <label>Logo
            <?php if (! empty($tieneLogo)) : ?>
                <img class="logo-empresa" src="<?= base_url('empresa/logo') ?>" alt="Logo de la empresa">
            <?php endif ?>
            <input type="file" name="logo" accept="image/jpeg,image/png,image/webp">
        </label>
        <p>Sale pequeño en el PDF de la rendición. JPG, PNG o WEBP, hasta 800 KB.</p>
        <?php if (! empty($tieneLogo)) : ?>
            <label class="check"><input type="checkbox" name="quitar_logo" value="1"> Quitar logo</label>
        <?php endif ?>

        <?php if ($esAdmin) : ?>
            <fieldset>
                <legend>Políticas de gastos</legend>
                <label class="check">
                    <input type="hidden" name="detectar_duplicados" value="0">
                    <input type="checkbox" name="detectar_duplicados" value="1" <?= (string) old('detectar_duplicados', (string) ($empresa['detectar_duplicados'] ?? '1')) === '1' ? 'checked' : '' ?>>
                    Detectar posibles duplicados
                </label>
                <label>Días de ventana para duplicados
                    <input type="number" name="dias_duplicado" min="0" max="90" value="<?= esc(old('dias_duplicado', (string) ($empresa['dias_duplicado'] ?? '3'))) ?>" required>
                </label>
                <label>Exigir comprobante desde (monto)
                    <input name="comprobante_desde" value="<?= esc(old('comprobante_desde', (string) ($empresa['comprobante_desde'] ?? '1'))) ?>" required>
                </label>
                <label>Zona horaria (cupo mensual y fechas)
                    <?php $tzActual = old('timezone', $empresa['timezone'] ?? 'America/Santiago'); ?>
                    <select name="timezone">
                        <?php foreach ($timezones as $zona) : ?>
                            <option value="<?= esc($zona) ?>" <?= $tzActual === $zona ? 'selected' : '' ?>><?= esc($zona) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            </fieldset>
        <?php endif ?>
        <button class="boton" type="submit">Guardar</button>
    </form>
</section>
<?= $this->endSection() ?>
