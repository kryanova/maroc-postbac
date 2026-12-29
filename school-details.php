<?php
require __DIR__ . "/includes/bootstrap.php";

$slug = trim((string) ($_GET["slug"] ?? ""));
$id = (int) ($_GET["id"] ?? 0);
$publicSlugs = array_flip(school_public_slug_map());

if ($slug !== "") {
    if (isset($publicSlugs[$slug])) {
        $statement = db()->prepare(
            "SELECT s.*,c.name category FROM schools s JOIN categories c ON c.id=s.category_id WHERE s.id=?",
        );
        $statement->execute([$publicSlugs[$slug]]);
    } else {
        $statement = db()->prepare(
            "SELECT s.*,c.name category FROM schools s JOIN categories c ON c.id=s.category_id WHERE s.slug=?",
        );
        $statement->execute([$slug]);
    }
} else {
    $statement = db()->prepare(
        "SELECT s.*,c.name category FROM schools s JOIN categories c ON c.id=s.category_id WHERE s.id=?",
    );
    $statement->execute([$id]);
}

$school = $statement->fetch();
if (!$school) {
    http_response_code(404);
    $pageTitle = tr("detail.not_found");
    require __DIR__ . "/includes/header.php";
    ?>
    <section class="container empty-state">
        <h1><?= e(tr("detail.not_found")) ?></h1>
        <a href="<?= e(APP_URL) ?>/ecoles"><?= e(tr("detail.back")) ?></a>
    </section>
    <?php
    require __DIR__ . "/includes/footer.php";
    exit();
}

$publicSlug = school_public_slug($school);
$publicUrl = APP_URL . "/ecoles/" . rawurlencode($publicSlug);
if ($slug === "" || $slug !== $publicSlug) {
    $languageQuery = in_array($_GET["lang"] ?? "", ["fr", "ar"], true)
        ? "?lang=" . $_GET["lang"]
        : "";
    header("Location: " . $publicUrl . $languageQuery, true, 301);
    exit();
}

$schoolId = (int) $school["id"];
$programStatement = db()->prepare(
    "SELECT name,details FROM programs WHERE school_id=? ORDER BY name",
);
$programStatement->execute([$schoolId]);
$programs = $programStatement->fetchAll();

$branchStatement = db()->prepare(
    "SELECT branch FROM school_branches WHERE school_id=? ORDER BY branch",
);
$branchStatement->execute([$schoolId]);
$acceptedBranches = $branchStatement->fetchAll(PDO::FETCH_COLUMN);

$calendar = bacguide_school_calendar($schoolId);
$admission = $calendar["status"];
$academicYear = (string) $calendar["academic_year"];
$events = $calendar["events"];
$historicalThresholds = [];
$thresholdSource = db()->prepare(
    "SELECT raw_record FROM school_external_sources WHERE provider='bacguide' AND school_id=? LIMIT 1",
);
try {
    $thresholdSource->execute([$schoolId]);
    $record = json_decode((string) $thresholdSource->fetchColumn(), true);
    if (is_array($record)) {
        foreach (($record["thresholds"] ?? []) as $threshold) {
            if (!is_array($threshold)) {
                continue;
            }
            $year = trim((string) ($threshold["year"] ?? ""));
            $value = trim((string) ($threshold["value"] ?? ""));
            if (
                preg_match('/^\d{4}(?:[-\/]\d{4})?$/D', $year) &&
                $value !== ""
            ) {
                $historicalThresholds[] = ["year" => $year, "value" => $value];
            }
        }
    }
} catch (PDOException) {
    $historicalThresholds = [];
}

$isArabic = app_language() === "ar";
$schoolName = localized_school_value($school, "name");
$schoolCity = localized_school_value($school, "city");
$schoolDescription = localized_school_value($school, "description");
$requirements = localized_school_value($school, "admission_requirements");
$requirements = trim($requirements) !== ""
    ? $requirements
    : ($isArabic
        ? "يرجى مراجعة إعلان المؤسسة وموقعها الرسمي لمعرفة شروط الولوج."
        : "Consultez l’avis de l’établissement et son site officiel pour connaître les conditions d’accès.");
