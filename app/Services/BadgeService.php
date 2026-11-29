<?php
declare(strict_types=1);

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\Writer\PngWriter;

final class BadgeService
{
    public static function png(array $employee): string
    {
        $width = 1200;
        $height = 750;
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, true);
        $navy = imagecolorallocate($image, 23, 50, 77);
        $blue = imagecolorallocate($image, 37, 99, 135);
        $white = imagecolorallocate($image, 255, 255, 255);
        $muted = imagecolorallocate($image, 88, 106, 120);
        imagefill($image, 0, 0, $white);
        imagefilledrectangle($image, 0, 0, $width, 135, $navy);
        imagefilledrectangle($image, 0, 135, 22, $height, $blue);

        self::text($image, 'SPISAK', 55, 45, 42, $white, true);
        self::text($image, 'BADGE EMPLOYÉ', 55, 93, 22, $white, false);
        self::text($image, strtoupper((string) $employee['last_name']), 370, 245, 42, $navy, true);
        self::text($image, (string) $employee['first_name'], 370, 305, 34, $blue, false);
        self::text($image, (string) $employee['job_title'], 370, 365, 24, $muted, false);
        self::text($image, 'Matricule : ' . (string) $employee['matricule'], 370, 430, 24, $navy, false);
        self::text($image, 'QR personnel · Présences sécurisées', 370, 665, 20, $muted, false);

        self::drawPhoto($image, $employee, 75, 205, 235, 285);
        $qr = imagecreatefromstring(self::qrPng($employee));
        if ($qr !== false) {
            imagecopyresampled($image, $qr, 805, 205, 0, 0, 315, 315, imagesx($qr), imagesy($qr));
            imagedestroy($qr);
        }

