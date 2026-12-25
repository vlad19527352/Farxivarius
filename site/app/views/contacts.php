<?php
/** @var string $siteTitle */
/** @var string $route */
/** @var string $pageTitle */

$contactEmail = trim((string)(setting('contact_email', '') ?? ''));
?>
<main class="contacts">
  <section class="contacts-hero">
    <div class="container">
      <h1>Контакты</h1>
      <?php if ($contactEmail !== ''): ?>
        <p class="contacts-lead">Почта для связи:</p>
        <a class="contacts-mail" href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a>
      <?php else: ?>
        <p class="contacts-lead">Почта для связи пока не указана.</p>
      <?php endif; ?>
    </div>
  </section>
</main>
