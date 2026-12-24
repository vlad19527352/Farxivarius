<?php
/** @var string $siteTitle */
/** @var string $route */
/** @var string $pageTitle */

$about = require __DIR__ . '/about-content.php';

/**
 * Фото для страницы «Обо мне» берутся из папок-серий: public_html/images/about/<папка>/.
 * Ключ массива — id раздела из about-content.php, значение — имя папки с фото.
 * Если папки нет или в ней нет файлов, раздел показывается без фото.
 */
$aboutPhotoFolders = [
    'parents'     => '01-intro',
    'ancestors'   => '02-story',
    'childhood'   => '03-cameras',
    'navy-school' => '04-navy',
    'service'     => '05-service',
    'nineties'    => '06-nineties',
    'business'    => '07-business',
    'feron'       => '08-feron',
];

$aboutImagesRoot = PUBLIC_ROOT . '/images/about';

/**
 * Случайные фото из папки раздела: до $count файлов вперемешку.
 * Берутся только изображения (jpg, jpeg, png, webp, gif, bmp).
 *
 * @return string[] имена файлов
 */
$pickRandomPhotos = static function (string $folder, int $count = 4) use ($aboutImagesRoot): array {
    $dir = $aboutImagesRoot . '/' . $folder;
    if (!is_dir($dir)) {
        return [];
    }

    $files = [];
    foreach (scandir($dir) ?: [] as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'], true)) {
            continue;
        }
        $files[] = $file;
    }

    if (!$files) {
        return [];
    }

    shuffle($files);
    return array_slice($files, 0, $count);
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
        <?php
          $folder = $aboutPhotoFolders[$sec['id']] ?? '';
          $photos = $folder !== '' ? $pickRandomPhotos($folder) : [];
        ?>
        <article class="about-row<?= $i % 2 === 1 ? ' about-row--reverse' : '' ?>">
          <div class="about-text">
            <h2><?= e($sec['title']) ?></h2>
            <?php foreach ($sec['paragraphs'] as $paragraph): ?>
              <p><?= e($paragraph) ?></p>
            <?php endforeach; ?>
          </div>
          <?php if ($photos): ?>
            <div class="about-photos">
              <div class="about-photos-grid">
                <?php foreach ($photos as $photo): ?>
                  <div class="about-photo">
                    <img src="/images/about/<?= e($folder) ?>/<?= e($photo) ?>"
                         alt="<?= e($sec['title']) ?>"
                         loading="lazy" decoding="async">
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
</main>