        ob_start();
        imagepng($image, null, 6);
        $output = (string) ob_get_clean();
        imagedestroy($image);
        return $output;
    }

    public static function pdf(array $employee): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $name = htmlspecialchars((string) $employee['last_name'] . ' ' . $employee['first_name'], ENT_QUOTES, 'UTF-8');
        $job = htmlspecialchars((string) $employee['job_title'], ENT_QUOTES, 'UTF-8');
        $matricule = htmlspecialchars((string) $employee['matricule'], ENT_QUOTES, 'UTF-8');
        $qr = 'data:image/png;base64,' . base64_encode(self::qrPng($employee));
        $photo = self::photoDataUri($employee);
        $photoHtml = $photo !== null ? '<img class="photo" src="' . $photo . '" alt="">' : '<div class="photo fallback">' . htmlspecialchars(self::initials($employee), ENT_QUOTES, 'UTF-8') . '</div>';
        $dompdf->loadHtml('<!doctype html><html><head><meta charset="utf-8"><style>
            @page { margin: 0; size: A6 landscape; }
            * { box-sizing: border-box; }
            body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #17324d; }
            .badge { width: 148mm; height: 100mm; border: 1px solid #d8e1e8; position: relative; overflow: hidden; background: #fff; }
            .header { height: 22mm; background: #17324d; color: #fff; padding: 6mm 8mm; }
            .brand { font-size: 22pt; font-weight: bold; letter-spacing: 1px; }
            .subtitle { font-size: 8pt; margin-top: 2mm; color: #d5e8f3; }
            .accent { position: absolute; top: 22mm; bottom: 0; left: 0; width: 4mm; background: #256387; }
            .photo { position: absolute; left: 12mm; top: 37mm; width: 32mm; height: 38mm; object-fit: cover; border-radius: 2mm; }
            .fallback { background: #dbeaf1; color: #17324d; text-align: center; padding-top: 12mm; font-size: 18pt; font-weight: bold; }
            .identity { position: absolute; left: 51mm; top: 37mm; width: 52mm; }
            .name { font-size: 16pt; font-weight: bold; text-transform: uppercase; }
            .first-name { font-size: 13pt; color: #256387; margin-top: 2mm; }
            .job { color: #586a78; font-size: 9pt; margin-top: 4mm; }
            .number { font-size: 9pt; margin-top: 5mm; }
            .qr { position: absolute; right: 9mm; top: 35mm; width: 43mm; height: 43mm; }
            .footer { position: absolute; left: 51mm; bottom: 10mm; color: #586a78; font-size: 7pt; }
        </style></head><body><div class="badge"><div class="header"><div class="brand">SPISAK</div><div class="subtitle">BADGE EMPLOYÉ · IDENTIFICATION PERSONNELLE</div></div><div class="accent"></div>' . $photoHtml . '<div class="identity"><div class="name">' . $name . '</div><div class="first-name">' . htmlspecialchars((string) $employee['first_name'], ENT_QUOTES, 'UTF-8') . '</div><div class="job">' . $job . '</div><div class="number">Matricule : ' . $matricule . '</div></div><img class="qr" src="' . $qr . '" alt="QR personnel"><div class="footer">Présences sécurisées · À restituer en fin de mission</div></div></body></html>');
        $dompdf->setPaper('A6', 'landscape');
        $dompdf->render();
        return $dompdf->output();
    }

    private static function qrPng(array $employee): string
    {
        $payload = self::payload($employee);
        $result = (new Builder(writer: new PngWriter()))->build(
            data: $payload,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 520,
            margin: 18,
        );
        return $result->getString();
    }

    private static function payload(array $employee): string
    {
        $id = (string) $employee['id'];
        $secret = (string) ($_ENV['APP_KEY'] ?? 'spisak-local-badge-key-change-me');
        $version = (int) ($employee['qr_token_version'] ?? 1);
        $token = hash_hmac('sha256', 'employee:' . $id . ':' . (string) $employee['matricule'] . ':' . $version, $secret);
        return rtrim((string) ($_ENV['APP_URL'] ?? 'http://localhost'), '/') . '/attendance/qr/employee/' . rawurlencode($id) . '?token=' . $token;
    }

    private static function drawPhoto(\GdImage $image, array $employee, int $x, int $y, int $width, int $height): void
    {
        $photo = self::photoDataUri($employee);
        if ($photo !== null && preg_match('/^data:image\/(jpeg|png|webp);base64,(.+)$/', $photo, $matches) === 1) {
            $source = imagecreatefromstring(base64_decode($matches[2], true) ?: '');
            if ($source !== false) {
                imagecopyresampled($image, $source, $x, $y, 0, 0, $width, $height, imagesx($source), imagesy($source));
                imagedestroy($source);
                return;
            }
        }
        $background = imagecolorallocate($image, 219, 234, 241);
        imagefilledrectangle($image, $x, $y, $x + $width, $y + $height, $background);
        self::text($image, self::initials($employee), $x + 67, $y + 145, 34, imagecolorallocate($image, 23, 50, 77), true);
    }

    private static function photoDataUri(array $employee): ?string
    {
        $relative = trim((string) ($employee['photo_path'] ?? ''));
        $root = realpath(dirname(__DIR__, 2) . '/storage/uploads/employees');
        $path = $relative !== '' ? realpath(dirname(__DIR__, 2) . '/' . ltrim($relative, '/')) : false;
        if (!$root || !$path || !is_file($path) || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }
        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
    }

    private static function initials(array $employee): string
    {
        return strtoupper(substr((string) ($employee['first_name'] ?? ''), 0, 1) . substr((string) ($employee['last_name'] ?? ''), 0, 1));
    }

    private static function text(\GdImage $image, string $text, int $x, int $y, int $size, int $color, bool $bold): void
    {
        $font = $bold ? 'C:/Windows/Fonts/arialbd.ttf' : 'C:/Windows/Fonts/arial.ttf';
        if (is_file($font) && function_exists('imagettftext')) {
            imagettftext($image, $size, 0, $x, $y, $color, $font, $text);
            return;
        }
        imagestring($image, 5, $x, $y - 18, $text, $color);
    }
}
