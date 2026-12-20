<?php
declare(strict_types=1);

/**
 * Диагностика S3: проверка доступа к бакету и тестовая запись/удаление объекта.
 * Доступно только администратору. После проверки файл можно удалить.
 */

$bootstrap = __DIR__ . '/../../app/bootstrap.php';
if (!is_file($bootstrap)) {
    $bootstrap = __DIR__ . '/../app/bootstrap.php'; // плоская раскладка на хостинге
}
require $bootstrap;
Auth::require();

$result = null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::require();

    try {
        $cfg = $GLOBALS['config']['storage']['s3'] ?? [];
        $s3 = new S3Client($cfg);

        $code = $s3->headBucket();
        $testKey = '_diagnostics/test-' . date('Ymd-His') . '.txt';
        $s3->putString($testKey, 'photoarchive s3 test ' . date('c'), 'text/plain');
        $url = $s3->presignedUrl($testKey, 300);
        $s3->deleteObject($testKey);

        $result = [
            'head'  => $code,
            'bucket' => $cfg['bucket'] ?? '',
            'endpoint' => $cfg['endpoint'] ?? '',
            'region' => $cfg['region'] ?? '',
            'url'   => $url,
        ];
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Проверка S3 — <?= e(site_setting('site_title')) ?></title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="stylesheet" href="/admin/admin.css">
</head>
<body class="admin">
<header class="admin-header">
  <a class="admin-logo" href="/admin/"><?= e(site_setting('site_title')) ?> · админка</a>
  <nav class="admin-nav">
    <a href="/admin/">Фото</a>
    <a href="/admin/s3-check.php">S3</a>
    <a href="/admin/logout.php">Выйти</a>
  </nav>
</header>
<main class="admin-main">
  <section class="panel">
    <h1>Проверка S3</h1>

    <?php if ($error !== ''): ?>
      <div class="flash flash-error"><?= e($error) ?></div>
    <?php elseif ($result): ?>
      <div class="flash flash-success">
        Соединение с S3 работает: HEAD <?= (int)$result['head'] ?>.
        Бакет: <?= e($result['bucket']) ?> · <?= e($result['endpoint']) ?> · регион <?= e($result['region']) ?>.
        Тестовый объект записан и удалён.
      </div>
      <p class="hint">Тестовая ссылка (действует 5 минут, объект уже удалён):</p>
      <p class="hint" style="word-break:break-all"><?= e($result['url']) ?></p>
    <?php endif; ?>

    <form method="post" action="/admin/s3-check.php">
      <?= Csrf::field() ?>
      <button type="submit" class="btn">Проверить S3</button>
    </form>

    <p class="hint">
      Проверяются: доступ к бакету (HEAD), запись объекта (PUT), подписанная ссылка, удаление (DELETE).
      Файл можно удалить после проверки.
    </p>
  </section>
</main>
</body>
</html>
