<?php
require __DIR__ . "/includes/bootstrap.php";
$where = ["1=1"];
$params = [];
foreach (
    [
        "city" => "s.city",
        "category" => "c.slug",
        "branch" => "sb.branch",
        "duration" => "s.duration",
    ]
    as $key => $column
) {
    $value = trim((string) ($_GET[$key] ?? ""));
    if ($value !== "") {
        $where[] = "$column = ?";
        $params[] = $value;
    }
}
$q = trim((string) ($_GET["q"] ?? ""));
if ($q !== "") {
    $where[] = "(s.name LIKE ? OR s.description LIKE ? OR p.name LIKE ?)";
    array_push($params, "%" . $q . "%", "%" . $q . "%", "%" . $q . "%");
}
$sql =
    'SELECT s.*,c.name category,GROUP_CONCAT(DISTINCT p.name SEPARATOR " · ") programs,GROUP_CONCAT(DISTINCT sb.branch SEPARATOR ", ") branches FROM schools s JOIN categories c ON c.id=s.category_id LEFT JOIN programs p ON p.school_id=s.id LEFT JOIN school_branches sb ON sb.school_id=s.id WHERE ' .
    implode(" AND ", $where) .
    ' GROUP BY s.id ORDER BY FIELD(s.application_status,"open","upcoming","closed"),s.application_deadline IS NULL,s.application_deadline,s.name';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$schools = $stmt->fetchAll();
$schoolCalendar = bacguide_public_school_data($schools);
foreach ($schools as &$school) {
    $calendar = $schoolCalendar[(int) $school["id"]] ?? [
        "events" => [],
        "status" => bacguide_status([]),
        "academic_year" => bacguide_current_academic_year(),
    ];
    $school["admission_events"] = $calendar["events"];
    $school["admission_display"] = $calendar["status"];
    $school["academic_year"] = $calendar["academic_year"];
}
unset($school);
$filterStatus = (string) ($_GET["status"] ?? "");
if ($filterStatus !== "") {
    $schools = array_values(
        array_filter($schools, static function (array $school) use (
            $filterStatus,
        ): bool {
            $status = $school["admission_display"]["status"];
            return $filterStatus === "open"
                ? $status === "open"
                : ($filterStatus === "closed"
                    ? $status === "closed"
                    : in_array($status, ["upcoming", "pending"], true));
        }),
    );
}
$cities = db()
    ->query("SELECT DISTINCT city FROM schools ORDER BY city")
    ->fetchAll(PDO::FETCH_COLUMN);
$durations = db()
    ->query("SELECT DISTINCT duration FROM schools ORDER BY duration")
    ->fetchAll(PDO::FETCH_COLUMN);
$pageTitle = tr("schools.title");
$pageDescription = app_language() === "ar"
    ? "دليل المؤسسات العليا بعد البكالوريا في المغرب، مع التخصصات والمدن وشروط الولوج ومواعيد الترشيح."
    : "Annuaire des écoles supérieures au Maroc : formations, villes, conditions d’accès et dates de candidature actualisées.";
require __DIR__ . "/includes/header.php";
?>
<section class="page-hero compact"><div class="container"><span class="eyebrow"><?= e(tr("schools.eyebrow")) ?></span><h1><?= e(tr("schools.title")) ?></h1><p><?= e(tr("schools.intro")) ?></p></div></section>
<section class="container directory-layout">
<aside class="filter-panel"><h2><?= e(tr("schools.filters")) ?></h2><form method="get" class="stack-form">
<input type="hidden" name="lang" value="<?= e(app_language()) ?>">
<label><?= e(tr("schools.search")) ?><input name="q" placeholder="<?= e(
    app_language() === "ar" ? "ابحث عن مؤسسة أو تكوين…" : "École, formation…",
) ?>" value="<?= e(
    $q,
) ?>"></label>
<label><?= e(tr("schools.city")) ?><select name="city"><option value=""><?= e(tr("schools.all_cities")) ?></option><?php foreach (
    $cities
    as $city
): ?><option <?= ($_GET["city"] ?? "") === $city ? "selected" : "" ?>><?= e(
    $city,
) ?></option><?php endforeach; ?></select></label>
<label><?= e(tr("schools.category")) ?><select name="category"><option value=""><?= e(tr("schools.all_categories")) ?></option><?php foreach (
    categories()
    as $c
): ?><option value="<?= e($c["slug"]) ?>" <?= ($_GET["category"] ?? "") ===
$c["slug"]
    ? "selected"
    : "" ?>><?= e(localized_category($c["name"])) ?></option><?php endforeach; ?></select></label>
