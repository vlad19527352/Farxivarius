<?php
/** @var string $siteTitle */
/** @var string $route */
/** @var string $pageTitle */

$about = require __DIR__ . '/about-content.php';

/**
 * Слоты фотографий для разделов страницы.
 * null — подставить случайный чёрно-белый эскиз из архива.
 * Чтобы закрепить конкретное фото, укажите ID фото из БД: 'parents' => 123,
 * либо имя файла эскиза: 'parents' => 'abc.jpg'.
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

$thumbsById = [];
$pool = [];
try {
    $rows = Db::fetchAll(
        "SELECT id, thumb FROM photos WHERE status = 'ready' AND thumb <> '' ORDER BY id"
    );
    foreach ($rows as $row) {
        $thumbsById[(int)$row['id']] = (string)$row['thumb'];
        $pool[] = (string)$row['thumb'];
    }
} catch (Throwable $e) {
    error_log('about.php: ' . $e->getMessage());
}
shuffle($pool);
$poolIndex = 0;
$usedThumbs = [];

$pickThumb = static function ($slot) use (&$pool, &$poolIndex, &$usedThumbs, $thumbsById): ?string {
    if (is_int($slot) && $slot > 0) {
        return $thumbsById[$slot] ?? null;
    }
    if (is_string($slot) && $slot !== '') {
        return basename($slot);
    }
    if (!$pool) {
        return null;
    }
    // Сначала берём разные эскизы; если фото в архиве меньше, чем разделов,
    // после исчерпания пула начинаем заново — заглушки не остаются пустыми.
    $attempts = 0;
    $total = count($pool);
    while ($attempts < $total) {
        $candidate = $pool[$poolIndex % $total];
        $poolIndex++;
        $attempts++;
        if (!isset($usedThumbs[$candidate])) {
            $usedThumbs[$candidate] = true;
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
        <?php $thumb = $pickThumb($aboutPhotoSlots[$sec['id']] ?? null); ?>
        <article class="about-row<?= $i % 2 === 1 ? ' about-row--reverse' : '' ?>">
          <div class="about-text">
            <h2><?= e($sec['title']) ?></h2>
            <?php foreach ($sec['paragraphs'] as $paragraph): ?>
              <p><?= e($paragraph) ?></p>
            <?php endforeach; ?>
          </div>
          <figure class="about-photo">
            <?php if ($thumb !== null): ?>
              <img src="/uploads/photos/thumbs/<?= e($thumb) ?>" alt="<?= e($sec['title']) ?>" loading="lazy" decoding="async" width="400" height="400">
            <?php else: ?>
              <div class="about-photo-empty" aria-hidden="true"></div>
            <?php endif; ?>
          </figure>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
</main>
