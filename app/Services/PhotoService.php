<?php
declare(strict_types=1);

namespace App\Services;

final class PhotoService
{
    public static function store(?array $file, string $directory = 'employees'): ?string
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 2 * 1024 * 1024) throw new \InvalidArgumentException('La photo doit être une image de 2 Mo maximum.');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $dimensions = @getimagesize($file['tmp_name']);
        if (!isset($allowed[$mime]) || $dimensions === false) throw new \InvalidArgumentException('Format photo refusé. Utilisez JPG, PNG ou WebP.');
        $source = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
        if ($source === false) throw new \RuntimeException('La photo ne peut pas être lue par le serveur.');
        $width = (int) $dimensions[0]; $height = (int) $dimensions[1]; $scale = min(1.0, 1200 / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale)); $targetHeight = max(1, (int) round($height * $scale)); $target = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($mime !== 'image/jpeg') { imagealphablending($target, false); imagesavealpha($target, true); $transparent = imagecolorallocatealpha($target, 255, 255, 255, 127); imagefilledrectangle($target, 0, 0, $targetWidth, $targetHeight, $transparent); } else { $background = imagecolorallocate($target, 255, 255, 255); imagefilledrectangle($target, 0, 0, $targetWidth, $targetHeight, $background); }
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        $directory = trim($directory, '/\\');
        if ($directory === '' || str_contains($directory, '..')) throw new \InvalidArgumentException('Dossier photo invalide.');
        $dir = dirname(__DIR__, 2) . '/storage/uploads/' . $directory;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) { imagedestroy($source); imagedestroy($target); throw new \RuntimeException('Impossible de créer le dossier des photos.'); }
        $extension = $allowed[$mime]; $name = bin2hex(random_bytes(16)) . '.' . $extension; $path = $dir . '/' . $name;
        $written = match ($mime) { 'image/jpeg' => imagejpeg($target, $path, 86), 'image/png' => imagepng($target, $path, 6), 'image/webp' => function_exists('imagewebp') ? imagewebp($target, $path, 86) : false, default => false };
        imagedestroy($source); imagedestroy($target);
        if (!$written) throw new \RuntimeException('Impossible de stocker la photo redimensionnée.');
        return 'storage/uploads/' . $directory . '/' . $name;
    }
}
