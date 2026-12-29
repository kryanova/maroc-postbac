<?php
require __DIR__ . "/includes/bootstrap.php";

$topic = (string) ($_GET["topic"] ?? "");
$year = bacguide_current_academic_year();
$isArabic = app_language() === "ar";
$branchTopics = [
    "bac-pc" => [
        "branch" => "Sciences Physiques",
        "label_fr" => "PC (Sciences Physiques)",
        "label_ar" => "العلوم الفيزيائية",
    ],
    "bac-svt" => [
        "branch" => "Sciences de la Vie et de la Terre",
        "label_fr" => "SVT (Sciences de la Vie et de la Terre)",
        "label_ar" => "علوم الحياة والأرض",
    ],
    "bac-eco" => [
        "branch" => "Sciences Économiques",
        "label_fr" => "Éco (Sciences Économiques)",
        "label_ar" => "العلوم الاقتصادية",
    ],
];
$isComparison = $topic === "ensa-vs-fst";
$isBranchGuide = isset($branchTopics[$topic]);

if (!$isComparison && !$isBranchGuide) {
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

$schools = [];
$events = [];
if ($isBranchGuide) {
    $branch = $branchTopics[$topic]["branch"];
    $statement = db()->prepare(
        "SELECT DISTINCT s.*,c.name category FROM schools s JOIN categories c ON c.id=s.category_id JOIN school_branches sb ON sb.school_id=s.id WHERE sb.branch=? ORDER BY s.name",
    );
    $statement->execute([$branch]);
    $schools = $statement->fetchAll();
    $topicLabel = $isArabic
        ? $branchTopics[$topic]["label_ar"]
        : $branchTopics[$topic]["label_fr"];
    $pageTitle = $isArabic
        ? "ماذا بعد البكالوريا " . $topicLabel . "؟ التخصصات والمؤسسات " . $year
        : "Que faire après un bac " . $topicLabel . " ? Écoles et filières au Maroc " . $year;
    $pageDescription = $isArabic
        ? "اكتشف المؤسسات المسجلة التي تقبل شعبة " . $topicLabel . "، وقارن التخصصات وشروط الولوج ومواعيد الترشيح للسنة " . $year . "."
        : "Découvrez les établissements recensés qui acceptent un bac " . $topicLabel . ", comparez leurs filières, conditions d’accès et dates de candidature pour " . $year . ".";
    $faq = [
        [
            "question" => $isArabic
                ? "ما المؤسسات التي تقبل شعبة " . $topicLabel . "؟"
                : "Quelles écoles recensées acceptent un bac " . $topicLabel . " ?",
            "answer" => $schools
                ? implode(
                    ", ",
                    array_map(
                        static fn(array $school): string => localized_school_value($school, "name"),
                        $schools,
                    ),
                )
                : ($isArabic
                    ? "لا توجد حالياً مؤسسات مسجلة لهذه الشعبة في قاعدة البيانات."
                    : "Aucun établissement correspondant à cette branche n’est actuellement recensé dans notre base."),
        ],
        [
            "question" => $isArabic
                ? "هل تضمن الشعبة القبول في هذه المؤسسات؟"
                : "La branche du bac garantit-elle l’admission ?",
            "answer" => $isArabic
                ? "لا. تختلف شروط الانتقاء والمباراة حسب المؤسسة والسنة؛ تحقق من شروط كل مؤسسة وإعلانها الرسمي."
                : "Non. Les critères de sélection et concours varient selon l’établissement et l’année ; vérifiez les conditions et l’avis officiel de chaque école.",
        ],
        [
            "question" => $isArabic
                ? "أين أتحقق من مواعيد التسجيل؟"
                : "Où vérifier les dates d’inscription ?",
            "answer" => $isArabic
                ? "راجع صفحة المؤسسة وموقعها الرسمي؛ لا تعرض المنصة موعداً غير منشور أو غير مؤكد."
                : "Consultez la fiche de l’établissement et son site officiel ; la plateforme n’invente ni ne confirme une date non publiée.",
        ],
    ];
} else {
    $statement = db()->prepare(
        "SELECT s.*,c.name category FROM schools s JOIN categories c ON c.id=s.category_id WHERE s.slug IN ('ensa','fst') OR s.name LIKE '%Sciences Appliquées%' OR s.name LIKE '%Faculté des Sciences et Techniques%' ORDER BY s.name,s.city",
    );
    $statement->execute();
    $schools = $statement->fetchAll();
    foreach ($schools as $school) {
        $events[(int) $school["id"]] = bacguide_school_calendar(
            (int) $school["id"],
        )["events"];
    }
    $schoolNames = $isArabic
        ? "ENSA وFST"
        : "ENSA et FST";
    $pageTitle = $isArabic
        ? "الفرق بين ENSA وFST: التكوين وشروط الولوج " . $year
        : "Différence entre ENSA et FST : filières et admission " . $year;
    $pageDescription = $isArabic
        ? "قارن مدارس ENSA وFST في المغرب حسب المدينة والتكوين وشروط الولوج والآفاق، مع الرجوع إلى البيانات المتاحة للسنة " . $year . "."
        : "Comparez ENSA et FST au Maroc selon la ville, les formations, les conditions d’accès et les dates disponibles pour " . $year . ".";
    $faq = [
        [
            "question" => $isArabic
                ? "ما الفرق بين " . $schoolNames . "؟"
                : "Quelle est la différence entre ENSA et FST ?",
            "answer" => $isArabic
                ? "قارن المدينة والتخصصات وشروط الولوج والمدد المنشورة في بطاقتي المؤسستين. تختلف التكوينات حسب المؤسسة والسنة."
                : "Comparez les villes, les filières, les conditions d’accès et les durées indiquées sur leurs fiches. Les formations diffèrent selon l’établissement et l’année.",
        ],
        [
            "question" => $isArabic
                ? "هل ENSA أفضل من FST؟"
                : "ENSA est-elle meilleure que la FST ?",
            "answer" => $isArabic
                ? "لا يوجد اختيار أفضل للجميع. قارن التكوين وشروط الولوج والمدينة والمشروع المهني، ثم تحقق من المصادر الرسمية."
                : "Il n’y a pas de meilleur choix universel. Comparez les formations, les conditions, la ville et votre projet, puis vérifiez les sources officielles.",
        ],
        [
            "question" => $isArabic
                ? "هل مواعيد المباراة متاحة للسنة " . $year . "؟"
                : "Les dates de concours sont-elles disponibles pour " . $year . " ?",
            "answer" => $isArabic
                ? "تعرض الصفحات فقط التواريخ المنشورة في البيانات المتاحة؛ تحقق من إعلان كل مؤسسة."
                : "Les pages ne présentent que les dates présentes dans les données disponibles ; confirmez-les dans l’avis officiel de chaque établissement.",
        ],
    ];
}

$pageCanonicalUrl = rtrim(APP_URL, "/") . "/" . (
    $isComparison
        ? "difference-ensa-fst"
        : "orientation-apres-" . substr($topic, 4)
);
$jsonData = [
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
foreach ($events as $schoolId => $schoolEvents) {
    $eventSchool = array_values(array_filter(
        $schools,
        static fn(array $school): bool => (int) $school["id"] === $schoolId,
    ))[0] ?? null;
    if (!$eventSchool) {
        continue;
    }
    foreach ($schoolEvents as $event) {
        $date = DateTimeImmutable::createFromFormat(
            "!Y-m-d",
            (string) $event["event_date"],
            $timezone,
        );
        if (!$date) {
            continue;
        }
        $jsonData[] = [
            "@context" => "https://schema.org",
            "@type" => "Event",
            "name" => $event["event_title"] . " — " . $eventSchool["name"] . " (" . $year . ")",
            "description" => $event["description"] ?: $event["event_title"],
            "startDate" => $date->format("Y-m-d\T00:00:00P"),
            "eventStatus" => $date >= $today
                ? "https://schema.org/EventScheduled"
                : "https://schema.org/EventCompleted",
            "url" => $pageCanonicalUrl,
            "organizer" => [
                "@type" => "Organization",
                "name" => $eventSchool["name"],
            ],
        ];
    }
}

require __DIR__ . "/includes/header.php";
?>
<script type="application/ld+json"><?= json_encode(
    $jsonData,
    JSON_UNESCAPED_SLASHES |
        JSON_UNESCAPED_UNICODE |
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT,
) ?></script>

<section class="page-hero compact">
    <div class="container">
        <span class="eyebrow"><?= $isArabic ? "التوجيه بعد البكالوريا" : "Orientation post-bac" ?> · <?= e($year) ?></span>
        <h1><?= e($pageTitle) ?></h1>
        <p><?= e($pageDescription) ?></p>
    </div>
</section>

<section class="container feature-page">
    <?php if ($isBranchGuide): ?>
        <section class="content-card">
            <h2><?= $isArabic
                ? "مؤسسات مسجلة تقبل " . $topicLabel
                : "Établissements recensés pour un bac " . $topicLabel ?></h2>
            <?php if (!$schools): ?>
                <p><?= e($faq[0]["answer"]) ?></p>
            <?php else: ?>
                <ul class="feature-school-list">
                    <?php foreach ($schools as $school): ?>
                        <li>
                            <a href="<?= e(APP_URL) ?>/ecoles/<?= rawurlencode(school_public_slug($school)) ?>">
                                <?= e(localized_school_value($school, "name")) ?>
                            </a>
                            <span>
                                <?= e(localized_school_value($school, "city")) ?>
                                · <?= e(localized_school_value($school, "duration")) ?>
                            </span>
                            <?php if ($school["admission_requirements"] !== ""): ?>
                                <p><?= e(localized_school_value($school, "admission_requirements")) ?></p>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="content-card">
            <h2><?= $isArabic ? "مقارنة المؤسسات" : "Comparaison des établissements" ?></h2>
            <?php foreach ($schools as $school): ?>
                <article>
                    <h3>
                        <a href="<?= e(APP_URL) ?>/ecoles/<?= rawurlencode(school_public_slug($school)) ?>">
                            <?= e(localized_school_value($school, "name")) ?>
                        </a>
                        · <?= e(localized_school_value($school, "city")) ?>
                    </h3>
                    <p><?= e(localized_school_value($school, "description")) ?></p>
                    <p>
                        <strong><?= $isArabic ? "المدة:" : "Durée :" ?></strong>
                        <?= e(localized_school_value($school, "duration")) ?>
                    </p>
                    <p>
                        <strong><?= $isArabic ? "شروط الولوج:" : "Conditions d’accès :" ?></strong>
                        <?= e(localized_school_value($school, "admission_requirements")) ?>
                    </p>
                    <?php if ($events[(int) $school["id"]] ?? []): ?>
                        <h4><?= $isArabic ? "التواريخ المنشورة" : "Dates publiées" ?></h4>
                        <ul>
                            <?php foreach ($events[(int) $school["id"]] as $event): ?>
                                <li>
                                    <?= e($event["event_title"]) ?> :
                                    <?= e(date("d/m/Y", strtotime($event["event_date"]))) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            <p class="muted"><?= e($isArabic
                ? "هذه مقارنة للمعلومات المنشورة وليست تصنيفاً. تحقق من موقع كل مؤسسة قبل الاختيار."
                : "Cette comparaison résume les informations publiées et ne constitue pas un classement. Vérifiez le site de chaque établissement avant de choisir.") ?></p>
        </section>
    <?php endif; ?>

    <section class="content-card">
        <h2><?= $isArabic ? "خطوات عملية" : "Comment choisir et préparer sa candidature ?" ?></h2>
        <ol>
            <li><?= e($isArabic
                ? "تحقق من شعبة البكالوريا المقبولة وشروط كل تخصص."
                : "Vérifiez la branche de bac acceptée et les conditions propres à chaque filière.") ?></li>
            <li><?= e($isArabic
                ? "قارن التكوين والمدينة والمدة والروابط الرسمية."
                : "Comparez les formations, la ville, la durée et les liens officiels.") ?></li>
            <li><?= e($isArabic
                ? "راجع مواعيد السنة " . $year . " في الإعلان الرسمي قبل الترشيح."
                : "Consultez l’avis officiel pour les dates " . $year . " avant de déposer votre candidature.") ?></li>
        </ol>
        <a class="btn btn-primary" href="<?= e(APP_URL) ?>/ecoles"><?= e(tr("best.compare")) ?></a>
    </section>

    <section class="content-card">
        <h2><?= $isArabic ? "أسئلة شائعة" : "Questions fréquentes" ?></h2>
        <?php foreach ($faq as $item): ?>
            <h3><?= e($item["question"]) ?></h3>
            <p><?= e($item["answer"]) ?></p>
        <?php endforeach; ?>
    </section>
</section>

<?php require __DIR__ . "/includes/footer.php"; ?>
