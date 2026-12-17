<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\Email;

/**
 * Manda el PDF de la rendición. Si el correo de salida no está configurado, no finge el envío.
 */
class CorreoReembolso
{
    /**
     * @return array{ok: bool, errores: list<string>}
     */
    public function enviar(string $destino, string $titulo, string $institucion, string $total, string $pdf): array
    {
        $destino = trim($destino);
        $titulo  = trim(str_replace(["\r", "\n"], ' ', $titulo));
        if (! IdFiscal::emailValido($destino)) {
            return ['ok' => false, 'errores' => ['Escribe un correo de destino.']];
        }
        $config = config(Email::class);
        if ($config->fromEmail === '' || $pdf === '') {
            return ['ok' => false, 'errores' => ['El correo de salida de Rindete no está configurado. Descarga el PDF y envíalo tú.']];
        }
        $ruta = tempnam(sys_get_temp_dir(), 'rendicion');
        if ($ruta === false) {
            return ['ok' => false, 'errores' => ['No se pudo preparar el PDF.']];
        }
        $archivo = $ruta . '.pdf';
        rename($ruta, $archivo);
        file_put_contents($archivo, $pdf);
        $texto = "Hola.\n\n"
            . "Adjunto la rendición {$titulo}"
            . ($institucion !== '' ? " para {$institucion}" : '')
            . ".\n"
            . "Total: {$total}\n\n"
            . "El PDF incluye el detalle y la copia de cada respaldo.\n";
        try {
            $mail = service('email');
            $mail->setFrom($config->fromEmail, $config->fromName !== '' ? $config->fromName : 'Rindete');
            $mail->setTo($destino);
            $mail->setSubject('Rendición ' . ($titulo !== '' ? $titulo : 'de reembolso'));
            $mail->setMessage($texto);
            $mail->attach($archivo, 'attachment', 'rendicion.pdf', 'application/pdf');
            $ok = $mail->send(false);
        } catch (\Throwable) {
            $ok = false;
        }
        @unlink($archivo);
        if (! $ok) {
            return ['ok' => false, 'errores' => ['No se pudo enviar el correo. Descarga el PDF y envíalo tú.']];
        }

        return ['ok' => true, 'errores' => []];
    }
}
