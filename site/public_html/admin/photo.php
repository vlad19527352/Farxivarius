<?php
declare(strict_types=1);

$bootstrap = __DIR__ . '/../../app/bootstrap.php';
if (!is_file($bootstrap)) {
    $bootstrap = __DIR__ . '/../app/bootstrap.php'; // плоская раскладка на хостинге
}
require $bootstrap;
Auth::require();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$photo = Db::fetch('SELECT * FROM photos WHERE id = ?', [$id]);
if (!$photo) {
    flash('error', 'Фото не найдено.');
    redirect('/admin/');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::require();

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $title = trim((string)($_POST['title'] ?? ''));
        if (mb_strlen($title) > 255) {
            $title = mb_substr($title, 0, 255);
        }

        $sectionId = (int)($_POST['section_id'] ?? 0);
        if (!Db::fetch('SELECT id FROM sections WHERE id = ?', [$sectionId])) {
            $sectionId = (int)$photo['section_id'];
        }

        $year = (int)($_POST['year'] ?? 0);
        if ($year < 1900 || $year > 2100) {
            $year = (int)$photo['year'];
        }

        $sort = (int)($_POST['sort'] ?? 0);

        Db::exec(
            'UPDATE photos SET title = ?, section_id = ?, year = ?, sort = ? WHERE id = ?',
            [$title, $sectionId, $year, $sort, $id]
        );

        flash('success', 'Сохранено.');
        redirect('/admin/photo.php?id=' . $id);
    }

    if ($action === 'hero') {
        setting_set('hero_photo_id', (string)$id);
        flash('success', 'Фото назначено обложкой главной.');
        redirect('/admin/');
    }

    if ($action === 'delete') {
        $paths = [
            UPLOAD_ROOT . '/photos/thumbs/' . basename((string)$photo['thumb']),
            UPLOAD_ROOT . '/photos/medium/' . basename((string)$photo['medium']),
            UPLOAD_ROOT . '/photos/original/' . basename((string)$photo['original']),
        ];
        foreach ($paths as $path) {
            if ($path !== '' && is_file($path)) {
                @unlink($path);
            }
        }

        // Оригинал в S3 — удаляем объект из бакета
        $s3Warning = '';
        if (($photo['storage'] ?? '') === 's3' && !empty($photo['s3_key'])) {
            try {
                $s3 = new S3Client($GLOBALS['config']['storage']['s3'] ?? []);
                $s3->deleteObject((string)$photo['s3_key']);
            } catch (Throwable $e) {
                error_log('S3 delete: ' . $e->getMessage());
                $s3Warning = ' (оригинал в S3 удалить не удалось: ' . $e->getMessage() . ')';
            }
        }

        Db::exec('DELETE FROM photos WHERE id = ?', [$id]);

        if ((int)(setting('hero_photo_id') ?? 0) === $id) {
            setting_set('hero_photo_id', '');
        }

        flash('success', 'Фото удалено.' . $s3Warning);
        redirect('/admin/');
    }

    redirect('/admin/photo.php?id=' . $id);
}

$sections = Db::fetchAll('SELECT id, title FROM sections ORDER BY sort, id');
$heroId = (int)(setting('hero_photo_id') ?? 0);
$flashes = flash_get();
$adminTitle = 'Фото #' . $id;

require __DIR__ . '/_top.php';
?>

<?php foreach ($flashes as $f): ?>
  <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
<?php endforeach; ?>

<section class="panel">
  <h1>Фото #<?= (int)$photo['id'] ?></h1>

  <div class="edit-layout">
    <div class="edit-preview">
      <?php if (!empty($photo['medium'])): ?>
        <img src="/uploads/photos/medium/<?= e($photo['medium']) ?>" alt="">
      <?php endif; ?>
      <p>
        Оригинал: <?= e($photo['original_name']) ?> ·
        <?= format_size((int)$photo['size']) ?> ·
        <?= (int)$photo['width'] ?>×<?= (int)$photo['height'] ?> ·
        <?= e($photo['mime']) ?>
      </p>
      <p>
        Хранилище: <?= ($photo['storage'] ?? '') === 's3' ? 'S3' : 'локально' ?>
        <?php if (($photo['storage'] ?? '') === 's3' && !empty($photo['s3_key'])): ?>
          · <?= e($photo['s3_key']) ?>
        <?php endif; ?>
      </p>
      <p><a href="/api.php?action=original&id=<?= (int)$photo['id'] ?>">Скачать оригинал</a></p>
    </div>

    <div class="edit-form">
      <form method="post" action="/admin/photo.php">
        <?= Csrf::field() ?>
        <input type="hidden" name="id" value="<?= (int)$photo['id'] ?>">
        <input type="hidden" name="action" value="save">

        <label>Подпись
          <input type="text" name="title" maxlength="255" value="<?= e($photo['title']) ?>">
        </label>

        <label>Раздел
          <select name="section_id">
            <?php foreach ($sections as $s): ?>
              <option value="<?= (int)$s['id'] ?>"<?= (int)$s['id'] === (int)$photo['section_id'] ? ' selected' : '' ?>><?= e($s['title']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <label>Год
          <input type="number" name="year" min="1900" max="2100" value="<?= (int)$photo['year'] ?>">
        </label>

        <label>Сортировка
          <input type="number" name="sort" value="<?= (int)$photo['sort'] ?>">
        </label>

        <button type="submit" class="btn">Сохранить</button>
      </form>

      <?php if ((int)$photo['id'] !== $heroId): ?>
        <form method="post" action="/admin/photo.php" class="mt">
          <?= Csrf::field() ?>
          <input type="hidden" name="id" value="<?= (int)$photo['id'] ?>">
          <input type="hidden" name="action" value="hero">
          <button type="submit" class="btn btn-secondary">Сделать обложкой главной</button>
        </form>
      <?php else: ?>
        <p class="badge mt">Это фото — обложка главной</p>
      <?php endif; ?>

      <form method="post" action="/admin/photo.php" class="mt" onsubmit="return confirm('Удалить фото и все его версии?');">
        <?= Csrf::field() ?>
        <input type="hidden" name="id" value="<?= (int)$photo['id'] ?>">
        <input type="hidden" name="action" value="delete">
        <button type="submit" class="btn btn-danger">Удалить фото</button>
      </form>
    </div>
  </div>
</section>

<?php require __DIR__ . '/_bottom.php'; ?>
