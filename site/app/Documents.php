<?php
declare(strict_types=1);

/**
 * Документы: сканы (PDF, JPG, PNG) для страницы «Записки» → вкладка «Документы».
 * Файлы лежат в public_html/uploads/docs, превью картинок — в uploads/docs/thumbs.
 * Загрузка и удаление — только администратор (проверяется в api.php).
 */
final class Documents
{
    /** Максимальный размер одного файла — 15 МБ (можно переопределить в config: documents.max_file_size) */
    public static function maxSize(): int
    {
        $cfg = $GLOBALS['config']['documents'] ?? [];
        $size = (int)($cfg['max_file_size'] ?? 15 * 1024 * 1024);
        return $size > 0 ? $size : 15 * 1024 * 1024;
    }

    /** @return string[] допустимые расширения */
    public static function allowedExt(): array
    {
        $cfg = $GLOBALS['config']['documents'] ?? [];
        $ext = $cfg['allowed_ext'] ?? ['pdf', 'jpg', 'jpeg', 'png'];
        return array_values(array_map('strtolower', array_map('strval', (array)$ext)));
    }

    public static function dir(): string
    {
        return UPLOAD_ROOT . '/docs';
    }

    public static function thumbsDir(): string
    {
        return self::dir() . '/thumbs';
    }

    /** Имя файла превью для картинки: <hash>.jpg */
    public static function thumbName(string $file): string
    {
        return pathinfo($file, PATHINFO_FILENAME) . '.jpg';
    }

    public static function isImageMime(string $mime): bool
    {
        return in_array($mime, ['image/jpeg', 'image/png'], true);
    }

    /**
     * Сохранить один загруженный файл и добавить запись в таблицу documents.
     *
     * @param array{name:string,tmp_name:string,size:int,error:int} $file
     * @return array{ok:bool,error?:string,doc?:array}
     */
    public static function store(array $file, string $title, int $year): array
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
        if ($size <= 0) {
            return ['ok' => false, 'error' => 'пустой файл'];
        }
        if ($size > self::maxSize()) {
            return ['ok' => false, 'error' => 'больше ' . format_size(self::maxSize())];
        }

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, self::allowedExt(), true)) {
            return ['ok' => false, 'error' => 'недопустимый формат (можно: ' . implode(', ', self::allowedExt()) . ')'];
        }

        $finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
        $mime = $finfo ? (string)$finfo->file($tmp) : (function_exists('mime_content_type') ? (string)mime_content_type($tmp) : '');
        $allowedMime = ['application/pdf', 'image/jpeg', 'image/png'];
        if (!in_array($mime, $allowedMime, true)) {
            return ['ok' => false, 'error' => 'файл не является PDF или изображением'];
        }
        if ($mime === 'application/pdf') {
            $head = (string)@file_get_contents($tmp, false, null, 0, 5);
            if (strncmp($head, '%PDF', 4) !== 0) {
                return ['ok' => false, 'error' => 'файл не является PDF'];
            }
        }

        $hash = sha1_file($tmp);
        if (!$hash) {
            return ['ok' => false, 'error' => 'не удалось вычислить хеш'];
        }

        $storedName = $hash . '.' . $ext;
        if (Db::fetch('SELECT id FROM documents WHERE file = ?', [$storedName])) {
            return ['ok' => false, 'error' => 'уже загружен'];
        }

        $dir = self::dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $path = $dir . '/' . $storedName;
        if (!@move_uploaded_file($tmp, $path)) {
            return ['ok' => false, 'error' => 'не удалось сохранить файл'];
        }
        @chmod($path, 0644);

        if (self::isImageMime($mime)) {
            self::makeThumb($path, self::thumbsDir() . '/' . self::thumbName($storedName), $mime);
        }

        $title = trim($title);
        if ($title === '') {
            $title = pathinfo($name, PATHINFO_FILENAME);
        }
        if (mb_strlen($title) > 255) {
            $title = mb_substr($title, 0, 255);
        }
        if ($year < 1900 || $year > 2100) {
            $year = (int)date('Y');
        }

        Db::exec(
            'INSERT INTO documents (title, year, file, original_name, size, mime) VALUES (?, ?, ?, ?, ?, ?)',
            [$title, $year, $storedName, $name, $size, $mime]
        );
        $id = Db::lastId();

        return ['ok' => true, 'doc' => Db::fetch(
            'SELECT id, title, year, file, original_name, size, mime, created_at FROM documents WHERE id = ?',
            [$id]
        ) ?? []];
    }

    /** Удалить документ: запись в БД, файл и превью */
    public static function remove(int $id): bool
    {
        $doc = Db::fetch('SELECT file FROM documents WHERE id = ?', [$id]);
        if (!$doc) {
            return false;
        }

        $file = basename((string)$doc['file']);
        @unlink(self::dir() . '/' . $file);
        @unlink(self::thumbsDir() . '/' . self::thumbName($file));
        Db::exec('DELETE FROM documents WHERE id = ?', [$id]);
        return true;
    }

    /** Превью для картинки (до 400 px по большей стороне), JPEG на белом фоне */
    private static function makeThumb(string $source, string $target, string $mime): void
    {
        if (!extension_loaded('gd')) {
            return;
        }
        $img = $mime === 'image/png' ? @imagecreatefrompng($source) : @imagecreatefromjpeg($source);
        if (!$img) {
            return;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        if ($w <= 0 || $h <= 0) {
            imagedestroy($img);
            return;
        }

        $scale = min(1.0, 400 / max($w, $h));
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        if (!$dst) {
            imagedestroy($img);
            return;
        }
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $thumbsDir = self::thumbsDir();
        if (!is_dir($thumbsDir)) {
            @mkdir($thumbsDir, 0775, true);
        }
        if (@imagejpeg($dst, $target, 80)) {
            @chmod($target, 0644);
        }

        imagedestroy($img);
        imagedestroy($dst);
    }
}
