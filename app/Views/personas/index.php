<?= $this->extend('layout') ?>

<?= $this->section('etapa') ?>politica<?= $this->endSection() ?>

<?= $this->section('content') ?>
<header class="pagina">
    <div>
        <h1>Usuarios</h1>
        <p>Caben <?= esc((string) $cupo) ?> personas que rinden. El administrador y el tesorero no ocupan cupo, salvo que también rindan.<?php if ($global && ! empty($apiLista)) : ?> La API de Global66 está validada. Al asignar la billetera, Global66 la confirma.<?php elseif ($global) : ?> Antes de asignar una tarjeta, valida la API de Global66 en Integraciones.<?php else : ?> Para anotar la cuenta Global66 de una persona, habilítala antes en Integraciones.<?php endif ?></p>
    </div>
</header>
<p class="bloque"><?= esc((string) $usadas) ?> de <?= esc((string) $cupo) ?> usuarios.</p>
    <section class="bloque">
        <h2>Dar de alta</h2>
        <?php if (! $puedeSumar) : ?>
            <p>El plan ya tiene sus <?= esc((string) $cupo) ?> usuarios. El tesorero no ocupa cupo.</p>
        <?php endif ?>
        <form method="post" action="<?= base_url('personas') ?>">
            <?= csrf_field() ?>
            <div class="grid-2">
                <label>Nombre
                    <input name="nombre" required maxlength="80" value="<?= esc(old('nombre', '')) ?>">
                </label>
                <label>Correo
                    <input name="email" type="email" required maxlength="160" value="<?= esc(old('email', '')) ?>">
                </label>
                <label>Teléfono de envío
                    <input name="telefono" maxlength="20" value="<?= esc(old('telefono', '')) ?>" placeholder="+56 9 1234 5678">
                </label>
            </div>
            <div class="grid-2">
                <label>Clave inicial
                    <input name="password" type="password" required minlength="8" autocomplete="new-password" placeholder="Mínimo 8 caracteres">
                    <p>Mínimo 8 caracteres.</p>
                </label>
                <label>Tope propio de rendición
                    <input name="monto_maximo" inputmode="decimal" value="<?= esc(old('monto_maximo', '')) ?>" placeholder="Vacío usa el de la empresa">
                </label>
            </div>
            <div class="grid-2">
                <label><?= esc($documento) ?>
                    <input name="id_fiscal" maxlength="40" value="<?= esc(old('id_fiscal', '')) ?>" placeholder="<?= esc($ejemplo) ?>">
                </label>
                <label>Cuenta del banco
                    <input name="cuenta_banco" maxlength="18" value="<?= esc(old('cuenta_banco', '')) ?>" placeholder="Para la nómina de fondos">
                </label>
                <?php if ($global) : ?>
                    <label>Identificador Global66
                        <input name="global_cliente" maxlength="80" value="<?= esc(old('global_cliente', '')) ?>" placeholder="Opcional. customerId">
                    </label>
                    <label>Billetera Global66
                        <input name="global_billetera" maxlength="40" value="<?= esc(old('global_billetera', '')) ?>" placeholder="Opcional. accountID">
                    </label>
                <?php endif ?>
            </div>
            <?php if ($chile) : ?>
                <?= view('personas/banco', ['seleccionado' => (string) old('banco_destino'), 'grupos' => $grupos]) ?>
            <?php endif ?>
            <label>Perfil
                <select name="rol">
                    <?php if ($puedeSumar) : ?>
                        <option value="rendidor" <?= old('rol', 'rendidor') === 'rendidor' ? 'selected' : '' ?>>Usuario</option>
                    <?php endif ?>
                    <option value="tesorero" <?= old('rol') === 'tesorero' || ! $puedeSumar ? 'selected' : '' ?>>Tesorero</option>
                </select>
            </label>
            <label class="cheque">
                <input type="checkbox" name="puede_rendir_sin_solicitud" value="1" <?= old('puede_rendir_sin_solicitud') ? 'checked' : '' ?>>
                Puede rendir sin solicitud
            </label>
            <?= view('personas/entrega', ['exclusiva' => old('entrega_exclusiva'), 'modo' => (string) old('entrega_modo')]) ?>
            <button class="boton" type="submit">Agregar persona</button>
        </form>
    </section>
