<dialog class="popup popup-ancho" id="<?= esc($dialogo) ?>">
    <h2><?= esc($titulo) ?></h2>
    <p><?= $paraOtro ? 'El fondo queda a nombre de la persona elegida.' : 'El fondo queda a tu nombre.' ?> Si supera el límite, queda en aprobación.</p>
    <form method="post" action="<?= base_url('fondos') ?>">
        <?= csrf_field() ?>
        <?php if ($paraOtro) : ?>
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
            <?php if ($paraOtro) : ?>
                <small>El límite es el de la persona elegida.</small>
            <?php elseif ($maximo > 0) : ?>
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
            <button class="boton claro" type="button" onclick="document.getElementById('<?= esc($dialogo, 'js') ?>').close()">Cancelar</button>
            <button class="boton" type="submit">Enviar solicitud</button>
        </div>
    </form>
</dialog>
