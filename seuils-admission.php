<?php
require __DIR__ . "/includes/bootstrap.php";

$snapshot = bacguide_read_cache("schools");
$records = is_array($snapshot["data"]["schools"] ?? null)
    ? $snapshot["data"]["schools"]
    : [];
$search = trim((string)($_GET["q"] ?? ""));
$year = trim((string)($_GET["year"] ?? ""));
$years = [];
$rows = [];

foreach ($records as $record) {
    if (!is_array($record)) {
        continue;
    }
    foreach (($record["thresholds"] ?? []) as $threshold) {
        if (!is_array($threshold)) {
            continue;
        }
        $thresholdYear = trim((string)($threshold["year"] ?? ""));
        if (preg_match('/^\d{4}$/', $thresholdYear)) {
            $years[$thresholdYear] = true;
        }
        $nameFr = (string)($record["name_fr"] ?? "");
        $nameAr = (string)($record["name_ar"] ?? "");
        $value = trim((string)($threshold["value"] ?? ""));
        if ($value === "") {
            continue;
        }
        if ($search !== "" && mb_stripos($nameFr . " " . $nameAr . " " . $value, $search) === false) {
            continue;
        }
        if ($year !== "" && $thresholdYear !== $year) {
            continue;
        }
        $rows[] = [
            "name" => app_language() === "ar" && $nameAr !== "" ? $nameAr : ($nameFr ?: $nameAr),
            "year" => $thresholdYear,
            "value" => $value,
            "verified_at" => (string)($record["verified_at"] ?? ""),
            "url" => (string)($record["official_url"] ?? ""),
        ];
    }
}

usort($rows, static fn(array $a, array $b): int => strcasecmp($a["name"], $b["name"]) ?: strcasecmp($b["year"], $a["year"]));
krsort($years);
$sourceUpdated = (string)($snapshot["data"]["generatedAt"] ?? "");
$attribution = (string)($snapshot["data"]["attribution"]["source"] ?? "BacGuide");
$pageTitle = tr("threshold.title");
$pageDescription = app_language() === "ar"
    ? "اكتشف عتبات القبول التاريخية وشروط الولوج إلى المدارس العليا في المغرب حسب السنة والمؤسسة."
    : "Consultez les seuils d’admission historiques des écoles supérieures au Maroc, classés par établissement et année.";
require __DIR__ . "/includes/header.php";
?>

<section class="page-hero compact">
    <div class="container">
        <span class="eyebrow"><?= e(tr("nav.thresholds")) ?></span>
        <h1><?= e(tr("threshold.title")) ?></h1>
        <p><?= e(tr("threshold.intro")) ?></p>
    </div>
</section>

<section class="container feature-page">
    <section class="content-card">
        <form method="get" class="filter-inline">
            <input type="hidden" name="lang" value="<?= e(app_language()) ?>">
            <label>
                <?= e(tr("threshold.search")) ?>
                <input name="q" value="<?= e($search) ?>" placeholder="<?= e(tr("threshold.search")) ?>">
            </label>
            <label>
                <?= e(tr("threshold.year")) ?>
                <select name="year">
                    <option value=""><?= e(tr("threshold.all_years")) ?></option>
                    <?php foreach (array_keys($years) as $availableYear): ?>
                        <option value="<?= e($availableYear) ?>" <?= $year === $availableYear ? "selected" : "" ?>>
                            <?= e($availableYear) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="btn btn-primary" type="submit"><?= e(tr("schools.apply_filters")) ?></button>
        </form>

        <?php if (!$rows): ?>
            <div class="empty-state">
                <p><?= e($snapshot ? tr("feature.no_data") : tr("feature.no_data")) ?></p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="feature-table">
                    <thead>
                        <tr>
                            <th><?= e(tr("threshold.school")) ?></th>
                            <th><?= e(tr("threshold.year")) ?></th>
                            <th><?= e(tr("threshold.value")) ?></th>
                            <th><?= e(tr("threshold.verified")) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td>
                                    <?php if ($row["url"] !== ""): ?>
                                        <a href="<?= e($row["url"]) ?>" target="_blank" rel="noopener noreferrer"><?= e($row["name"]) ?></a>
                                    <?php else: ?>
                                        <?= e($row["name"]) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($row["year"] ?: "—") ?></td>
                                <td><?= e($row["value"]) ?></td>
                                <td><?= e($row["verified_at"] ?: "—") ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <p class="muted">
        <?= e(tr("feature.source_note")) ?>
        <strong><?= e(tr("feature.source")) ?>:</strong>
        <a href="https://bacguide.ma/api/schools.json" target="_blank" rel="noopener noreferrer"><?= e($attribution) ?></a>
        <?php if ($sourceUpdated !== ""): ?>
            · <?= e(tr("feature.last_update")) ?> <?= e($sourceUpdated) ?>
        <?php endif; ?>
    </p>
</section>

<?php require __DIR__ . "/includes/footer.php"; ?>
