<?php
/** @var string $siteTitle */
/** @var string $route */
/** @var string $pageTitle */

$about = require __DIR__ . '/about-content.php';

/**
 * Слоты фотографий для разделов страницы.
 * null — подставить случайное фото из архива.
 * Чтобы закрепить конкретное фото, укажите ID фото из БД: 'parents' => 123,
 * либо имя файла (medium или thumb): 'parents' => 'abc.webp'.
 */
$aboutPhotoSlots = [
    'parents'     => null,
    'ancestors'   => null,
    'childhood'   => null,
    'navy-school' => null,
    'service'     => null,
    'nineties'    => null,
    'business'    => null,
    'feron'       => null,
];

// Для страницы «Обо мне» фото показываются крупно, поэтому берём medium-версию
// (1920 px), а не 400-пиксельный эскиз — иначе картинка выглядит мыльной.
$photosById = [];
$pool = [];
try {
    $rows = Db::fetchAll(
        "SELECT id, thumb, medium FROM photos WHERE status = 'ready' AND (medium <> '' OR thumb <> '') ORDER BY id"
    );
    foreach ($rows as $row) {
        $file = $row['medium'] !== '' ? (string)$row['medium'] : (string)$row['thumb'];
        $dir = $row['medium'] !== '' ? 'medium' : 'thumbs';
        $photosById[(int)$row['id']] = ['dir' => $dir, 'file' => $file];
        $pool[] = ['dir' => $dir, 'file' => $file];
    }
} catch (Throwable $e) {
    error_log('about.php: ' . $e->getMessage());
}
shuffle($pool);
$poolIndex = 0;
$usedPhotos = [];

$pickPhoto = static function ($slot) use (&$pool, &$poolIndex, &$usedPhotos, $photosById): ?array {
    if (is_int($slot) && $slot > 0) {
        return $photosById[$slot] ?? null;
    }
    if (is_string($slot) && $slot !== '') {
        $file = basename($slot);
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $dir = $ext === 'webp' ? 'medium' : 'thumbs';
        return ['dir' => $dir, 'file' => $file];
    }
    if (!$pool) {
        return null;
    }
    // Сначала берём разные фото; если фото в архиве меньше, чем разделов,
    // после исчерпания пула начинаем заново — заглушки не остаются пустыми.
    $total = count($pool);
    for ($i = 0; $i < $total; $i++) {
        $candidate = $pool[$poolIndex % $total];
        $poolIndex++;
        $key = $candidate['dir'] . '/' . $candidate['file'];
        if (!isset($usedPhotos[$key])) {
            $usedPhotos[$key] = true;
            return $candidate;
        }
    }
    $candidate = $pool[$poolIndex % $total];
    $poolIndex++;
    return $candidate;
};
?>
<main class="about">
  <section class="about-hero">
    <div class="container">
      <h1><?= e($about['title']) ?></h1>
      <p class="about-lead"><?= e($about['lead']) ?></p>
    </div>
  </section>

  <section class="about-story">
    <div class="container">
      <?php foreach ($about['sections'] as $i => $sec): ?>
        <?php $photo = $pickPhoto($aboutPhotoSlots[$sec['id']] ?? null); ?>
        <article class="about-row<?= $i % 2 === 1 ? ' about-row--reverse' : '' ?>">
          <div class="about-text">
            <h2><?= e($sec['title']) ?></h2>
            <?php foreach ($sec['paragraphs'] as $paragraph): ?>
              <p><?= e($paragraph) ?></p>
            <?php endforeach; ?>
          </div>
          <figure class="about-photo">
            <?php if ($photo !== null): ?>
              <img src="/uploads/photos/<?= e($photo['dir']) ?>/<?= e($photo['file']) ?>" alt="<?= e($sec['title']) ?>" loading="lazy" decoding="async" width="1920" height="1920">
            <?php else: ?>
              <div class="about-photo-empty" aria-hidden="true"></div>
            <?php endif; ?>
          </figure>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
</main>