$pageTitle = $isArabic
    ? $schoolName . " في " . $schoolCity . " — شروط ومواعيد الولوج " . $academicYear
    : "Inscription " . $schoolName . " " . $academicYear . " à " . $schoolCity . " : conditions et dates";
$descriptionText = trim($schoolDescription . " " . $requirements);
$pageDescription = $isArabic
    ? "معلومات الولوج إلى " . $schoolName . " في " . $schoolCity . " للسنة " . $academicYear . ": التخصصات والشروط والمواعيد الرسمية."
    : mb_strimwidth(
        "Inscription post-bac à " . $schoolName . " (" . $schoolCity . ") pour " . $academicYear . " : " . $descriptionText,
        0,
        160,
        "…",
    );
$pageCanonicalUrl = $publicUrl;

$faq = [
    [
        "question" => $isArabic
            ? "ما شروط الولوج إلى " . $schoolName . "؟"
            : "Quelles sont les conditions d’accès à " . $schoolName . " ?",
        "answer" => $requirements,
    ],
    [
        "question" => $isArabic
            ? "ما التخصصات المتاحة في " . $schoolName . "؟"
            : "Quelles filières sont proposées à " . $schoolName . " ?",
        "answer" => $programs
            ? implode("، ", array_column($programs, "name"))
            : ($isArabic
                ? "تختلف التخصصات حسب السنة. يرجى مراجعة إعلان المؤسسة وموقعها الرسمي."
                : "Les filières varient selon l’année. Consultez l’avis de candidature et le site officiel de l’établissement."),
    ],
    [
        "question" => $isArabic
            ? "متى تفتح الترشيحات أو مباراة " . $schoolName . "؟"
            : "Quand ouvrent les candidatures ou le concours de " . $schoolName . " ?",
        "answer" => $events
            ? implode(
                " · ",
                array_map(
                    static fn(array $event): string => (string) $event["event_title"] .
                        " : " .
                        date("d/m/Y", strtotime((string) $event["event_date"])),
                    $events,
                ),
            )
            : ($isArabic
                ? "لم تُنشر مواعيد مؤكدة للسنة " . $academicYear . ". تحقق من موقع المؤسسة الرسمي."
                : "Aucune date confirmée n’est publiée pour " . $academicYear . ". Vérifiez le site officiel de l’établissement."),
    ],
];

$structuredData = [
    [
        "@context" => "https://schema.org",
        "@type" => "EducationalOrganization",
        "name" => $schoolName,
        "description" => $schoolDescription,
        "url" => $school["official_url"] ?: $publicUrl,
        "address" => [
            "@type" => "PostalAddress",
            "addressLocality" => $schoolCity,
            "addressCountry" => "MA",
        ],
    ],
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
];

$timezone = new DateTimeZone("Africa/Casablanca");
$today = new DateTimeImmutable("today", $timezone);
foreach ($events as $event) {
    $eventDate = DateTimeImmutable::createFromFormat(
        "!Y-m-d",
        (string) $event["event_date"],
        $timezone,
    );
    if (!$eventDate) {
        continue;
    }
    $structuredData[] = [
        "@context" => "https://schema.org",
        "@type" => "Event",
        "name" => $event["event_title"] . " — " . $schoolName . " (" . $academicYear . ")",
        "description" => $event["description"] ?: $event["event_title"],
        "startDate" => $eventDate->format("Y-m-d\T00:00:00P"),
        "eventStatus" => $eventDate >= $today
            ? "https://schema.org/EventScheduled"
            : "https://schema.org/EventCompleted",
        "url" => $publicUrl,
        "organizer" => [
            "@type" => "Organization",
            "name" => $schoolName,
            "url" => $school["official_url"] ?: $publicUrl,
        ],
    ];
}

$favorite = false;
if (current_user()) {
    $favoriteStatement = db()->prepare(
        "SELECT 1 FROM favorite_schools WHERE user_id=? AND school_id=?",
    );
    $favoriteStatement->execute([current_user()["id"], $schoolId]);
    $favorite = (bool) $favoriteStatement->fetchColumn();
}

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

