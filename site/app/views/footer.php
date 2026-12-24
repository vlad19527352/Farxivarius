<footer class="site-footer">
  <span>© <?= date('Y') ?> <?= e($siteTitle ?? site_setting('site_title')) ?></span>
  <a href="/admin/login.php">Вход для администратора</a>
</footer>
<script src="/assets/js/app.js?v=<?= e((string)@filemtime(PUBLIC_ROOT . '/assets/js/app.js')) ?>" defer></script>
</body>
</html>
