<?php
declare(strict_types=1);
if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("CLI only\n");
}
require __DIR__ . "/../includes/bootstrap.php";
$queries = [
    "counts" =>
        'SELECT (SELECT COUNT(*) FROM schools) total_schools,(SELECT COUNT(*) FROM school_external_sources WHERE provider="bacguide") bacguide_sources,(SELECT COUNT(*) FROM school_assets) asset_records,(SELECT COUNT(*) FROM bacguide_sync_runs) sync_runs',
    "asset_types" =>
        "SELECT image_type,COUNT(*) total FROM school_assets GROUP BY image_type",
    "missing_images" =>
        'SELECT COUNT(*) missing FROM schools s LEFT JOIN school_assets a ON a.school_id=s.id WHERE a.school_id IS NULL OR a.image_path=""',
    "last_run" =>
        "SELECT status,schools_received,schools_imported,schools_updated,logos_downloaded,photos_downloaded,icons_generated,invalid_images,errors FROM bacguide_sync_runs ORDER BY id DESC LIMIT 1",
    "timeline" =>
        "SELECT COUNT(*) events,COUNT(DISTINCT school_id) schools_with_events,COUNT(DISTINCT academic_year) academic_years FROM school_admission_events",
    "date_verification" =>
        "SELECT COUNT(*) schools_with_verified_dates,COUNT(DISTINCT academic_year) verified_years FROM school_admission_events WHERE source_verified_at IS NOT NULL",
];
foreach ($queries as $label => $sql) {
    echo "== " . $label . " ==" . PHP_EOL;
    print_r(db()->query($sql)->fetchAll());
}
$rows = db()
    ->query("SELECT a.school_id,a.image_path,a.image_type FROM school_assets a")
    ->fetchAll();
$broken = array_values(
    array_filter(
        $rows,
        static fn(array $asset): bool => !is_file(
            dirname(__DIR__) . "/" . $asset["image_path"],
        ),
    ),
);
echo "physical_images=" .
    (count($rows) - count($broken)) .
    "/" .
    count($rows) .
    PHP_EOL;
echo "cache_files=" .
    json_encode(
        array_map(
            static fn(string $key): array => [
                "key" => $key,
                "valid" => bacguide_read_cache($key) !== null,
            ],
            ["schools", "deadlines", "index"],
        ),
    ) .
    PHP_EOL;
