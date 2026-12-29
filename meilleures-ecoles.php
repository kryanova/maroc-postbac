<?php
require __DIR__ . "/includes/bootstrap.php";

$schools = db()->query(
    "SELECT s.id,s.name,s.slug,s.city,s.duration,s.official_url,c.name AS category
     FROM schools s
     JOIN categories c ON c.id=s.category_id
     ORDER BY c.name,s.name"
)->fetchAll();
$groups = [];
foreach ($schools as $school) {
    $category = (string)$school["category"];
    if (count($groups[$category] ?? []) < 4) {
        $groups[$category][] = $school;
    }
}
$snapshot = bacguide_read_cache("schools");
$sourceUpdated = (string)($snapshot["data"]["generatedAt"] ?? "");
$pageTitle = tr("best.title");
$pageDescription = app_language() === "ar"
    ? "قارن مؤسسات التعليم العالي في المغرب حسب التخصص والمدينة وشروط القبول، مع روابط المصادر الرسمية."
    : "Comparez les écoles supérieures au Maroc selon les filières, la ville et les conditions d’admission, avec leurs sources officielles.";
require __DIR__ . "/includes/header.php";
?>

<section class="page-hero compact">
    <div class="container">
        <span class="eyebrow"><?= e(tr("nav.best_schools")) ?></span>
        <h1><?= e(tr("best.title")) ?></h1>
        <p><?= e(tr("best.intro")) ?></p>
    </div>
</section>

<section class="container feature-page">
    <section class="content-card">
        <h2><?= e(tr("best.method")) ?></h2>
        <p><?= e(tr("best.method_text")) ?></p>
        <a class="btn btn-primary" href="<?= e(APP_URL) ?>/ecoles"><?= e(tr("best.compare")) ?></a>
        <a class="btn btn-ghost" href="<?= e(APP_URL) ?>/seuils-admission-maroc"><?= e(tr("best.thresholds")) ?></a>
    </section>

    <?php if (!$groups): ?>
        <div class="empty-state"><p><?= e(tr("feature.no_data")) ?></p></div>
    <?php else: ?>
        <div class="feature-grid">
            <?php foreach ($groups as $category => $categorySchools): ?>
                <section class="feature-tile">
                    <span class="eyebrow"><?= e(tr("best.field")) ?></span>
                    <h2><?= e(localized_category($category)) ?></h2>
                    <ul class="feature-school-list">
                        <?php foreach ($categorySchools as $school): ?>
                            <li>
                                <a href="<?= e(APP_URL) ?>/ecoles/<?= rawurlencode(school_public_slug($school)) ?>">
                                    <?= e(localized_school_value($school, "name")) ?>
                                </a>
                                <span>
                                    <?= e(localized_school_value($school, "city")) ?>
                                    · <?= e(localized_school_value($school, "duration")) ?>
                                </span>
                                <?php if ($school["official_url"]): ?>
                                    <a class="text-link" href="<?= e($school["official_url"]) ?>" target="_blank" rel="noopener noreferrer">
                                        <?= e(tr("best.official")) ?> ↗
                                    </a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="content-card">
        <h2><?= app_language() === "ar" ? "أدلة التوجيه" : "Guides d’orientation" ?></h2>
        <ul class="feature-list">
            <li><a href="<?= e(APP_URL) ?>/orientation-apres-pc"><?= app_language() === "ar" ? "ماذا بعد بكالوريا العلوم الفيزيائية؟" : "Que faire après un bac PC ?" ?></a></li>
            <li><a href="<?= e(APP_URL) ?>/orientation-apres-svt"><?= app_language() === "ar" ? "ماذا بعد بكالوريا علوم الحياة والأرض؟" : "Que faire après un bac SVT ?" ?></a></li>
            <li><a href="<?= e(APP_URL) ?>/orientation-apres-eco"><?= app_language() === "ar" ? "ماذا بعد بكالوريا العلوم الاقتصادية؟" : "Que faire après un bac Éco ?" ?></a></li>
            <li><a href="<?= e(APP_URL) ?>/difference-ensa-fst"><?= app_language() === "ar" ? "ما الفرق بين ENSA وFST؟" : "Différence entre ENSA et FST" ?></a></li>
        </ul>
    </section>

    <p class="muted">
        <?= e(tr("feature.source_note")) ?>
        <?php if ($sourceUpdated !== ""): ?>
            <?= e(tr("feature.last_update")) ?> <?= e($sourceUpdated) ?>.
        <?php endif; ?>
    </p>
</section>

<?php require __DIR__ . "/includes/footer.php"; ?>
