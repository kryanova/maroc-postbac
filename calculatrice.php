<?php
require __DIR__ . "/includes/bootstrap.php";

$pageTitle = tr("calc.title");
$pageDescription = app_language() === "ar"
    ? "آلة حاسبة علمية ورسومية للطلاب: الدوال والمصفوفات والإحصاء وتحويل الوحدات."
    : "Calculatrice scientifique et graphique pour les étudiants : fonctions, matrices, statistiques et conversions.";
require __DIR__ . "/includes/header.php";
?>

<script src="<?= e(APP_URL) ?>/assets/js/calculator-embed.js?v=<?= filemtime(__DIR__ . "/assets/js/calculator-embed.js") ?>"></script>
<section class="page-hero compact">
    <div class="container">
        <span class="eyebrow"><?= e(tr("nav.calculator")) ?></span>
        <h1><?= e(tr("calc.title")) ?></h1>
        <p><?= e(tr("calc.intro")) ?></p>
    </div>
</section>

<section class="container feature-page calculator-page">
    <div class="calculator-embed">
        <iframe
            id="scientific-calculator-frame"
            src="<?= e(APP_URL) ?>/assets/calculator/index.html"
            title="<?= e(tr("calc.title")) ?>"
            width="100%"
            height="1000"
            loading="eager"></iframe>
    </div>
    <p class="muted calculator-credit">
        <?= e(tr("calc.source_note")) ?>
        <a href="https://github.com/Develifture/scientific-calculator" target="_blank" rel="noopener noreferrer">
            Develifture / scientific-calculator (MIT)
        </a>
    </p>
</section>

<?php require __DIR__ . "/includes/footer.php"; ?>