<?php foreach ($personas as $persona) : ?>
    <section class="bloque">
        <div class="cabeza">
            <h2><?= esc($persona['nombre']) ?></h2>
            <span><?= esc(\App\Libraries\Roles::etiqueta((string) $persona['rol'], (int) ($persona['rinde'] ?? 0) === 1)) ?></span>
        </div>
        <p><?= esc($persona['email']) ?><?= ($persona['telefono'] ?? '') !== '' ? ' · envía desde ' . esc($persona['telefono']) : '' ?><?= ($persona['id_fiscal'] ?? '') !== '' && $persona['id_fiscal'] !== null ? ' · ' . esc($persona['id_fiscal']) : '' ?></p>
        <?php $cuenta = $cuentas[(int) $persona['id']] ?? null; ?>
        <?php if (is_array($cuenta)) : ?>
            <p>Cuenta Global66 <?= esc((string) $cuenta['referencia']) ?> · billetera <?= esc((string) $cuenta['billetera']) ?><?= (int) ($cuenta['validada'] ?? 0) === 1 ? ' · validada' : ' · sin validar' ?></p>
        <?php endif ?>
        <form method="post" action="<?= base_url('personas/' . $persona['id']) ?>">
            <?= csrf_field() ?>
            <?php if ($persona['rol'] !== 'administrador') : ?>
                <label>Perfil
                    <select name="rol">
                        <option value="rendidor" <?= $persona['rol'] === 'rendidor' ? 'selected' : '' ?>>Usuario</option>
                        <option value="tesorero" <?= $persona['rol'] === 'tesorero' ? 'selected' : '' ?>>Tesorero</option>
                    </select>
                </label>
            <?php endif ?>
            <label class="cheque">
                <input type="checkbox" name="puede_rendir_sin_solicitud" value="1" <?= (int) ($persona['puede_rendir_sin_solicitud'] ?? 0) === 1 ? 'checked' : '' ?>>
                Puede rendir sin solicitud
            </label>
            <?= view('personas/entrega', [
                'exclusiva' => (int) ($persona['entrega_exclusiva'] ?? 0) === 1,
                'modo'      => (string) ($persona['entrega_modo'] ?? ''),
            ]) ?>
            <div class="grid-2">
                <label>Tope propio de rendición
                    <input name="monto_maximo" inputmode="decimal" value="<?= $persona['monto_maximo_rendicion'] === null || $persona['monto_maximo_rendicion'] === '' ? '' : esc((string) $persona['monto_maximo_rendicion']) ?>" placeholder="Vacío usa el de la empresa">
                </label>
                <label>Nueva clave
                    <input name="password" type="password" minlength="8" autocomplete="new-password" placeholder="Mínimo 8 caracteres, solo si la cambias">
                </label>
            </div>
            <div class="grid-2">
                <label><?= esc($documento) ?>
                    <input name="id_fiscal" maxlength="40" value="<?= esc((string) ($persona['id_fiscal'] ?? '')) ?>" placeholder="<?= esc($ejemplo) ?>">
                </label>
                <label>Cuenta del banco
                    <input name="cuenta_banco" maxlength="18" value="<?= esc((string) ($persona['cuenta_banco'] ?? '')) ?>" placeholder="Para la nómina de fondos">
                </label>
                <?php if ($global || is_array($cuenta)) : ?>
                    <label>Identificador Global66
                        <input name="global_cliente" maxlength="80" value="<?= esc(is_array($cuenta) ? (string) $cuenta['referencia'] : '') ?>" placeholder="Opcional. customerId">
                    </label>
                    <label>Billetera Global66
                        <input name="global_billetera" maxlength="40" value="<?= esc(is_array($cuenta) ? (string) $cuenta['billetera'] : '') ?>" placeholder="Opcional. accountID">
                    </label>
                <?php endif ?>
                <label>Teléfono de envío
                    <input name="telefono" maxlength="20" value="<?= esc((string) ($persona['telefono'] ?? '')) ?>" placeholder="+56 9 1234 5678">
                </label>
            </div>
            <?php if ($chile) : ?>
                <?= view('personas/banco', ['seleccionado' => (string) ($persona['banco_destino'] ?? ''), 'grupos' => $grupos]) ?>
            <?php endif ?>
            <?php if ((int) $persona['id'] === $propias) : ?>
                <p>Esta es tu cuenta. Sigue activa.</p>
            <?php else : ?>
                <label class="cheque">
                    <input type="checkbox" name="activo" value="1" <?= (int) $persona['activo'] === 1 ? 'checked' : '' ?>>
                    Habilitada para entrar
                </label>
            <?php endif ?>
            <button class="boton" type="submit">Guardar</button>
        </form>
        <form method="post" action="<?= base_url('personas/' . $persona['id'] . '/credenciales') ?>">
            <?= csrf_field() ?>
            <button class="boton claro" type="submit">Reenviar credenciales</button>
        </form>
    </section>
<?php endforeach ?>
<?= $this->endSection() ?>
