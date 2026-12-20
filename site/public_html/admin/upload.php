<?php
declare(strict_types=1);

$bootstrap = __DIR__ . '/../../app/bootstrap.php';
if (!is_file($bootstrap)) {
    $bootstrap = __DIR__ . '/../app/bootstrap.php'; // плоская раскладка на хостинге
}
require $bootstrap;
Auth::require();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/admin/');
}
Csrf::require();

$cfg = $GLOBALS['config']['uploads'] ?? [];
$maxSize = (int)($cfg['max_file_size'] ?? 25 * 1024 * 1024);
$allowedExt = array_map('strtolower', $cfg['allowed_ext'] ?? ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp']);

$files = $_FILES['photos'] ?? null;
if (!$files || !is_array($files['name'])) {
    flash('error', 'Файлы не выбраны.');
    redirect('/admin/');
}

$sectionId = (int)($_POST['section_id'] ?? 0);
if (!Db::fetch('SELECT id FROM sections WHERE id = ?', [$sectionId])) {
    $first = Db::fetch('SELECT id FROM sections ORDER BY sort, id LIMIT 1');
    $sectionId = $first ? (int)$first['id'] : 0;
}
if ($sectionId === 0) {
    flash('error', 'Сначала создайте разделы (sql/seed.sql).');
    redirect('/admin/');
}

$yearInput = (int)($_POST['year'] ?? 0);
$titleInput = trim((string)($_POST['title'] ?? ''));
if (mb_strlen($titleInput) > 255) {
    $titleInput = mb_substr($titleInput, 0, 255);
}

$finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;

$okCount = 0;
$errors = [];

$count = count($files['name']);
for ($i = 0; $i < $count; $i++) {
    $name = (string)$files['name'][$i];
    $tmp = (string)$files['tmp_name'][$i];
    $size = (int)$files['size'][$i];
    $err = (int)$files['error'][$i];

    if ($err !== UPLOAD_ERR_OK) {
        $errors[] = $name . ': ошибка загрузки (код ' . $err . ')';
        continue;
    }
    if (!is_uploaded_file($tmp)) {
        $errors[] = $name . ': файл не загружен';
        continue;
    }
    if ($size <= 0 || $size > $maxSize) {
        $errors[] = $name . ': превышен допустимый размер';
        continue;
    }

    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        $errors[] = $name . ': недопустимое расширение';
        continue;
    }

    $mime = $finfo ? $finfo->file($tmp) : (function_exists('mime_content_type') ? mime_content_type($tmp) : '');
    if (!is_string($mime) || strpos($mime, 'image/') !== 0) {
        $errors[] = $name . ': файл не является изображением';
        continue;
    }

    $hash = sha1_file($tmp);
    if (!$hash) {
        $errors[] = $name . ': не удалось вычислить хеш';
        continue;
    }

    if (Db::fetch('SELECT id FROM photos WHERE hash = ?', [$hash])) {
        $errors[] = $name . ': дубликат, уже есть в архиве';
        continue;
    }

    $result = ImageProcessor::process($tmp, $hash, $ext, $cfg);
    if (empty($result['ok'])) {
        $errors[] = $name . ': ' . ($result['error'] ?? 'ошибка обработки');
        continue;
    }

    $year = $yearInput;
    if ($year < 1900 || $year > 2100) {
        if (!empty($result['taken_at'])) {
            $year = (int)substr((string)$result['taken_at'], 0, 4);
        } elseif (preg_match('/(19|20)\d{2}/', $name, $m)) {
            $year = (int)$m[0];
        } else {
            $year = (int)date('Y');
        }
    }
    if ($year < 1900 || $year > 2100) {
        $year = (int)date('Y');
    }

    $takenAt = $result['taken_at'] ?? null;

    // Оригинал: S3 (основной режим) или локально (запасной режим)
    $storage = 'local';
    $s3Key = '';
    $origName = $hash . '.' . $ext;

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
            $errors[] = $name . ': не удалось загрузить оригинал в S3 (' . $e->getMessage() . '), сохранено локально';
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
            $errors[] = $name . ': не удалось сохранить оригинал';
            continue;
        }
        @chmod($origPath, 0644);
    } else {
        @unlink($tmp);
    }

    Db::exec(
        'INSERT INTO photos
            (section_id, year, title, original_name, original, thumb, medium, width, height, size, mime, hash, storage, s3_key, status, taken_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            $sectionId,
            $year,
            $titleInput,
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

    $okCount++;
}

if ($okCount > 0) {
    flash('success', 'Загружено фото: ' . $okCount);
}
if ($errors) {
    flash('error', implode("\n", $errors));
}

redirect('/admin/');
