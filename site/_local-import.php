<?php
/**
 * CLI-скрипт: массовая загрузка фото в локальную базу.
 * Использование: php _local-import.php <папка> <лимит>
 * Оригинал хранится локально (storage=local), S3 не используется.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Только для CLI');
}

$root = __DIR__;
require $root . '/app/bootstrap.php';

$folder = $argv[1] ?? '';
$limit  = (int)($argv[2] ?? 40);

if ($folder === '' || !is_dir($folder)) {
    exit('Укажите папку: php _local-import.php "D:/_Фотоархив/2015" 40');
}

$cfg = $GLOBALS['config']['uploads'] ?? [];

// Разделы по порядку: family, kids, travel, friends
$sections = Db::fetchAll('SELECT id, slug FROM sections ORDER BY sort, id');
if (!$sections) {
    exit('Нет разделов — импортируйте sql/seed.sql');
}
$sectionIds = array_map('intval', array_column($sections, 'id'));

$exts = ['jpg', 'jpeg', 'png', 'webp'];
$rii  = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));

$files = [];
foreach ($rii as $f) {
    if (!$f->isFile()) {
        continue;
    }
    if (in_array(strtolower($f->getExtension()), $exts, true)) {
        $files[] = $f->getPathname();
    }
}
// Перемешиваем, чтобы в разделы попадали разные фото
shuffle($files);
$files = array_slice($files, 0, $limit);

$ok = 0;
$skip = 0;
$i = 0;

foreach ($files as $path) {
    $i++;
    $name = basename($path);
    $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));

    $hash = @sha1_file($path);
    if (!$hash) {
        echo "- {$name}: хеш не вычислен\n";
        $skip++;
        continue;
    }
    if (Db::fetch('SELECT id FROM photos WHERE hash = ?', [$hash])) {
        echo "- {$name}: дубликат\n";
        $skip++;
        continue;
    }

    $result = ImageProcessor::process($path, $hash, $ext, $cfg);
    if (empty($result['ok'])) {
        echo "- {$name}: " . ($result['error'] ?? 'ошибка обработки') . "\n";
        $skip++;
        continue;
    }

    $year = (int)(substr(basename(dirname($path)), 0, 4));
    if ($year < 1900 || $year > 2100) {
        $year = (int)($result['taken_at'] ? substr((string)$result['taken_at'], 0, 4) : date('Y'));
    }

    $sectionId = $sectionIds[$i % count($sectionIds)];

    $origDir = UPLOAD_ROOT . '/photos/original';
    if (!is_dir($origDir)) {
        @mkdir($origDir, 0775, true);
    }
    $origName = $hash . '.' . $ext;
    if (!@copy($path, $origDir . '/' . $origName)) {
        echo "- {$name}: не удалось скопировать оригинал\n";
        @unlink(UPLOAD_ROOT . '/photos/thumbs/' . $result['thumb']);
        @unlink(UPLOAD_ROOT . '/photos/medium/' . $result['medium']);
        $skip++;
        continue;
    }
    @chmod($origDir . '/' . $origName, 0644);

    $title = date('d.m.Y', (int)filemtime($path)) . ' — ' . $name;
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
            (int)filesize($path),
            (string)$result['mime'],
            $hash,
            'local',
            '',
            'ready',
            $result['taken_at'] ?? null,
        ]
    );
    $ok++;
    echo "+ {$name} -> раздел {$sectionId}, {$year}\n";
}

echo "\nГотово: добавлено {$ok}, пропущено {$skip}\n";
