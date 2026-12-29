<?php
declare(strict_types=1);
require __DIR__ . "/../includes/bacguide.php";

$assertions = 0;
$check = static function (bool $condition, string $message) use (
    &$assertions,
): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $assertions++;
};
$zone = new DateTimeZone("Africa/Casablanca");
$today = new DateTimeImmutable("2026-07-01", $zone);
$check(
    bacguide_current_academic_year($today) === "2025-2026",
    "Academic year before September",
);
$check(
    bacguide_current_academic_year(
        new DateTimeImmutable("2026-09-01", $zone),
    ) === "2026-2027",
    "Academic year from September",
);
$check(
    bacguide_parse_date("2026-02-29") === null,
    "Reject invalid calendar dates",
);
$check(bacguide_parse_date("2026-07-15") === "2026-07-15", "Accept ISO date");
$check(
    !bacguide_cities_match("تمارة / Témara", "مكناس"),
    "Do not match unrelated cities when Arabic transliteration is empty",
);
$check(bacguide_cities_match("Meknes", "Meknes"), "Match identical city names");
$check(
    bacguide_cities_match("Temara province", "Temara"),
    "Match a city and its longer label",
);
$check(
    bacguide_year_for_date("2026-07-15") === "2026-2027",
    "Assign summer application to next academic intake",
);
$check(
    bacguide_year_for_date("2026-05-15") === "2025-2026",
    "Assign spring date to same academic year",
);
$open = bacguide_status(
    [
        ["event_key" => "application_open", "event_date" => "2026-06-20"],
        ["event_key" => "deadline", "event_date" => "2026-07-20"],
    ],
    null,
    $today,
);
$check(
    $open["status"] === "open" && $open["days_remaining"] === 19,
    "Open status and remaining days",
);
$upcoming = bacguide_status(
    [
        ["event_key" => "application_open", "event_date" => "2026-07-10"],
        ["event_key" => "deadline", "event_date" => "2026-07-20"],
    ],
    null,
    $today,
);
$check(
    $upcoming["status"] === "upcoming" && $upcoming["days_remaining"] === 9,
    "Upcoming status",
);
$closed = bacguide_status(
    [
        ["event_key" => "application_open", "event_date" => "2026-05-01"],
        ["event_key" => "deadline", "event_date" => "2026-06-30"],
    ],
    null,
    $today,
);
$check(
    $closed["status"] === "closed" &&
        $closed["days_remaining"] === -1 &&
        $closed["label"] === "EN ATTENTE D'ANNONCE",
    "Closed status",
);
$unknown = bacguide_status([], null, $today);
$check(
    $unknown["status"] === "unknown" &&
        $unknown["label"] === "DATES NON COMMUNIQUÉES",
    "Unknown status",
);
$pending = bacguide_status([], "2026-06-30", $today);
$check($pending["status"] === "pending", "Pending announcement status");
$medical = ["name_fr" => "Institut de médecine", "diploma" => "Santé"];
$engineering = ["name_fr" => "École informatique", "diploma" => "Ingénierie"];
$medicalSvg = bacguide_generated_svg($medical, "medical-unique-id");
$engineeringSvg = bacguide_generated_svg($engineering, "engineering-unique-id");
$check(
    str_contains($medicalSvg, "<svg") &&
        str_contains($medicalSvg, "Identité générée"),
    "Generate labeled SVG icon",
);
$check(
    $medicalSvg !== $engineeringSvg,
    "Generate distinct field-specific icons",
);
$check(
    bacguide_icon_theme($medical) === "medical" &&
        bacguide_icon_theme($engineering) === "technology",
    "Select field-specific themes",
);
$events = bacguide_record_events(
    [
        "application_open" => "2026-06-01",
        "deadline" => "",
        "exam_date" => "2026-06-30",
    ],
    "2026-2027",
    "https://official.example/admission",
    "2026-06-01",
);
$check(count($events) === 2, "Only include provided dates");
$xml = new DOMDocument();
$check(
    $xml->loadXML($medicalSvg, LIBXML_NONET) &&
        $xml->documentElement->localName === "svg",
    "Generated SVG parses as XML",
);
echo "PASS: " . $assertions . " BacGuide unit assertions." . PHP_EOL;
