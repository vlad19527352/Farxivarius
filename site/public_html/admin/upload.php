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

$okCount = 0;
$errors = [];

$count = count($files['name']);
for ($i = 0; $i < $count; $i++) {
    $name = (string)$files['name'][$i];
    $res = PhotoUploader::store([
        'name'     => $name,
        'tmp_name' => (string)$files['tmp_name'][$i],
        'size'     => (int)$files['size'][$i],
        'error'    => (int)$files['error'][$i],
    ], $sectionId, $yearInput, $titleInput, $cfg);

    if (!empty($res['ok'])) {
        $okCount++;
        foreach (($res['warnings'] ?? []) as $w) {
            $errors[] = $name . ': ' . $w;
        }
    } else {
        $errors[] = $name . ': ' . ($res['error'] ?? 'ошибка загрузки');
    }
}

if ($okCount > 0) {
    flash('success', 'Загружено фото: ' . $okCount);
}
if ($errors) {
    flash('error', implode("\n", $errors));
}

redirect('/admin/');
