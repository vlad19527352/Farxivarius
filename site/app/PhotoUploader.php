<?php
declare(strict_types=1);

/**
 * Загрузка одного фото: проверка, обработка (ImageProcessor), сохранение оригинала
 * (S3 или локально) и запись в таблицу photos.
 * Используется админкой (admin/upload.php) и API (api.php?action=photo_upload).
 */
final class PhotoUploader
{
    public static function maxSize(array $cfg): int
    {
        return (int)($cfg['max_file_size'] ?? 25 * 1024 * 1024);
    }

    /** @return string[] допустимые расширения */
    public static function allowedExt(array $cfg): array
    {
        return array_map('strtolower', $cfg['allowed_ext'] ?? ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp']);
    }

    /**
     * @param array{name:string,tmp_name:string,size:int,error:int} $file
     * @return array{ok:bool,error?:string,warnings?:string[],photo?:array}
     */
    public static function store(array $file, int $sectionId, int $year, string $title, array $cfg = []): array
    {
        $name = (string)($file['name'] ?? '');
        $tmp = (string)($file['tmp_name'] ?? '');
        $size = (int)($file['size'] ?? 0);
        $err = (int)($file['error'] ?? 0);

        if ($err !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'ошибка загрузки (код ' . $err . ')'];
        }
        if (!is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'файл не загружен'];
        }
        if ($size <= 0 || $size > self::maxSize($cfg)) {
            return ['ok' => false, 'error' => 'превышен допустимый размер'];
        }

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, self::allowedExt($cfg), true)) {
            return ['ok' => false, 'error' => 'недопустимое расширение'];
        }

        $finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
        $mime = $finfo ? $finfo->file($tmp) : (function_exists('mime_content_type') ? mime_content_type($tmp) : '');
        if (!is_string($mime) || strpos($mime, 'image/') !== 0) {
            return ['ok' => false, 'error' => 'файл не является изображением'];
        }

        $hash = sha1_file($tmp);
        if (!$hash) {
            return ['ok' => false, 'error' => 'не удалось вычислить хеш'];
        }
        if (Db::fetch('SELECT id FROM photos WHERE hash = ?', [$hash])) {
            return ['ok' => false, 'error' => 'дубликат, уже есть в архиве'];
        }

        $result = ImageProcessor::process($tmp, $hash, $ext, $cfg);
        if (empty($result['ok'])) {
            return ['ok' => false, 'error' => (string)($result['error'] ?? 'ошибка обработки')];
        }

        $takenAt = $result['taken_at'] ?? null;
        $year = self::resolveYear($year, $takenAt, $name);

        $warnings = [];
        $storage = 'local';
        $s3Key = '';
        $origName = $hash . '.' . $ext;

        // Оригинал: S3 (основной режим) или локально (запасной режим)
        $driver = (string)($GLOBALS['config']['storage']['driver'] ?? 'local');
        if ($driver === 's3') {
            try {
                $s3 = new S3Client($GLOBALS['config']['storage']['s3'] ?? []);
                $candidateKey = 'original/' . $year . '/' . substr($hash, 0, 2) . '/' . $hash . '.' . $ext;
                $s3->putFile($tmp, $candidateKey, (string)$mime);
                $storage = 's3';
                $s3Key = $candidateKey;
                $origName = '';
            } catch (Throwable $e) {
                error_log('S3 upload: ' . $e->getMessage());
                $warnings[] = 'не удалось загрузить оригинал в S3, сохранено локально';
                $storage = 'local';
                $s3Key = '';
                $origName = $hash . '.' . $ext;
            }
        }

        if ($storage === 'local') {
            $origDir = UPLOAD_ROOT . '/photos/original';
            if (!is_dir($origDir)) {
                @mkdir($origDir, 0775, true);
            }
            $origPath = $origDir . '/' . $origName;
            if (!@move_uploaded_file($tmp, $origPath)) {
                @unlink(UPLOAD_ROOT . '/photos/thumbs/' . $result['thumb']);
                @unlink(UPLOAD_ROOT . '/photos/medium/' . $result['medium']);
                return ['ok' => false, 'error' => 'не удалось сохранить оригинал'];
            }
            @chmod($origPath, 0644);
        } else {
            @unlink($tmp);
        }

        $title = trim($title);
        if (mb_strlen($title) > 255) {
            $title = mb_substr($title, 0, 255);
        }

        Db::exec(
            'INSERT INTO photos
                (section_id, year, title, original_name, original, thumb, medium, width, height, size, mime, hash, storage, s3_key, status, taken_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $sectionId,
                $year,
                $title,
                $name,
                $origName,
                $result['thumb'],
                $result['medium'],
                (int)$result['width'],
                (int)$result['height'],
                $size,
                (string)$mime,
                $hash,
                $storage,
                $s3Key,
                'ready',
                $takenAt,
            ]
        );
        $id = Db::lastId();

        $row = Db::fetch(
            'SELECT id, title, thumb, medium, width, height, year, taken_at FROM photos WHERE id = ?',
            [$id]
        );

        return ['ok' => true, 'warnings' => $warnings, 'photo' => $row ?? []];
    }

    /**
     * Удалить фото: файлы (thumbs, medium, оригинал), объект в S3 и запись в БД.
     * Если фото было обложкой главной — обложка сбрасывается.
     *
     * @return array{ok:bool,error?:string,warning?:string}
     */
    public static function delete(int $id): array
    {
        $photo = Db::fetch('SELECT id, thumb, medium, original, storage, s3_key FROM photos WHERE id = ?', [$id]);
        if (!$photo) {
            return ['ok' => false, 'error' => 'Фото не найдено.'];
        }

        $paths = [
            UPLOAD_ROOT . '/photos/thumbs/' . basename((string)$photo['thumb']),
            UPLOAD_ROOT . '/photos/medium/' . basename((string)$photo['medium']),
            UPLOAD_ROOT . '/photos/original/' . basename((string)$photo['original']),
        ];
        foreach ($paths as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        // Оригинал в S3 — удаляем объект из бакета
        $warning = '';
        if (($photo['storage'] ?? '') === 's3' && !empty($photo['s3_key'])) {
            try {
                $s3 = new S3Client($GLOBALS['config']['storage']['s3'] ?? []);
                $s3->deleteObject((string)$photo['s3_key']);
            } catch (Throwable $e) {
                error_log('S3 delete: ' . $e->getMessage());
                $warning = 'оригинал в S3 удалить не удалось: ' . $e->getMessage();
            }
        }

        Db::exec('DELETE FROM photos WHERE id = ?', [$id]);

        if ((int)(setting('hero_photo_id') ?? 0) === $id) {
            setting_set('hero_photo_id', '');
        }

        return ['ok' => true, 'warning' => $warning];
    }

    /** Год: из формы → из EXIF → из имени файла → текущий */
    private static function resolveYear(int $year, ?string $takenAt, string $name): int
    {
        if ($year >= 1900 && $year <= 2100) {
            return $year;
        }
        if ($takenAt !== null && $takenAt !== '') {
            $y = (int)substr($takenAt, 0, 4);
            if ($y >= 1900 && $y <= 2100) {
                return $y;
            }
        }
        if (preg_match('/(19|20)\d{2}/', $name, $m)) {
            $y = (int)$m[0];
            if ($y >= 1900 && $y <= 2100) {
                return $y;
            }
        }
        return (int)date('Y');
    }
}
