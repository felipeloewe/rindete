<label class="cheque">
    <input type="checkbox" name="entrega_exclusiva" value="1" <?= ! empty($exclusiva) ? 'checked' : '' ?>>
    Exclusividad por razones gerenciales
</label>
<fieldset class="modos">
    <legend>Modalidad de entrega</legend>
    <?php foreach (\App\Libraries\EntregaFondos::MODOS as $clave => $texto) : ?>
        <label class="cheque">
            <input type="radio" name="entrega_modo" value="<?= esc($clave) ?>" <?= ($modo ?? '') === $clave ? 'checked' : '' ?>>
            <?= esc($texto) ?>
        </label>
    <?php endforeach ?>
</fieldset>
<p>Si marcas la exclusividad y eliges una modalidad, las otras dos quedan bloqueadas para esta persona.</p>