<label><?= e(tr("schools.branch")) ?><select name="branch"><option value=""><?= e(tr("schools.all_branches")) ?></option><?php foreach (
    branches()
    as $b
): ?><option value="<?= e($b) ?>" <?= ($_GET["branch"] ?? "") === $b
    ? "selected"
    : "" ?>><?= e(localized_branch($b)) ?></option><?php endforeach; ?></select></label>
<label><?= e(tr("schools.duration")) ?><select name="duration"><option value=""><?= e(tr("schools.all_durations")) ?></option><?php foreach (
    $durations
    as $duration
): ?><option <?= ($_GET["duration"] ?? "") === $duration
    ? "selected"
    : "" ?>><?= e($duration) ?></option><?php endforeach; ?></select></label>
<label><?= e(tr("schools.status")) ?><select name="status"><option value=""><?= e(tr("schools.all_statuses")) ?></option><option value="open" <?= ($_GET[
    "status"
] ??
    "") ===
"open"
    ? "selected"
    : "" ?>><?= e(tr("schools.open")) ?></option><option value="upcoming" <?= ($_GET["status"] ??
    "") ===
"upcoming"
    ? "selected"
    : "" ?>><?= e(tr("schools.upcoming")) ?></option><option value="closed" <?= ($_GET["status"] ??
    "") ===
"closed"
    ? "selected"
    : "" ?>><?= e(tr("schools.closed_filter")) ?></option></select></label>
<button class="btn btn-primary"><?= e(tr("schools.apply_filters")) ?></button><a class="btn btn-ghost" href="<?= e(
    APP_URL,
) ?>/ecoles?lang=<?= e(app_language()) ?>"><?= e(tr("schools.reset")) ?></a></form></aside>
<div><div class="results-head"><strong><?= count(
    $schools,
) ?> <?= e(tr("schools.results")) ?></strong><span><?= e(tr("schools.calendar")) ?> <?= e(
     bacguide_current_academic_year(),
 ) ?> · <?= e(tr("schools.confirm_info")) ?></span></div>
<?php if (
    !$schools
): ?><div class="empty-state"><h3><?= e(tr("schools.empty_title")) ?></h3><p><?= e(tr("schools.empty_text")) ?></p></div><?php endif; ?>
<div class="school-grid"><?php foreach ($schools as $school):

    $display = $school["admission_display"];
    $legacyStatus =
        $display["status"] === "open"
            ? "open"
            : (in_array(
                $display["status"],
                ["upcoming", "pending", "unknown"],
                true,
            )
                ? "upcoming"
                : "closed");
    ?>
<article class="school-card"><div class="school-card-top"><?= school_logo(
    $school,
) ?><span class="status status-<?= e($legacyStatus) ?>"><?= e(
    localized_status_label($display),
) ?></span></div>
<p class="card-category"><?= e(localized_category($school["category"])) ?> · <?= e(
     localized_school_value($school, "city"),
 ) ?> · <?= e(localized_institution_type($school["institution_type"] ?? "unspecified")) ?></p>
<h2><a href="<?= e(APP_URL) ?>/ecoles/<?= rawurlencode(school_public_slug($school)) ?>"><?= e(localized_school_value($school, "name")) ?></a></h2><p><?= e(
    mb_strimwidth(localized_school_value($school, "description"), 0, 145, "…"),
) ?></p>
<div class="card-meta"><span>◷ <?= e(localized_school_value($school, "duration")) ?></span><?php if (
    $display["deadline"]
): ?><span><?= app_language() === "ar" ? "آخر أجل:" : "Limite :" ?> <?= e(
    date("d/m/Y", strtotime($display["deadline"])),
) ?></span><?php else: ?><span><?= e(tr("schools.date_unknown")) ?></span><?php endif; ?>
<?php if ($display["days_remaining"] !== null): ?><span><?= $display[
    "days_remaining"
] >= 0
    ? tr("detail.deadline_countdown", ["days" => (int)$display["days_remaining"]])
    : tr("detail.closed") ?></span><?php endif; ?></div>
<a class="text-link" href="<?= e(
    APP_URL,
) ?>/ecoles/<?= rawurlencode(school_public_slug($school)) ?>"><?= e(tr("schools.details")) ?> <span>→</span></a><?php
if (
    $school["official_url"]
): ?><a class="text-link" target="_blank" rel="noopener noreferrer" href="<?= e(
    $school["official_url"],
) ?>"><?= e(tr("schools.official")) ?></a><?php endif;
if (
    $school["registration_url"]
): ?><a class="text-link" target="_blank" rel="noopener noreferrer" href="<?= e(
    $school["registration_url"],
) ?>"><?= e(tr("schools.apply_link")) ?></a><?php endif;
?></article>
<?php
endforeach; ?></div></div></section>
<?php require __DIR__ . "/includes/footer.php"; ?>
