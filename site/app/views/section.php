<?php
/** @var string $route */
/** @var string $pageTitle */
/** @var array $sections */

/**
 * Фото-раздел архива: галерея с фильтром по годам и лайтбоксом.
 * Фото подгружаются через api.php?action=photos (по 60 штук), показ — на medium.
 */
$section = null;
foreach ($sections as $sec) {
    if ((string)$sec['slug'] === $route) {
        $section = $sec;
        break;
    }
}

$sectionError = null;
$years = [];
$photoCount = 0;
$parent = null;
$children = [];

if ($section) {
    $photoCount = (int)$section['cnt'];

    if ((int)$section['parent_id'] > 0) {
        foreach ($sections as $sec) {
            if ((int)$sec['id'] === (int)$section['parent_id']) {
                $parent = $sec;
                break;
            }
        }
    }
    foreach ($sections as $sec) {
        if ((int)$sec['parent_id'] === (int)$section['id']) {
            $children[] = $sec;
        }
    }

    try {
        $years = Db::fetchAll(
            "SELECT year, COUNT(*) AS cnt
             FROM photos
             WHERE section_id = ? AND status = 'ready'
             GROUP BY year
             ORDER BY year DESC",
            [(int)$section['id']]
        );
    } catch (Throwable $e) {
        error_log('section.php: ' . $e->getMessage());
        $sectionError = 'Не удалось загрузить список фотографий.';
    }
}

$isAdmin = Auth::check();
$showGallery = $photoCount > 0 || $isAdmin || !$children;
?>
<main class="section-page" data-section="<?= e($section ? (string)$section['slug'] : '') ?>" data-admin="<?= $isAdmin ? '1' : '0' ?>">
  <section class="section-hero">
    <div class="container">
      <?php if ($parent): ?>
        <p class="section-kicker"><a href="/<?= e((string)$parent['slug']) ?>"><?= e((string)$parent['title']) ?></a></p>
      <?php else: ?>
        <p class="section-kicker">Раздел архива</p>
      <?php endif; ?>
      <h1><?= e($section ? (string)$section['title'] : ($routeTitles[$route] ?? '')) ?></h1>
      <p class="section-lead">Фотографии по годам — от новых к старым.</p>
    </div>
  </section>

  <section class="section-body">
    <div class="container">
      <?php if (!$section): ?>
        <div class="notice">Раздел не найден.</div>
      <?php elseif ($sectionError): ?>
        <div class="notice"><?= e($sectionError) ?></div>
      <?php else: ?>
        <?php if ($children): ?>
          <div class="section-subs">
            <?php foreach ($children as $child): ?>
              <a class="preview-card" href="/<?= e((string)$child['slug']) ?>">
                <div class="preview-thumb">
                  <?php if (!empty($child['cover']['thumb'])): ?>
                    <img src="/uploads/photos/thumbs/<?= e((string)$child['cover']['thumb']) ?>" alt="<?= e((string)$child['title']) ?>" loading="lazy" decoding="async" width="400" height="400">
                  <?php endif; ?>
                </div>
                <div class="preview-meta">
                  <h3><?= e((string)$child['title']) ?></h3>
                  <span><?= (int)$child['cnt'] ?> фото</span>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($showGallery): ?>
        <div class="section-bar">
          <div class="year-filter" role="group" aria-label="Фильтр по годам">
            <button type="button" class="year-btn is-active" data-year="0">Все <span><?= $photoCount ?></span></button>
            <?php foreach ($years as $y): ?>
              <button type="button" class="year-btn" data-year="<?= (int)$y['year'] ?>"><?= (int)$y['year'] ?> <span><?= (int)$y['cnt'] ?></span></button>
            <?php endforeach; ?>
          </div>
          <?php if ($isAdmin): ?>
            <form class="section-upload-form" id="photoUploadForm" autocomplete="off">
              <input type="hidden" name="csrf" value="<?= e(Csrf::token()) ?>">
              <input type="hidden" name="section" value="<?= e((string)$section['slug']) ?>">
              <div class="section-upload-fields">
                <label class="section-upload-field">
                  <span>Подпись</span>
                  <input type="text" name="title" id="photoUploadTitle" maxlength="255" placeholder="необязательно">
                </label>
                <label class="section-upload-field section-upload-field--year">
                  <span>Год</span>
                  <input type="number" name="year" id="photoUploadYear" min="1900" max="2100" placeholder="из EXIF">
                </label>
              </div>
              <label class="section-upload">
                <input type="file" name="photos[]" id="photoUploadInput" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" multiple>
                <span>Загрузить фото</span>
              </label>
            </form>
          <?php endif; ?>
        </div>

        <p class="section-upload-status" id="photoUploadStatus" role="status" hidden></p>

        <div class="photo-grid-public" id="photoGrid"></div>
        <p class="section-empty" id="photoEmpty" hidden>В этом разделе пока нет фотографий.</p>
        <div class="section-more">
          <button type="button" class="btn section-more-btn" id="photoMore" hidden>Показать ещё</button>
        </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </section>

  <div class="lightbox" id="lightbox" hidden aria-hidden="true" role="dialog" aria-modal="true" aria-label="Просмотр фотографии">
    <button type="button" class="lb-close" data-lb="close" aria-label="Закрыть">×</button>
    <button type="button" class="lb-nav lb-prev" data-lb="prev" aria-label="Предыдущее фото">←</button>
    <figure class="lb-stage">
      <img class="lb-image" id="lbImage" src="" alt="">
      <figcaption class="lb-caption">
        <span class="lb-title" id="lbTitle"></span>
        <span class="lb-count" id="lbCount"></span>
      </figcaption>
      <div class="lb-actions">
        <a class="lb-original" id="lbOriginal" href="#" hidden>Скачать оригинал</a>
      </div>
    </figure>
    <button type="button" class="lb-nav lb-next" data-lb="next" aria-label="Следующее фото">→</button>
  </div>
</main>
<script src="/assets/js/gallery.js?v=<?= e((string)@filemtime(PUBLIC_ROOT . '/assets/js/gallery.js')) ?>" defer></script>
