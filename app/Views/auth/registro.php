<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>entrada<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1>Crear empresa</h1>
        <p><?= esc($plan) ?></p>
    </div>
</header>
<section class="bloque">
    <?php $ejemplo = $paises[$old['pais']]['ejemplo'] ?? ''; ?>
    <form method="post" action="<?= base_url('registro') ?>">
        <?= csrf_field() ?>
        <label>País
            <select name="pais">
                <?php foreach ($paises as $codigo => $pais) : ?>
                    <option value="<?= esc($codigo) ?>" <?= $old['pais'] === $codigo ? 'selected' : '' ?>><?= esc($pais['nombre']) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label>Empresa
            <input name="empresa" value="<?= esc($old['empresa']) ?>" maxlength="120" required>
        </label>
        <label>Identificación fiscal
            <input name="id_fiscal" value="<?= esc($old['id_fiscal']) ?>" maxlength="40" placeholder="<?= esc($ejemplo) ?>" required>
        </label>
        <label>Tu nombre
            <input name="nombre" value="<?= esc($old['nombre']) ?>" maxlength="80" required>
        </label>
        <label>Correo
            <input type="email" name="email" value="<?= esc($old['email']) ?>" maxlength="160" required autocomplete="username">
        </label>
        <label>Contraseña
            <input type="password" name="password" minlength="8" required autocomplete="new-password">
        </label>
        <fieldset class="modos">
            <legend>Tu rol</legend>
            <label class="cheque">
                <input type="radio" name="doble_rol" value="0" <?= ($old['doble_rol'] ?? '0') !== '1' ? 'checked' : '' ?>>
                Solo administro
            </label>
            <label class="cheque">
                <input type="radio" name="doble_rol" value="1" <?= ($old['doble_rol'] ?? '') === '1' ? 'checked' : '' ?>>
                Administro y también rindo
            </label>
        </fieldset>
        <p>Si también rindes, ocupas uno de los 4 usuarios. En Fondos se abren las dos alternativas: pedir el tuyo y crear el de otra persona.</p>
        <?= view('politicas/apartado', ['texto' => 'Acepto las condiciones de uso y los efectos que se indican para cada ley.'], ['saveData' => false]) ?>
        <button class="boton" type="submit">Crear empresa</button>
    </form>
</section>
<?= $this->endSection() ?>
