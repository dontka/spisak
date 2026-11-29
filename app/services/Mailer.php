<?php
declare(strict_types=1);

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;

final class Mailer
{
    public static function send(array $config, string $to, string $subject, string $html): bool
    {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = (string) ($_ENV['MAIL_HOST'] ?? '127.0.0.1');
            $mail->Port = (int) ($_ENV['MAIL_PORT'] ?? 1025);
            $mail->SMTPAuth = ($_ENV['MAIL_USERNAME'] ?? '') !== '';
            $mail->Username = (string) ($_ENV['MAIL_USERNAME'] ?? '');
            $mail->Password = (string) ($_ENV['MAIL_PASSWORD'] ?? '');
            $encryption = strtolower((string) ($_ENV['MAIL_ENCRYPTION'] ?? 'none'));
            if ($encryption === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($encryption === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mail->SMTPSecure = '';
                $mail->SMTPAutoTLS = false;
            }
            $mail->Timeout = 5;
            $mail->setFrom($_ENV['MAIL_FROM_ADDRESS'] ?? 'no-reply@spisak.local', $_ENV['MAIL_FROM_NAME'] ?? $config['name']);
            $mail->addAddress($to);
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->Encoding = 'base64';
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $html;
            $mail->send();
            return true;
        } catch (\Throwable $exception) {
            error_log('E-mail non envoyé : ' . $exception->getMessage());
            return false;
        }
    }
}
