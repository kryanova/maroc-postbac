<?php
$launchDate = new DateTimeImmutable("2027-01-02T00:00:00+01:00");
$moroccoNow = new DateTimeImmutable("now", new DateTimeZone("Africa/Casablanca"));

if ($moroccoNow < $launchDate) {
    header("Cache-Control: no-store");
    header("Location: coming-soon/index.html", true, 302);
    exit;
}

require __DIR__ . "/includes/bootstrap.php";

$featured = db()
    ->query(
        "SELECT s.id,s.name,s.slug,s.city,s.duration,s.application_status,s.image_path,c.name category
     FROM schools s
     JOIN categories c ON c.id=s.category_id
     ORDER BY FIELD(s.application_status,'open','upcoming','closed'),s.id
     LIMIT 3",
    )
    ->fetchAll();

$stats = db()
    ->query(
        'SELECT
        (SELECT COUNT(*) FROM schools) schools,
        (SELECT COUNT(*) FROM categories) categories',
    )
    ->fetch();

$pageTitle = tr("home.page_title");
$pageDescription = app_language() === "ar"
    ? "دليل التوجيه بعد البكالوريا في المغرب: قارن المدارس والتخصصات وشروط الولوج ومواعيد التسجيل للسنة " . bacguide_current_academic_year() . "."
    : "Guide d’orientation post-bac au Maroc : comparez les écoles, filières, conditions d’accès et dates d’inscription pour " . bacguide_current_academic_year() . ".";
require __DIR__ . "/includes/header.php";
?>

<section class="hero">
    <div class="container hero-content">
        <div class="hero-copy">
            <span class="eyebrow">
                <span class="live-dot"></span>
                <?= e(tr("home.eyebrow")) ?>
            </span>

            <h1><?= tr("home.title") ?></h1>
            <p><?= e(tr("home.intro")) ?></p>

            <form class="hero-search" action="<?= e(APP_URL) ?>/ecoles">
                <span>⌕</span>
                <input name="q" placeholder="<?= e(tr("home.search")) ?>">
                <button class="btn btn-primary" type="submit"><?= e(tr("home.explore")) ?></button>
            </form>

            <div class="hero-proof">
                <span><b><?= (int)$stats["schools"] ?>+</b> <?= e(tr("home.schools")) ?></span>
                <span><b><?= (int)$stats["categories"] ?></b> <?= e(tr("home.fields")) ?></span>
                <span><?= e(tr("home.free")) ?></span>
            </div>
        </div>

        <div class="hero-art">
            <div class="art-glow"></div>
            <div class="art-card art-card-main">
                <img
                    class="hero-banner-image"
                    src="<?= e(APP_URL) ?>/assets/images/maroc-postbac-hero-banner.png"
                    alt="<?= e(app_language() === "ar" ? "Maroc Post-Bac - مستقبلك يبدأ هنا" : "Maroc Post-Bac - Ton avenir commence ici") ?>"
                    width="1365"
                    height="768">
            </div>

            <div class="floating-tag tag-top"><?= e(tr("home.tag")) ?></div>
            <div class="floating-tag tag-bottom">
                <span class="tag-icon">✓</span>
                <span>
                    <b><?= e(tr("home.alerts")) ?></b>
                    <small><?= e(tr("home.alert_hint")) ?></small>
                </span>
            </div>
        </div>
    </div>
    <div class="hero-wave"></div>
</section>

<section class="container section-block" id="how">
    <div class="section-heading centered">
        <span class="eyebrow"><?= e(tr("home.how_eyebrow")) ?></span>
        <h2><?= e(tr("home.how_title")) ?></h2>
        <p><?= e(tr("home.how_intro")) ?></p>
    </div>

    <div class="steps-grid">
        <article>
            <span class="step-number">01</span>
            <div class="step-icon">⌕</div>
            <h3><?= e(tr("home.explore_title")) ?></h3>
            <p><?= e(tr("home.explore_text")) ?></p>
        </article>

        <article>
            <span class="step-number">02</span>
            <div class="step-icon">✧</div>
            <h3><?= e(tr("home.compare_title")) ?></h3>
            <p><?= e(tr("home.compare_text")) ?></p>
        </article>

        <article>
            <span class="step-number">03</span>
            <div class="step-icon">↗</div>
            <h3><?= e(tr("home.apply_title")) ?></h3>
            <p><?= e(tr("home.apply_text")) ?></p>
        </article>
    </div>
</section>

<section class="featured-section">
    <div class="container">
        <div class="section-heading">
            <div>
                <span class="eyebrow"><?= e(tr("home.discover")) ?></span>
                <h2><?= e(tr("home.featured_title")) ?></h2>
            </div>
            <a class="text-link" href="<?= e(APP_URL) ?>/ecoles">
                <?= e(tr("home.all_schools")) ?>
            </a>
        </div>

        <div class="school-grid">
            <?php foreach ($featured as $school): ?>
                <?php
                $statusLabel = match ($school["application_status"]) {
                    "open" => tr("schools.open_label"),
                    "closed" => tr("schools.closed_label"),
                    default => tr("schools.upcoming_label"),
                };
                ?>

                <article class="school-card">
                    <div class="school-card-top">
                        <?= school_logo($school) ?>
                        <span class="status status-<?= e(
                            $school["application_status"],
                        ) ?>">
                            <?= e($statusLabel) ?>
                        </span>
                    </div>

                    <p class="card-category">
                        <?= e(localized_category($school["category"])) ?> ·
                        <?= e(localized_school_value($school, "city")) ?>
                    </p>
                    <h3>
                        <a href="<?= e(
                            APP_URL,
                        ) ?>/ecoles/<?= rawurlencode(school_public_slug($school)) ?>">
                            <?= e(localized_school_value($school, "name")) ?>
                        </a>
                    </h3>
                    <div class="card-meta">
                        <span>◷ <?= e(localized_school_value($school, "duration")) ?></span>
                    </div>
                    <a class="text-link" href="<?= e(
                        APP_URL,
                    ) ?>/ecoles/<?= rawurlencode(school_public_slug($school)) ?>">
                        <?= e(tr("home.discover_school")) ?>
                    </a>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<div class="container featured-footer-link">
    <a class="btn btn-primary" href="<?= e(APP_URL) ?>/ecoles">
        <?= e(tr("home.see_schools")) ?>
    </a>
</div>

<section class="container cta-banner">
    <div>
        <span class="eyebrow"><?= e(tr("home.deadlines")) ?></span>
        <h2><?= tr("home.opportunity") ?></h2>
        <p><?= e(tr("home.account_hint")) ?></p>
    </div>
    <a class="btn btn-white" href="<?= e(APP_URL) ?>/register.php">
        <?= e(tr("home.create_space")) ?> <span>→</span>
    </a>
</section>

<?php require __DIR__ . "/includes/footer.php"; ?>
