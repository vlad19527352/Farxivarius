<?php
declare(strict_types=1);

$bootstrap = __DIR__ . '/../app/bootstrap.php';
if (!is_file($bootstrap)) {
    $bootstrap = __DIR__ . '/app/bootstrap.php'; // плоская раскладка на хостинге
}
require $bootstrap;

$route = $_GET['route'] ?? 'home';
$route = preg_replace('~[^a-z0-9-]~', '', (string)$route);
$route = trim((string)$route, '-');
if ($route === '') {
    $route = 'home';
}

$routeTitles = [
    'family'   => 'Семья',
    'kids'     => 'Дети',
    'travel'   => 'Путешествия',
    'friends'  => 'Друзья',
    'notes'    => 'Записки',
    'docs'     => 'Документы',
    'about'    => 'Обо мне',
    'contacts' => 'Контакты',
];

$siteTitle = site_setting('site_title');
$logo = site_setting('site_logo');
$heroTitle = site_setting('hero_title');
$heroSubtitle = site_setting('hero_subtitle');
$heroPosition = site_setting('hero_position');
$heroPhotoId = (int)(setting('hero_photo_id') ?? 0);

$heroPhoto = null;
$sections = [];
$sectionBySlug = [];
$topSections = [];
$dbError = null;

try {
    if ($heroPhotoId > 0) {
        $heroPhoto = Db::fetch(
            "SELECT id, title, medium, width, height, year FROM photos WHERE id = ? AND status = 'ready'",
            [$heroPhotoId]
        );
    }

    $sections = Db::fetchAll(
        "SELECT s.id, s.slug, s.title, s.parent_id,
                (SELECT COUNT(*) FROM photos p WHERE p.section_id = s.id AND p.status = 'ready') AS cnt
         FROM sections s
         WHERE s.visible = 1
         ORDER BY s.sort, s.id"
    );

    foreach ($sections as &$sec) {
        $sec['cover'] = Db::fetch(
            "SELECT thumb FROM photos WHERE section_id = ? AND status = 'ready' ORDER BY year DESC, id DESC LIMIT 1",
            [(int)$sec['id']]
        );
        $sectionBySlug[(string)$sec['slug']] = $sec;
        if ((int)$sec['parent_id'] === 0) {
            $topSections[] = $sec;
        }
    }
    unset($sec);

    // Для карточки родительского раздела на главной: суммарное число фото
    // и обложка из подраздела, если своих фото нет
    foreach ($topSections as &$top) {
        foreach ($sections as $sec) {
            if ((int)$sec['parent_id'] === (int)$top['id']) {
                $top['cnt'] = (int)$top['cnt'] + (int)$sec['cnt'];
                if (empty($top['cover']['thumb']) && !empty($sec['cover']['thumb'])) {
                    $top['cover'] = $sec['cover'];
                }
            }
        }
    }
    unset($top);
} catch (Throwable $e) {
    error_log('index.php: ' . $e->getMessage());
    $dbError = 'Сайт ещё не настроен: проверьте config/config.php и импортируйте sql/schema.sql и sql/seed.sql.';
}

if ($route !== 'home' && !isset($routeTitles[$route]) && !isset($sectionBySlug[$route])) {
    http_response_code(404);
    $route = 'notfound';
}

if ($route === 'home') {
    $pageTitle = $heroTitle . ' — ' . $siteTitle;
} elseif ($route === 'notfound') {
    $pageTitle = 'Страница не найдена — ' . $siteTitle;
} elseif (isset($sectionBySlug[$route])) {
    $pageTitle = $sectionBySlug[$route]['title'] . ' — ' . $siteTitle;
} else {
    $pageTitle = $routeTitles[$route] . ' — ' . $siteTitle;
}

require APP_ROOT . '/app/views/header.php';
?>

<?php if ($route === 'home'): ?>
  <section class="hero<?= $heroPhoto && !empty($heroPhoto['medium']) ? '' : ' hero--empty' ?>">
    <?php if ($heroPhoto && !empty($heroPhoto['medium'])): ?>
      <div class="hero-bg" style="background-image:url('/uploads/photos/medium/<?= e($heroPhoto['medium']) ?>');background-position:<?= e($heroPosition) ?>"></div>
    <?php endif; ?>
    <div class="hero-overlay"></div>
    <div class="hero-content">
      <h1><?= e($heroTitle) ?></h1>
      <p><?= e($heroSubtitle) ?></p>
      <div class="hero-actions">
        <a class="btn" href="/family">Открыть архив</a>
        <a class="link-arrow" href="/about">Обо мне <span aria-hidden="true">→</span></a>
      </div>
    </div>
  </section>

  <section class="preview">
    <div class="container">
      <?php if ($dbError): ?>
        <div class="notice"><?= e($dbError) ?></div>
      <?php else: ?>
        <div class="preview-head">
          <h2>Разделы архива</h2>
          <p>Фотографии по годам — от новых к старым.</p>
        </div>

        <?php if (!$topSections): ?>
          <p class="empty">Разделы пока не созданы. Импортируйте sql/seed.sql.</p>
        <?php else: ?>
          <div class="preview-grid">
            <?php foreach ($topSections as $sec): ?>
              <a class="preview-card" href="/<?= e($sec['slug']) ?>">
                <div class="preview-thumb">
                  <?php if (!empty($sec['cover']['thumb'])): ?>
                    <img src="/uploads/photos/thumbs/<?= e($sec['cover']['thumb']) ?>" alt="<?= e($sec['title']) ?>" loading="lazy" decoding="async" width="400" height="400">
                  <?php endif; ?>
                </div>
                <div class="preview-meta">
                  <h3><?= e($sec['title']) ?></h3>
                  <span><?= (int)$sec['cnt'] ?> фото</span>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </section>
<?php elseif ($route === 'notfound'): ?>
  <main class="stub">
    <div class="container">
      <p class="stub-kicker">Ошибка 404</p>
      <h1>Страница не найдена</h1>
      <p>Возможно, ссылка устарела. Вернитесь на <a href="/">главную</a>.</p>
    </div>
  </main>
<?php elseif ($route === 'about'): ?>
  <?php require APP_ROOT . '/app/views/about.php'; ?>
<?php elseif ($route === 'contacts'): ?>
  <?php require APP_ROOT . '/app/views/contacts.php'; ?>
<?php elseif ($route === 'notes' || $route === 'docs'): ?>
  <?php require APP_ROOT . '/app/views/notes.php'; ?>
<?php elseif (isset($sectionBySlug[$route])): ?>
  <?php require APP_ROOT . '/app/views/section.php'; ?>
<?php else: ?>
  <main class="stub">
    <div class="container">
      <p class="stub-kicker">Раздел архива</p>
      <h1><?= e($routeTitles[$route]) ?></h1>
      <p>Раздел появится на следующем этапе. Пока можно посмотреть <a href="/">главную</a>.</p>
    </div>
  </main>
<?php endif; ?>

<?php require APP_ROOT . '/app/views/footer.php'; ?>
