<?php
/**
 * Envío de correo (PHPMailer por SMTP). Se configura en .env:
 *   MAIL_DRIVER      smtp (envía), log (lo guarda en storage/mail/, solo para desarrollo y pruebas) u off.
 *                    Si no se indica: smtp cuando hay MAIL_HOST; si no, off.
 *   MAIL_HOST, MAIL_PORT (587), MAIL_ENCRYPTION (tls, ssl o none), MAIL_USERNAME, MAIL_PASSWORD,
 *   MAIL_FROM (remitente) y MAIL_FROM_NAME.
 */

declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/uploads.php';

function mail_driver(): string
{
    $driver = strtolower((string) env('MAIL_DRIVER', ''));
    if (in_array($driver, ['smtp', 'log', 'off'], true)) {
        return $driver;
    }
    return env('MAIL_HOST') ? 'smtp' : 'off';
}

/** ¿Puede el sistema enviar correos? */
function mail_configured(): bool
{
    return match (mail_driver()) {
        'log' => true,
        'smtp' => env('MAIL_HOST') !== null && filter_var(env('MAIL_FROM', ''), FILTER_VALIDATE_EMAIL) !== false,
        default => false,
    };
}

/**
 * Envía un correo de texto (con una versión HTML sencilla). No lanza excepciones: devuelve si salió.
 * Los errores van al registro del servidor, sin la contraseña de SMTP.
 */
function send_mail(string $to, string $toName, string $subject, string $text): bool
{
    if (!mail_configured() || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        return false;
    }
    $html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1d1d1f">'
        . nl2br(preg_replace('~(https?://\S+)~', '<a href="$1">$1</a>', htmlspecialchars($text, ENT_QUOTES, 'UTF-8')), false)
        . '</div>';

    if (mail_driver() === 'log') {
        $dir = storage_root() . '/mail';
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            return false;
        }
        $file = $dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.eml';
        $body = "To: {$toName} <{$to}>\nSubject: {$subject}\n\n{$text}\n";
        return @file_put_contents($file, $body) !== false;
    }

    require_once dirname(__DIR__) . '/vendor/autoload.php';
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = (string) env('MAIL_HOST');
        $mail->Port = (int) env('MAIL_PORT', '587');
        $encryption = strtolower((string) env('MAIL_ENCRYPTION', 'tls'));
        $mail->SMTPSecure = match ($encryption) {
            'ssl' => PHPMailer::ENCRYPTION_SMTPS,
            'none' => '',
            default => PHPMailer::ENCRYPTION_STARTTLS,
        };
        $mail->SMTPAutoTLS = $encryption !== 'none';
        if (env('MAIL_USERNAME') !== null) {
            $mail->SMTPAuth = true;
            $mail->Username = (string) env('MAIL_USERNAME');
            $mail->Password = (string) env('MAIL_PASSWORD', '');
        }
        $mail->Timeout = 15;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom((string) env('MAIL_FROM'), (string) env('MAIL_FROM_NAME', 'Diplomas UCLA'));
        $mail->addAddress($to, $toName);
        $mail->Subject = $subject;
        $mail->isHTML(true);
        $mail->Body = $html;
        $mail->AltBody = $text;
        $mail->send();
        return true;
    } catch (MailException $error) {
        error_log('No se pudo enviar el correo a ' . $to . ': ' . $mail->ErrorInfo);
        return false;
    }
}
