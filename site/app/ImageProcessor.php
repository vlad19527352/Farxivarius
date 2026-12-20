<?php
declare(strict_types=1);

/**
 * Обработка изображений через GD (есть на любом виртуальном хостинге).
 * Создаёт thumb (400 px) и medium (1920 px) в WebP (fallback JPEG),
 * читает EXIF-дату и ориентацию.
 */
final class ImageProcessor
{
    /**
     * @return array{ok:bool,error?:string,width?:int,height?:int,mime?:string,taken_at?:?string,thumb?:string,medium?:string}
     */
    public static function process(string $source, string $hash, string $ext, array $cfg): array
    {
        if (!extension_loaded('gd')) {
            return ['ok' => false, 'error' => 'Расширение GD недоступно на хостинге'];
        }

        $info = @getimagesize($source);
        if ($info === false) {
            return ['ok' => false, 'error' => 'Не удалось прочитать изображение'];
        }

        $mime = (string)($info['mime'] ?? '');
        $allowedMime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp'];
        if (!in_array($mime, $allowedMime, true)) {
            return ['ok' => false, 'error' => 'Неподдерживаемый тип изображения: ' . $mime];
        }

        $src = self::open($source, $mime);
        if ($src === null) {
            return ['ok' => false, 'error' => 'Не удалось открыть изображение'];
        }

        $orientation = 1;
        $takenAt = null;

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($source, 'IFD0,EXIF', true);
            if (is_array($exif)) {
                $orientation = (int)($exif['IFD0']['Orientation'] ?? $exif['Orientation'] ?? 1);

                $dateStr = $exif['EXIF']['DateTimeOriginal']
                    ?? $exif['EXIF']['DateTimeDigitized']
                    ?? $exif['IFD0']['DateTime']
                    ?? null;

                if (is_string($dateStr) && preg_match('/^(\d{4}):(\d{2}):(\d{2})/', $dateStr, $m)) {
                    $y = (int)$m[1];
                    if ($y >= 1990 && $y <= 2100) {
                        $takenAt = $m[1] . '-' . $m[2] . '-' . $m[3];
                    }
                }
            }
        }

        $src = self::applyOrientation($src, $orientation);
        if ($src === null) {
            return ['ok' => false, 'error' => 'Ошибка поворота изображения'];
        }

        $thumbSize = (int)($cfg['thumb_size'] ?? 400);
        $mediumSize = (int)($cfg['medium_size'] ?? 1920);
        $quality = (int)($cfg['quality'] ?? 75);

        $thumb = self::resize($src, $thumbSize);
        if ($thumb === null) {
            imagedestroy($src);
            return ['ok' => false, 'error' => 'Ошибка создания эскиза'];
        }

        $medium = self::resize($src, $mediumSize);
        if ($medium === null) {
            imagedestroy($src);
            imagedestroy($thumb);
            return ['ok' => false, 'error' => 'Ошибка создания средней версии'];
        }

        $thumbsDir = UPLOAD_ROOT . '/photos/thumbs';
        $mediumDir = UPLOAD_ROOT . '/photos/medium';
        if (!is_dir($thumbsDir)) {
            @mkdir($thumbsDir, 0775, true);
        }
        if (!is_dir($mediumDir)) {
            @mkdir($mediumDir, 0775, true);
        }

        $useWebp = function_exists('imagewebp');
        $thumbName = $hash . ($useWebp ? '.webp' : '.jpg');
        $mediumName = $hash . ($useWebp ? '.webp' : '.jpg');

        if ($useWebp) {
            $okThumb = @imagewebp($thumb, $thumbsDir . '/' . $thumbName, $quality);
            $okMedium = @imagewebp($medium, $mediumDir . '/' . $mediumName, $quality);
        } else {
            $okThumb = @imagejpeg($thumb, $thumbsDir . '/' . $thumbName, 80);
            $okMedium = @imagejpeg($medium, $mediumDir . '/' . $mediumName, 80);
        }

        // Права на файлы: чтобы веб-сервер мог отдавать превью (на некоторых хостингах umask даёт 600)
        if ($okThumb) {
            @chmod($thumbsDir . '/' . $thumbName, 0644);
        }
        if ($okMedium) {
            @chmod($mediumDir . '/' . $mediumName, 0644);
        }

        $mw = imagesx($medium);
        $mh = imagesy($medium);

        imagedestroy($src);
        imagedestroy($thumb);
        imagedestroy($medium);

        if (!$okThumb || !$okMedium) {
            return ['ok' => false, 'error' => 'Не удалось сохранить превью'];
        }

        return [
            'ok'       => true,
            'width'    => $mw,
            'height'   => $mh,
            'mime'     => $mime,
            'taken_at' => $takenAt,
            'thumb'    => $thumbName,
            'medium'   => $mediumName,
        ];
    }

    /** @return GdImage|resource|null */
    private static function open(string $path, string $mime)
    {
        switch ($mime) {
            case 'image/jpeg':
                $img = @imagecreatefromjpeg($path);
                break;
            case 'image/png':
                $img = @imagecreatefrompng($path);
                break;
            case 'image/gif':
                $img = @imagecreatefromgif($path);
                break;
            case 'image/webp':
                $img = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null;
                break;
            case 'image/bmp':
                $img = function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($path) : null;
                break;
            default:
                $img = null;
        }

        return $img ?: null;
    }

    /** @return GdImage|resource|null */
    private static function applyOrientation($img, int $orientation)
    {
        switch ($orientation) {
            case 2:
                imageflip($img, IMG_FLIP_HORIZONTAL);
                return $img;
            case 3:
                $r = imagerotate($img, 180, 0);
                imagedestroy($img);
                return $r ?: null;
            case 4:
                imageflip($img, IMG_FLIP_VERTICAL);
                return $img;
            case 5:
                $r = imagerotate($img, -90, 0);
                imagedestroy($img);
                if ($r) {
                    imageflip($r, IMG_FLIP_HORIZONTAL);
                }
                return $r ?: null;
            case 6:
                $r = imagerotate($img, -90, 0);
                imagedestroy($img);
                return $r ?: null;
            case 7:
                $r = imagerotate($img, 90, 0);
                imagedestroy($img);
                if ($r) {
                    imageflip($r, IMG_FLIP_HORIZONTAL);
                }
                return $r ?: null;
            case 8:
                $r = imagerotate($img, 90, 0);
                imagedestroy($img);
                return $r ?: null;
            default:
                return $img;
        }
    }

    /** @return GdImage|resource|null */
    private static function resize($src, int $maxSide)
    {
        $w = imagesx($src);
        $h = imagesy($src);
        if ($w <= 0 || $h <= 0) {
            return null;
        }

        $maxSide = max(50, $maxSide);
        $scale = min(1.0, $maxSide / max($w, $h));
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        if (!$dst) {
            return null;
        }

        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $dst;
    }
}
