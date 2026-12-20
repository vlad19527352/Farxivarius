<?php
declare(strict_types=1);

$bootstrap = __DIR__ . '/../../app/bootstrap.php';
if (!is_file($bootstrap)) {
    $bootstrap = __DIR__ . '/../app/bootstrap.php'; // плоская раскладка на хостинге
}
require $bootstrap;
Auth::require();

$adminTitle = 'Фото';

$sections = Db::fetchAll('SELECT id, title FROM sections ORDER BY sort, id');
$photos = Db::fetchAll(
    "SELECT p.*, s.title AS section_title
     FROM photos p
     LEFT JOIN sections s ON s.id = p.section_id
     ORDER BY p.id DESC
     LIMIT 200"
);
$heroId = (int)(setting('hero_photo_id') ?? 0);
$flashes = flash_get();

require __DIR__ . '/_top.php';
?>

<?php foreach ($flashes as $f): ?>
  <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
<?php endforeach; ?>

<section class="panel">
  <h1>Загрузить фото</h1>

  <?php if (!$sections): ?>
    <p class="hint">Разделы не найдены. Импортируйте sql/seed.sql.</p>
  <?php else: ?>
    <form method="post" action="/admin/upload.php" enctype="multipart/form-data" class="upload-form">
      <?= Csrf::field() ?>

      <div class="form-row">
        <label>Раздел
          <select name="section_id">
            <?php foreach ($sections as $s): ?>
              <option value="<?= (int)$s['id'] ?>"><?= e($s['title']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Год (необязательно)
          <input type="number" name="year" min="1900" max="2100" placeholder="из EXIF">
        </label>
        <label>Подпись (необязательно)
          <input type="text" name="title" maxlength="255" placeholder="например, «Байкал, 2019»">
        </label>
      </div>

      <div class="form-row">
        <input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" required>
        <button type="submit" class="btn">Загрузить</button>
      </div>

      <p class="hint">Можно выбрать несколько файлов. Год берётся из EXIF, если не указан вручную. Дубликаты пропускаются.</p>
    </form>
  <?php endif; ?>
</section>

<section class="panel">
  <h1>Фото <span class="count"><?= count($photos) ?></span></h1>

  <?php if (!$photos): ?>
    <p class="hint">Пока нет фотографий. Загрузите первую.</p>
  <?php else: ?>
    <div class="photo-grid">
      <?php foreach ($photos as $p): ?>
        <article class="photo-card<?= (int)$p['id'] === $heroId ? ' is-hero' : '' ?>">
          <div class="photo-thumb">
            <?php if (!empty($p['thumb'])): ?>
              <img src="/uploads/photos/thumbs/<?= e($p['thumb']) ?>" alt="" loading="lazy">
            <?php endif; ?>
          </div>
          <div class="photo-body">
            <strong><?= e($p['title'] !== '' ? $p['title'] : 'Без подписи') ?></strong>
            <span><?= e($p['section_title'] ?? '—') ?> · <?= (int)$p['year'] ?> · <?= format_size((int)$p['size']) ?></span>
          </div>
          <div class="photo-actions">
            <a href="/admin/photo.php?id=<?= (int)$p['id'] ?>">Изменить</a>
            <?php if ((int)$p['id'] !== $heroId): ?>
              <form method="post" action="/admin/photo.php" class="inline-form">
                <?= Csrf::field() ?>
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <input type="hidden" name="action" value="hero">
                <button type="submit" class="link-btn">На обложку</button>
              </form>
            <?php else: ?>
              <span class="badge">Обложка</span>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/_bottom.php'; ?>
