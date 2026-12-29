</main>
<footer class="site-footer">
    <div class="container footer-inner">
        <a class="brand brand-light" href="<?= e(APP_URL) ?>/">
            <img class="brand-logo brand-logo-light" src="<?= e(
                APP_URL,
            ) ?>/assets/images/maroc-postbac-footer-logo.png" alt="Maroc Post-Bac" width="220" height="124">
        </a>
        <p><?= e(tr("footer.mission")) ?></p>
        <section class="footer-partners" aria-labelledby="footer-partners-title">
            <h2 id="footer-partners-title"><?= e(tr("footer.partners")) ?></h2>
            <a href="https://bacguide.ma" target="_blank" rel="noopener noreferrer">BacGuide ↗</a>
        </section>
        <div class="footer-links">
            <a href="<?= e(APP_URL) ?>/ecoles"><?= e(tr("footer.directory")) ?></a>
            <a href="<?= e(APP_URL) ?>/contact"><?= e(tr("footer.contact")) ?></a>
        </div>
        <small>© <?= date(
            "Y",
        ) ?> Maroc Post-Bac · <?= e(tr("footer.independent")) ?></small>
    </div>
</footer>
<aside class="site-credit" aria-label="<?= e(tr("footer.credit")) ?>"><?= e(tr("footer.credit")) ?> <a href="http://kryachadam.rf.gd/" target="_blank" rel="noopener noreferrer">Adam Kryach</a></aside>
<script src="<?= e(APP_URL) ?>/assets/js/app.js?v=<?= filemtime(__DIR__ . "/../assets/js/app.js") ?>" defer></script>
</body>
</html>
