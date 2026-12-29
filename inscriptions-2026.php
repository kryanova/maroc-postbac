<?php
require __DIR__ . "/includes/bootstrap.php";

$snapshot = bacguide_read_cache("deadlines");
$deadlines = is_array($snapshot["data"]["deadlines"] ?? null)
    ? $snapshot["data"]["deadlines"]
    : [];
$sourceUpdated = (string)($snapshot["data"]["generatedAt"] ?? "");
$academicYear = bacguide_current_academic_year();
$pageTitle = tr("registration.title") . " " . $academicYear;
$pageDescription = app_language() === "ar"
    ? "تابع مواعيد التسجيل والترشيح للمؤسسات العليا في المغرب للسنة " . $academicYear . "، والوثائق المطلوبة وخطوات التقديم."
    : "Consultez les dates de concours et d’inscription post-bac au Maroc pour " . $academicYear . ", les étapes de candidature et les documents à préparer.";
$pageCanonicalUrl = rtrim(APP_URL, "/") . "/guide-inscription";
$today = new DateTimeImmutable("today", new DateTimeZone("Africa/Casablanca"));
$deadlineEvents = [];
foreach ($deadlines as $item) {
    if (!is_array($item)) {
        continue;
    }
    $dateValue = (string)($item["deadline"] ?? "");
    $date = DateTimeImmutable::createFromFormat(
        "!Y-m-d",
        $dateValue,
        new DateTimeZone("Africa/Casablanca"),
    );
    if (!$date || $date->format("Y-m-d") !== $dateValue) {
        continue;
    }
    $schoolName = (string)($item["name_fr"] ?? $item["name"] ?? $item["name_ar"] ?? "Établissement");
    $deadlineEvents[] = [
        "@context" => "https://schema.org",
        "@type" => "Event",
        "name" => "Date limite de candidature — " . $schoolName,
        "startDate" => $date->format("Y-m-d\T00:00:00P"),
        "eventStatus" => $date >= $today
            ? "https://schema.org/EventScheduled"
            : "https://schema.org/EventCompleted",
        "url" => $pageCanonicalUrl,
        "organizer" => [
            "@type" => "Organization",
            "name" => $schoolName,
        ],
    ];
}
$isArabic = app_language() === "ar";
$faq = [
    [
        "question" => $isArabic
            ? "أين أتحقق من مواعيد مباريات الولوج؟"
            : "Où vérifier les dates des concours d’accès ?",
        "answer" => $isArabic
            ? "تحقق دائماً من إعلان المؤسسة وموقعها الرسمي؛ المواعيد المعروضة هنا إرشادية."
            : "Vérifiez toujours l’avis de l’établissement et son site officiel ; les dates affichées ici sont indicatives.",
    ],
    [
        "question" => $isArabic
            ? "ما الوثائق التي يجب إعدادها للترشيح؟"
            : "Quels documents préparer pour une candidature ?",
        "answer" => $isArabic
            ? "تختلف الوثائق حسب المؤسسة والتخصص. اتبع قائمة الوثائق الواردة في إعلان الترشيح الرسمي."
            : "Les pièces varient selon l’établissement et la filière. Suivez la liste publiée dans l’avis officiel de candidature.",
    ],
];
$structuredData = [
    [
        "@context" => "https://schema.org",
        "@type" => "FAQPage",
        "mainEntity" => array_map(
            static fn(array $item): array => [
                "@type" => "Question",
                "name" => $item["question"],
                "acceptedAnswer" => [
                    "@type" => "Answer",
                    "text" => $item["answer"],
                ],
            ],
            $faq,
        ),
    ],
    ...$deadlineEvents,
];
require __DIR__ . "/includes/header.php";
?>

<script type="application/ld+json"><?= json_encode(
    $structuredData,
    JSON_UNESCAPED_SLASHES |
        JSON_UNESCAPED_UNICODE |
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT,
) ?></script>

<section class="page-hero compact">
    <div class="container">
        <span class="eyebrow"><?= e(tr("nav.registration")) ?> · <?= e($academicYear) ?></span>
        <h1><?= e(tr("registration.title")) ?></h1>
        <p><?= e(tr("registration.intro")) ?></p>
    </div>
</section>

<section class="container feature-page">
    <section class="content-card">
        <h2><?= e(tr("registration.live")) ?> · <?= e($academicYear) ?></h2>
        <?php if (!$deadlines): ?>
            <p><?= e(tr("registration.no_live")) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="feature-table">
                    <thead>
                        <tr>
                            <th><?= e(tr("threshold.school")) ?></th>
                            <th><?= e(tr("detail.deadline")) ?></th>
                            <th><?= e(tr("schools.city")) ?></th>
                            <th><?= e(tr("schools.apply_link")) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($deadlines as $item): ?>
                            <?php
                            if (!is_array($item)) {
                                continue;
                            }
                            $schoolName = app_language() === "ar"
                                ? (string)($item["name_ar"] ?? $item["name_fr"] ?? $item["name"] ?? "")
                                : (string)($item["name_fr"] ?? $item["name"] ?? $item["name_ar"] ?? "");
                            $url = (string)($item["registration_url"] ?? $item["official_url"] ?? $item["source_url"] ?? "");
                            ?>
                            <tr>
                                <td><?= e($schoolName) ?></td>
                                <td><?= e((string)($item["deadline"] ?? "—")) ?></td>
                                <td><?= e((string)($item[app_language() === "ar" ? "city" : "city_fr"] ?? $item["city"] ?? "—")) ?></td>
                                <td>
                                    <?php if ($url !== ""): ?>
                                        <a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer"><?= e(tr("schools.apply_link")) ?></a>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <div class="feature-grid">
        <section class="feature-tile">
            <h2><?= e(tr("registration.steps")) ?></h2>
            <ol>
                <li><?= e(tr("registration.step1")) ?></li>
                <li><?= e(tr("registration.step2")) ?></li>
                <li><?= e(tr("registration.step3")) ?></li>
                <li><?= e(tr("registration.step4")) ?></li>
            </ol>
        </section>
        <section class="feature-tile">
            <h2><?= e(tr("detail.accepted_bac")) ?></h2>
            <p><?= e(tr("registration.documents")) ?></p>
            <a class="btn btn-ghost" href="<?= e(APP_URL) ?>/ecoles"><?= e(tr("best.compare")) ?></a>
        </section>
    </div>

    <section class="content-card">
        <h2><?= $isArabic ? "أسئلة شائعة حول التسجيل" : "Questions fréquentes sur les inscriptions" ?></h2>
        <?php foreach ($faq as $item): ?>
            <h3><?= e($item["question"]) ?></h3>
            <p><?= e($item["answer"]) ?></p>
        <?php endforeach; ?>
    </section>

    <p class="muted">
        <?= e(tr("feature.source_note")) ?>
        <a href="https://bacguide.ma/api/deadlines.json" target="_blank" rel="noopener noreferrer"><?= e(tr("feature.source")) ?></a>
        <?php if ($sourceUpdated !== ""): ?>
            · <?= e(tr("feature.last_update")) ?> <?= e($sourceUpdated) ?>
        <?php endif; ?>
    </p>
</section>

<?php require __DIR__ . "/includes/footer.php"; ?>
