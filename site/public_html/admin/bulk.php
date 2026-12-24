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

$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), static function (int $id): bool {
    return $id > 0;
}));
$ids = array_values(array_unique($ids));

if (!$ids) {
    flash('error', 'Фото не выбраны.');
    redirect('/admin/');
}

$action = (string)($_POST['action'] ?? '');

if ($action === 'move') {
    $sectionId = (int)($_POST['section_id'] ?? 0);
    $section = Db::fetch('SELECT id, title FROM sections WHERE id = ?', [$sectionId]);
    if (!$section) {
        flash('error', 'Выберите раздел для перемещения.');
        redirect('/admin/');
    }

    // Проверяем, какие id существуют
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $existing = Db::fetchAll('SELECT id FROM photos WHERE id IN (' . $placeholders . ')', $ids);
    $existingIds = array_map(static function (array $r): int {
        return (int)$r['id'];
    }, $existing);

    if ($existingIds) {
        $ph2 = implode(',', array_fill(0, count($existingIds), '?'));
        $params = array_merge([(int)$section['id']], $existingIds);
        Db::exec('UPDATE photos SET section_id = ? WHERE id IN (' . $ph2 . ')', $params);
    }

    $moved = count($existingIds);
    $skipped = count($ids) - $moved;
    $msg = 'Перемещено в раздел «' . $section['title'] . '»: ' . $moved;
    if ($skipped > 0) {
        $msg .= '. Не найдено: ' . $skipped;
    }
    flash($moved > 0 ? 'success' : 'error', $msg);
    redirect('/admin/');
}

if ($action === 'delete') {
    $deleted = 0;
    $errors = [];
    foreach ($ids as $id) {
        $res = PhotoUploader::delete($id);
        if (!empty($res['ok'])) {
            $deleted++;
            $warning = (string)($res['warning'] ?? '');
            if ($warning !== '') {
                $errors[] = '#' . $id . ': ' . $warning;
            }
        } else {
            $errors[] = '#' . $id . ': ' . (string)($res['error'] ?? 'ошибка удаления');
        }
    }

    $msg = 'Удалено фото: ' . $deleted;
    if ($errors) {
        $msg .= '. ' . implode('; ', $errors);
    }
    flash($deleted > 0 ? 'success' : 'error', $msg);
    redirect('/admin/');
}

flash('error', 'Неизвестное действие.');
redirect('/admin/');