<section class="detail-hero">
    <div class="container">
        <a class="back-link" href="<?= e(APP_URL) ?>/ecoles"><?= e(tr("detail.back")) ?></a>
        <div class="detail-heading">
            <?= school_logo($school, "large") ?>
            <div>
                <span class="eyebrow"><?= e(localized_category($school["category"])) ?> · <?= e($schoolCity) ?></span>
                <h1><?= e($schoolName) ?></h1>
                <span class="status status-<?= $admission["status"] === "open"
                    ? "open"
                    : (in_array($admission["status"], ["upcoming", "pending"], true)
                        ? "upcoming"
                        : "closed") ?>"><?= e(localized_status_label($admission)) ?></span>
            </div>
        </div>
    </div>
</section>

<section class="container detail-layout">
    <div class="detail-main">
        <section class="content-card">
            <h2><?= $isArabic ? "نبذة عن المؤسسة" : "À propos de l’établissement" ?></h2>
            <p><?= nl2br(e($schoolDescription)) ?></p>
            <h3><?= $isArabic ? "التخصصات والتكوينات" : "Filières et formations" ?></h3>
            <?php if ($programs): ?>
                <ul class="feature-list">
                    <?php foreach ($programs as $program): ?>
                        <li>
                            <strong><?= e($program["name"]) ?></strong>
                            <?= $program["details"] ? ": " . e($program["details"]) : "" ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p><?= $isArabic
                    ? "تختلف التخصصات حسب السنة؛ يرجى مراجعة موقع المؤسسة الرسمي."
                    : "Les filières proposées peuvent varier selon l’année. Consultez le site officiel de l’établissement." ?></p>
            <?php endif; ?>
        </section>

        <section class="content-card">
            <h2><?= $isArabic ? "شروط الولوج" : "Conditions d’accès" ?></h2>
            <p><?= nl2br(e($requirements)) ?></p>
            <p>
                <strong><?= e(tr("detail.accepted_bac")) ?></strong>
                <?= $acceptedBranches
                    ? e(implode(", ", array_map("localized_branch", $acceptedBranches)))
                    : e(tr("detail.check_official")) ?>
            </p>
        </section>

        <section class="content-card">
            <h2><?= $isArabic ? "عتبات السنوات السابقة" : "Seuils des années précédentes" ?></h2>
            <?php if ($historicalThresholds): ?>
                <ul class="feature-list">
                    <?php foreach ($historicalThresholds as $threshold): ?>
                        <li><strong><?= e($threshold["year"]) ?></strong> : <?= e($threshold["value"]) ?></li>
                    <?php endforeach; ?>
                </ul>
                <p class="muted"><?= e($isArabic
                    ? "العتبات السابقة إرشادية ولا تضمن القبول."
                    : "Les seuils passés sont indicatifs et ne garantissent pas une admission.") ?></p>
            <?php else: ?>
                <p><?= e($isArabic
                    ? "لا تتوفر عتبات تاريخية موثقة لهذه المؤسسة في قاعدة البيانات."
                    : "Aucun seuil historique vérifié n’est disponible pour cet établissement dans notre base.") ?></p>
            <?php endif; ?>
        </section>

        <section class="content-card">
            <h2><?= $isArabic ? "التواريخ الرئيسية" : "Dates clés" ?> · <?= e($academicYear) ?></h2>
            <?php if ($events): ?>
                <ol class="admission-timeline">
                    <?php foreach ($events as $event): ?>
                        <li>
                            <strong><?= e($event["event_title"]) ?></strong>
                            <span>
                                <?= e(date("d/m/Y", strtotime($event["event_date"]))) ?>
                                · <?= e(bacguide_timeline_status($event["event_date"])) ?>
                            </span>
                            <?php if ($event["description"]): ?>
                                <p><?= e($event["description"]) ?></p>
                            <?php endif; ?>
                            <?php if ($event["source_url"]): ?>
                                <a href="<?= e($event["source_url"]) ?>" target="_blank" rel="noopener noreferrer">
                                    <?= e(tr("detail.official_source")) ?>
                                </a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php elseif ($admission["status"] === "pending"): ?>
                <p><?= e(tr("detail.pending", ["year" => $academicYear])) ?></p>
            <?php else: ?>
                <p><?= e(tr("detail.no_date", ["year" => $academicYear])) ?></p>
            <?php endif; ?>
            <p class="muted"><?= e(tr("detail.unverified_note")) ?></p>
        </section>

        <section class="content-card">
            <h2><?= $isArabic ? "الوثائق المطلوبة" : "Documents à fournir" ?></h2>
            <p><?= e($isArabic
                ? "تحدد المؤسسة الوثائق المطلوبة في إعلان الترشيح السنوي. تحقق من القائمة الرسمية قبل إرسال ملفك."
                : "La liste des pièces à fournir est fixée par l’avis de candidature annuel. Vérifiez la liste officielle avant de déposer votre dossier.") ?></p>
        </section>

        <section class="content-card">
            <h2><?= $isArabic ? "الآفاق المهنية" : "Débouchés" ?></h2>
            <p><?= e($isArabic
                ? "تختلف الآفاق المهنية حسب التخصص والدبلوم المحصل عليه. راجع وصف التكوينات وموقع المؤسسة للحصول على معلومات دقيقة."
                : "Les débouchés dépendent de la filière et du diplôme obtenu. Consultez les descriptions des formations et le site officiel pour des informations précises.") ?></p>
        </section>

        <section class="content-card">
            <h2><?= $isArabic ? "أسئلة شائعة" : "Questions fréquentes" ?></h2>
            <?php foreach ($faq as $item): ?>
                <h3><?= e($item["question"]) ?></h3>
                <p><?= e($item["answer"]) ?></p>
            <?php endforeach; ?>
        </section>
    </div>

    <aside class="content-card apply-card">
        <h2><?= e(tr("detail.practical")) ?></h2>
        <div class="info-row">
            <span><?= e(tr("detail.duration")) ?></span>
            <strong><?= e(localized_school_value($school, "duration")) ?></strong>
        </div>
        <div class="info-row">
            <span><?= e(tr("detail.academic_year")) ?></span>
            <strong><?= e($academicYear) ?></strong>
        </div>
        <div class="info-row">
            <span><?= e(tr("detail.opening")) ?></span>
            <strong><?= $admission["opening"]
                ? e(date("d/m/Y", strtotime($admission["opening"])))
                : e(tr("schools.date_unknown")) ?></strong>
        </div>
        <div class="info-row">
            <span><?= e(tr("detail.deadline")) ?></span>
            <strong><?= $admission["deadline"]
                ? e(date("d/m/Y", strtotime($admission["deadline"])))
                : e(tr("schools.date_unknown")) ?></strong>
        </div>
        <?php if ($admission["days_remaining"] !== null): ?>
            <div class="info-row">
                <span><?= e(tr("detail.deadline")) ?></span>
                <strong><?= $admission["days_remaining"] >= 0
                    ? e(tr("detail.deadline_countdown", ["days" => (int) $admission["days_remaining"]]))
                    : e(tr("detail.closed")) ?></strong>
            </div>
        <?php endif; ?>
        <?php if ($school["registration_url"]): ?>
            <a class="btn btn-primary btn-block" target="_blank" rel="noopener noreferrer" href="<?= e($school["registration_url"]) ?>">
                <?= e(tr("detail.apply")) ?>
            </a>
        <?php endif; ?>
        <?php if ($school["official_url"]): ?>
            <a class="btn btn-ghost btn-block" target="_blank" rel="noopener noreferrer" href="<?= e($school["official_url"]) ?>">
                <?= e(tr("detail.official")) ?>
            </a>
        <?php endif; ?>
        <hr>
        <?php if (current_user()): ?>
            <form method="post" action="<?= e(APP_URL) ?>/student/action.php">
                <?= csrf_field() ?>
                <input type="hidden" name="school_id" value="<?= $schoolId ?>">
                <input type="hidden" name="action" value="favorite">
                <button class="btn btn-ghost btn-block">
                    <?= e($favorite ? tr("detail.favorite_remove") : tr("detail.favorite_add")) ?>
                </button>
            </form>
        <?php else: ?>
            <a class="btn btn-ghost btn-block" href="<?= e(APP_URL) ?>/login.php">
                <?= e(tr("detail.login_favorite")) ?>
            </a>
        <?php endif; ?>
    </aside>
</section>

<?php require __DIR__ . "/includes/footer.php"; ?>
