<?php
declare(strict_types=1);

$bootstrap = __DIR__ . '/../app/bootstrap.php';
if (!is_file($bootstrap)) {
    $bootstrap = __DIR__ . '/app/bootstrap.php'; // плоская раскладка на хостинге
}
require $bootstrap;

$action = (string)($_GET['action'] ?? '');

try {
    switch ($action) {
        case 'hero':
            $settings = settings_all(true);
            $photo = null;
            if (!empty($settings['hero_photo_id'])) {
                $photo = Db::fetch(
                    "SELECT id, title, medium, width, height, year FROM photos WHERE id = ? AND status = 'ready'",
                    [(int)$settings['hero_photo_id']]
                );
            }
            json_out(['ok' => true, 'data' => [
                'url'      => $photo && !empty($photo['medium']) ? '/uploads/photos/medium/' . $photo['medium'] : null,
                'position' => site_setting('hero_position'),
                'width'    => $photo ? (int)$photo['width'] : 0,
                'height'   => $photo ? (int)$photo['height'] : 0,
                'title'    => $photo['title'] ?? '',
            ]]);
            break;

        case 'sections':
            $rows = Db::fetchAll(
                "SELECT s.id, s.slug, s.title,
                        (SELECT COUNT(*) FROM photos p WHERE p.section_id = s.id AND p.status = 'ready') AS count
                 FROM sections s
                 WHERE s.visible = 1
                 ORDER BY s.sort, s.id"
            );
            $data = array_map(static function (array $r): array {
                return [
                    'slug'  => $r['slug'],
                    'title' => $r['title'],
                    'count' => (int)$r['count'],
                ];
            }, $rows);
            json_out(['ok' => true, 'data' => $data]);
            break;

        case 'photos':
            $section = (string)($_GET['section'] ?? '');
            $year = (int)($_GET['year'] ?? 0);
            $after = (int)($_GET['after'] ?? 0);
            $limit = (int)($_GET['limit'] ?? 60);
            if ($limit < 1) {
                $limit = 60;
            }
            if ($limit > 120) {
                $limit = 120;
            }

            $sec = Db::fetch('SELECT id FROM sections WHERE slug = ?', [$section]);
            if (!$sec) {
                json_out(['ok' => false, 'error' => ['code' => 'bad_request', 'message' => 'Неизвестный раздел']], 400);
            }

            $sql = "SELECT id, title, thumb, medium, width, height, year, taken_at
                    FROM photos
                    WHERE section_id = ? AND status = 'ready'";
            $params = [(int)$sec['id']];

            if ($year > 0) {
                $sql .= ' AND year = ?';
                $params[] = $year;
            }
            if ($after > 0) {
                $sql .= ' AND id < ?';
                $params[] = $after;
            }

            $sql .= ' ORDER BY id DESC LIMIT ' . ($limit + 1);
            $rows = Db::fetchAll($sql, $params);

            $hasMore = count($rows) > $limit;
            if ($hasMore) {
                array_pop($rows);
            }

            $items = array_map('photo_payload', $rows);

            $nextAfter = ($hasMore && $items) ? $items[count($items) - 1]['id'] : null;

            json_out(['ok' => true, 'data' => [
                'items'      => $items,
                'has_more'   => $hasMore,
                'next_after' => $nextAfter,
            ]]);
            break;

        case 'photo_upload':
            if (!Auth::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => 'Загружать фото может только администратор']], 403);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                json_out(['ok' => false, 'error' => ['code' => 'bad_request', 'message' => 'Нужен POST']], 405);
            }
            if (!Csrf::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'csrf', 'message' => 'Обновите страницу и попробуйте ещё раз']], 403);
            }

            $slug = (string)($_POST['section'] ?? '');
            $sec = Db::fetch('SELECT id FROM sections WHERE slug = ?', [$slug]);
            if (!$sec) {
                json_out(['ok' => false, 'error' => ['code' => 'bad_request', 'message' => 'Неизвестный раздел']], 400);
            }

            $files = $_FILES['photos'] ?? null;
            if (!$files || !is_array($files['name'])) {
                json_out(['ok' => false, 'error' => ['code' => 'no_files', 'message' => 'Файлы не выбраны']], 400);
            }

            $year = (int)($_POST['year'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            $cfg = $GLOBALS['config']['uploads'] ?? [];

            $added = [];
            $errors = [];
            $warnings = [];

            $count = count($files['name']);
            for ($i = 0; $i < $count; $i++) {
                $name = (string)$files['name'][$i];
                $res = PhotoUploader::store([
                    'name'     => $name,
                    'tmp_name' => (string)$files['tmp_name'][$i],
                    'size'     => (int)$files['size'][$i],
                    'error'    => (int)$files['error'][$i],
                ], (int)$sec['id'], $year, $title, $cfg);

                if (!empty($res['ok'])) {
                    $added[] = photo_payload($res['photo'] ?? []);
                    foreach (($res['warnings'] ?? []) as $w) {
                        $warnings[] = $name . ': ' . $w;
                    }
                } else {
                    $errors[] = $name . ': ' . ($res['error'] ?? 'ошибка загрузки');
                }
            }

            json_out(['ok' => true, 'data' => [
                'added'    => $added,
                'errors'   => $errors,
                'warnings' => $warnings,
            ]]);
            break;

        /* ---------- Записки ---------- */

        case 'notes_list':
            $rows = Db::fetchAll('SELECT id, body, note_date, created_at FROM notes ORDER BY id DESC LIMIT 30');
            json_out(['ok' => true, 'data' => ['items' => array_map('note_payload', $rows)]]);
            break;

        case 'note_add':
            if (!Auth::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => 'Записки может добавлять только администратор']], 403);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                json_out(['ok' => false, 'error' => ['code' => 'bad_request', 'message' => 'Нужен POST']], 405);
            }
            if (!Csrf::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'csrf', 'message' => 'Обновите страницу и попробуйте ещё раз']], 403);
            }

            $body = trim((string)($_POST['body'] ?? ''));
            $body = trim((string)preg_replace('/\s+/u', ' ', $body));
            if ($body === '') {
                json_out(['ok' => false, 'error' => ['code' => 'empty', 'message' => 'Пустая записка']], 400);
            }
            if (mb_strlen($body) > 500) {
                json_out(['ok' => false, 'error' => ['code' => 'too_long', 'message' => 'Слишком длинная записка (до 500 знаков)']], 400);
            }

            Db::exec(
                'INSERT INTO notes (title, body, note_date) VALUES (?, ?, CURDATE())',
                [mb_substr($body, 0, 80), $body]
            );
            $row = Db::fetch('SELECT id, body, note_date, created_at FROM notes WHERE id = ?', [Db::lastId()]);
            json_out(['ok' => true, 'data' => ['note' => note_payload($row ?? [])]]);
            break;

        case 'note_delete':
            if (!Auth::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => 'Доступно только администратору']], 403);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                json_out(['ok' => false, 'error' => ['code' => 'bad_request', 'message' => 'Нужен POST']], 405);
            }
            if (!Csrf::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'csrf', 'message' => 'Обновите страницу и попробуйте ещё раз']], 403);
            }
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                Db::exec('DELETE FROM notes WHERE id = ?', [$id]);
            }
            json_out(['ok' => true, 'data' => ['deleted' => $id]]);
            break;

        /* ---------- Документы ---------- */

        case 'docs_list':
            $rows = Db::fetchAll('SELECT id, title, year, file, original_name, size, mime, created_at FROM documents ORDER BY year DESC, id DESC');
            json_out(['ok' => true, 'data' => ['items' => array_map('doc_payload', $rows)]]);
            break;

        case 'doc_upload':
            if (!Auth::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => 'Загружать документы может только администратор']], 403);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                json_out(['ok' => false, 'error' => ['code' => 'bad_request', 'message' => 'Нужен POST']], 405);
            }
            if (!Csrf::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'csrf', 'message' => 'Обновите страницу и попробуйте ещё раз']], 403);
            }

            $files = $_FILES['documents'] ?? null;
            if (!$files || !is_array($files['name'])) {
                json_out(['ok' => false, 'error' => ['code' => 'no_files', 'message' => 'Файлы не выбраны']], 400);
            }

            $title = trim((string)($_POST['title'] ?? ''));
            $year = (int)($_POST['year'] ?? 0);
            if ($year < 1900 || $year > 2100) {
                $year = (int)date('Y');
            }

            $count = count($files['name']);
            $added = [];
            $errors = [];
            for ($i = 0; $i < $count; $i++) {
                $name = (string)$files['name'][$i];
                $fileTitle = $title;
                if ($count > 1 && $title !== '') {
                    $fileTitle = $title . ' ' . ($i + 1);
                }
                $res = Documents::store([
                    'name'      => $name,
                    'tmp_name'  => (string)$files['tmp_name'][$i],
                    'size'      => (int)$files['size'][$i],
                    'error'     => (int)$files['error'][$i],
                ], $fileTitle, $year);

                if (!empty($res['ok'])) {
                    $added[] = doc_payload($res['doc'] ?? []);
                } else {
                    $errors[] = $name . ': ' . ($res['error'] ?? 'ошибка загрузки');
                }
            }

            json_out(['ok' => true, 'data' => ['added' => $added, 'errors' => $errors]]);
            break;

        case 'doc_delete':
            if (!Auth::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => 'Доступно только администратору']], 403);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                json_out(['ok' => false, 'error' => ['code' => 'bad_request', 'message' => 'Нужен POST']], 405);
            }
            if (!Csrf::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'csrf', 'message' => 'Обновите страницу и попробуйте ещё раз']], 403);
            }
            $id = (int)($_POST['id'] ?? 0);
            $deleted = $id > 0 ? Documents::remove($id) : false;
            if (!$deleted) {
                json_out(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Документ не найден']], 404);
            }
            json_out(['ok' => true, 'data' => ['deleted' => $id]]);
            break;

        case 'doc_rename':
            if (!Auth::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => 'Доступно только администратору']], 403);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                json_out(['ok' => false, 'error' => ['code' => 'bad_request', 'message' => 'Нужен POST']], 405);
            }
            if (!Csrf::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'csrf', 'message' => 'Обновите страницу и попробуйте ещё раз']], 403);
            }

            $id = (int)($_POST['id'] ?? 0);
            $title = trim((string)preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? '')));
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => ['code' => 'bad_request', 'message' => 'Не указан документ']], 400);
            }
            if ($title === '') {
                json_out(['ok' => false, 'error' => ['code' => 'empty', 'message' => 'Название не может быть пустым']], 400);
            }
            if (mb_strlen($title) > 255) {
                $title = mb_substr($title, 0, 255);
            }

            $doc = Db::fetch('SELECT id FROM documents WHERE id = ?', [$id]);
            if (!$doc) {
                json_out(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Документ не найден']], 404);
            }

            Db::exec('UPDATE documents SET title = ? WHERE id = ?', [$title, $id]);
            $row = Db::fetch('SELECT id, title, year, file, original_name, size, mime, created_at FROM documents WHERE id = ?', [$id]);

            json_out(['ok' => true, 'data' => ['doc' => doc_payload($row ?? [])]]);
            break;

        case 'doc_file':
            $id = (int)($_GET['id'] ?? 0);
            $doc = Db::fetch('SELECT file, original_name, mime FROM documents WHERE id = ?', [$id]);
            if (!$doc) {
                json_out(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Документ не найден']], 404);
            }

            $file = basename((string)$doc['file']);
            $path = UPLOAD_ROOT . '/docs/' . $file;
            if ($file === '' || !is_file($path)) {
                json_out(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Файл отсутствует']], 404);
            }

            $name = (string)$doc['original_name'] !== '' ? (string)$doc['original_name'] : $file;
            $download = !empty($_GET['download']);

            header('Content-Type: ' . ($doc['mime'] ?: 'application/octet-stream'));
            header('Content-Length: ' . filesize($path));
            header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
            header('X-Content-Type-Options: nosniff');
            readfile($path);
            exit;

        case 'original':
            if (!Auth::check()) {
                json_out(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => 'Доступно только администратору']], 403);
            }

            $id = (int)($_GET['id'] ?? 0);
            $p = Db::fetch('SELECT original, original_name, mime, storage, s3_key FROM photos WHERE id = ?', [$id]);
            if (!$p) {
                json_out(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Файл не найден']], 404);
            }

            // Оригинал в S3 — отдаём временную подписанную ссылку
            if (($p['storage'] ?? '') === 's3' && !empty($p['s3_key'])) {
                try {
                    $s3 = new S3Client($GLOBALS['config']['storage']['s3'] ?? []);
                    $url = $s3->presignedUrl((string)$p['s3_key'], 600);
                    header('Location: ' . $url, true, 302);
                    exit;
                } catch (Throwable $e) {
                    error_log('api.php original S3: ' . $e->getMessage());
                    json_out(['ok' => false, 'error' => ['code' => 'server_error', 'message' => 'Не удалось получить ссылку на оригинал']], 500);
                }
            }

            if (empty($p['original'])) {
                json_out(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Файл не найден']], 404);
            }

            $path = UPLOAD_ROOT . '/photos/original/' . basename((string)$p['original']);
            if (!is_file($path)) {
                json_out(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Файл отсутствует']], 404);
            }

            $downloadName = $p['original_name'] !== '' ? $p['original_name'] : basename($path);

            header('Content-Type: ' . ($p['mime'] ?: 'application/octet-stream'));
            header('Content-Length: ' . filesize($path));
            header('Content-Disposition: attachment; filename="' . rawurlencode($downloadName) . '"');
            readfile($path);
            exit;

        default:
            json_out(['ok' => false, 'error' => ['code' => 'bad_request', 'message' => 'Неизвестное действие']], 400);
    }
} catch (Throwable $e) {
    error_log('api.php: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => ['code' => 'server_error', 'message' => 'Внутренняя ошибка сервера']], 500);
}
