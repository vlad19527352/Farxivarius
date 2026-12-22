<?php
/** @var string $siteTitle */
/** @var string $route */
/** @var string $pageTitle */

$about = require __DIR__ . '/about-content.php';

/**
 * Слоты фотографий для разделов страницы.
 * null — подставить случайные фото из архива (по 4 на раздел).
 * Чтобы закрепить конкретные фото, укажите:
 *   'parents' => [12, 15, 18, 21]   — ID фото из БД
 *   'parents' => ['a.webp', 'b.webp'] — имена файлов
 *   'parents' => 12                 — одно фото на весь раздел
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

$resolvePhoto = static function ($item) use ($photosById): ?array {
    if (is_int($item) && $item > 0) {
        return $photosById[$item] ?? null;
    }
    if (is_string($item) && $item !== '') {
        $file = basename($item);
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $dir = $ext === 'webp' ? 'medium' : 'thumbs';
        return ['dir' => $dir, 'file' => $file];
    }
    return null;
};

$pickPhotos = static function ($slot, int $count = 4) use (&$pool, &$poolIndex, $resolvePhoto): array {
    if ($slot !== null) {
        $items = is_array($slot) ? $slot : [$slot];
        $out = [];
        foreach ($items as $item) {
            $photo = $resolvePhoto($item);
            if ($photo !== null) {
                $out[] = $photo;
            }
        }
        return $out;
    }
    if (!$pool) {
        return [];
    }
    // Берём следующие фото из перемешанного пула; если фото в архиве меньше,
    // чем нужно, пул повторяется — пустых мест не остаётся.
    $total = count($pool);
    $out = [];
    for ($i = 0; $i < $count; $i++) {
        $out[] = $pool[$poolIndex % $total];
        $poolIndex++;
    }
    return $out;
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
        <?php $photos = $pickPhotos($aboutPhotoSlots[$sec['id']] ?? null); ?>
        <article class="about-row<?= $i % 2 === 1 ? ' about-row--reverse' : '' ?>">
          <div class="about-text">
            <h2><?= e($sec['title']) ?></h2>
            <?php foreach ($sec['paragraphs'] as $paragraph): ?>
              <p><?= e($paragraph) ?></p>
            <?php endforeach; ?>
          </div>
          <figure class="about-photos<?= count($photos) === 1 ? ' about-photos--single' : '' ?>">
            <?php if ($photos): ?>
              <?php foreach ($photos as $photo): ?>
                <div class="about-photo">
                  <img src="/uploads/photos/<?= e($photo['dir']) ?>/<?= e($photo['file']) ?>" alt="<?= e($sec['title']) ?>" loading="lazy" decoding="async" width="1920" height="1920">
                </div>
              <?php endforeach; ?>
            <?php else: ?>
              <div class="about-photo about-photo-empty" aria-hidden="true"></div>
            <?php endif; ?>
          </figure>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
</main>
