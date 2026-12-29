<?php
declare(strict_types=1);

const BACGUIDE_ENDPOINTS = [
    "schools" => "https://bacguide.ma/api/schools.json",
    "deadlines" => "https://bacguide.ma/api/deadlines.json",
    "index" => "https://bacguide.ma/api/index.json",
];

function bacguide_cache_dir(): string
{
    return dirname(__DIR__) . "/storage/cache";
}

function bacguide_fetch(string $url, int $timeout = 20): array
{
    if (!function_exists("curl_init")) {
        throw new RuntimeException("L’extension PHP cURL est requise.");
    }
    $apiKeyVariables = [
        BACGUIDE_ENDPOINTS["schools"] => "MPB_BACGUIDE_SCHOOLS_KEY",
        BACGUIDE_ENDPOINTS["deadlines"] => "MPB_BACGUIDE_DEADLINES_KEY",
        BACGUIDE_ENDPOINTS["index"] => "MPB_BACGUIDE_INDEX_KEY",
    ];
    $headers = ["Accept: application/json"];
    $keyVariable = $apiKeyVariables[$url] ?? null;
    $apiKey = $keyVariable !== null ? getenv($keyVariable) : false;
    if ($apiKey !== false && $apiKey !== "") {
        $headers[] = "X-API-Key: " . $apiKey;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => "MarocPostBac/1.0 (+BacGuide public API consumer)",
        CURLOPT_HTTPHEADER => $headers,
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if (!is_string($body) || $status < 200 || $status >= 300) {
        throw new RuntimeException(
            "HTTP " . $status . ($error ? ": " . $error : ""),
        );
    }
    try {
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new RuntimeException(
            "Réponse JSON invalide : " . $exception->getMessage(),
        );
    }
    if (!is_array($data)) {
        throw new RuntimeException("La racine JSON doit être un objet.");
    }
    return ["body" => $body, "data" => $data];
}

function bacguide_read_cache(string $key): ?array
{
    $path = bacguide_cache_dir() . "/bacguide_" . $key . ".json";
    if (!is_file($path)) {
        return null;
    }
    $body = file_get_contents($path);
    if (!is_string($body)) {
        return null;
    }
    try {
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return null;
    }
    return is_array($data) ? ["body" => $body, "data" => $data] : null;
}

function bacguide_write_cache(string $key, string $body): void
{
    $dir = bacguide_cache_dir();
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException("Impossible de créer le cache BacGuide.");
    }
    $target = $dir . "/bacguide_" . $key . ".json";
    $temporary = $target . "." . bin2hex(random_bytes(5)) . ".tmp";
    if (
        file_put_contents($temporary, $body, LOCK_EX) === false ||
        !rename($temporary, $target)
    ) {
        @unlink($temporary);
        throw new RuntimeException(
            "Échec de l’écriture atomique du cache BacGuide.",
        );
    }
}

function bacguide_normalize(string $value): string
{
    $ascii = iconv("UTF-8", "ASCII//TRANSLIT//IGNORE", $value);
    return strtolower(
        trim(preg_replace("/[^a-z0-9]+/", "-", (string) $ascii), "-"),
    );
}

function bacguide_cities_match(string $firstCity, string $secondCity): bool
{
    $first = bacguide_normalize($firstCity);
    $second = bacguide_normalize($secondCity);
    if ($first === "" || $second === "") {
        return false;
    }
    if ($first === $second) {
        return true;
    }
    if (mb_strlen($first) <= 3 || mb_strlen($second) <= 3) {
        return false;
    }
    return str_contains($first, $second) || str_contains($second, $first);
}

function bacguide_safe_slug(string $value): string
{
    $slug = bacguide_normalize($value);
    return $slug !== ""
        ? substr($slug, 0, 150)
        : "institution-" . bin2hex(random_bytes(4));
}

function bacguide_category_id(array $school): int
{
    $text = mb_strtolower(
        implode(
            " ",
            array_filter([
                (string) ($school["name_fr"] ?? ""),
                (string) ($school["diploma"] ?? ""),
                (string) ($school["category"] ?? ""),
                (string) ($school["access_type"] ?? ""),
            ]),
        ),
    );
    $tests = [
        "sante" => [
            "médec",
            "pharm",
            "santé",
            "infirm",
            "health",
            "ispits",
            "fmp",
            "fmd",
        ],
        "commerce-gestion-architecture" => [
            "commerce",
            "gestion",
            "business",
            "architecture",
            "urbanisme",
            "architect",
            "iscae",
            "encg",
        ],
        "ingenierie-technologie" => [
            "ingén",
            "engineering",
            "technolog",
            "informat",
            "numérique",
            "intelligence artificielle",
            "ensa",
            "ensam",
            "ensias",
        ],
        "formations-courtes-cpge" => [
            "bts",
            "cpge",
            "technicien",
            "formation professionnelle",
            "ofppt",
            "institut de formation",
        ],
    ];
    foreach ($tests as $slug => $keywords) {
        foreach ($keywords as $keyword) {
            if (mb_stripos($text, $keyword) !== false) {
                $q = db()->prepare("SELECT id FROM categories WHERE slug=?");
                $q->execute([$slug]);
                $id = (int) $q->fetchColumn();
                if ($id) {
                    return $id;
                }
            }
        }
    }
    $q = db()->prepare("SELECT id FROM categories WHERE slug=?");
    $q->execute(["autres-specialisations"]);
    return (int) $q->fetchColumn();
}

function bacguide_institution_type(array $school): string
{
    $text = mb_strtolower((string) ($school["category"] ?? ""));
    if (
        str_contains($text, "militaire") ||
        str_contains($text, "شبه عسكرية") ||
        str_contains($text, "عسكرية")
    ) {
        return "military";
    }
    if (str_contains($text, "privé") || str_contains($text, "خاصة")) {
        return "private";
    }
    if (str_contains($text, "semi") || str_contains($text, "شبه عمومية")) {
        return "semi_public";
    }
    if (str_contains($text, "عمومية") || str_contains($text, "public")) {
        return "public";
    }
    return "unspecified";
}

function bacguide_abbreviation(array $school): ?string
{
    foreach (
        [(string) ($school["name_fr"] ?? ""), (string) ($school["name"] ?? "")]
        as $name
    ) {
        if (preg_match("/\(([A-Z0-9][A-Z0-9\/ -]{1,14})\)/u", $name, $match)) {
            return trim($match[1]);
        }
    }
    return null;
}

function bacguide_duration(array $school): string
{
    $value = trim((string) ($school["study_duration"] ?? ""));
    return $value !== "" ? mb_substr($value, 0, 100) : "À consulter";
}

function bacguide_description(array $school): string
{
    $parts = [];
    foreach (["diploma", "access_type", "selection_formula"] as $field) {
        $value = trim((string) ($school[$field] ?? ""));
        if ($value !== "") {
            $parts[] = $value;
        }
    }
    return mb_substr(implode("\n\n", $parts), 0, 6000);
}

function bacguide_registration_url(array $school): ?string
{
    foreach ((array) ($school["registration_portals"] ?? []) as $portal) {
        $url = is_array($portal) ? (string) ($portal["url"] ?? "") : "";
        if (
            filter_var($url, FILTER_VALIDATE_URL) &&
            parse_url($url, PHP_URL_SCHEME) === "https"
        ) {
            return $url;
        }
    }
    $url = (string) ($school["official_url"] ?? "");
    return filter_var($url, FILTER_VALIDATE_URL) &&
        parse_url($url, PHP_URL_SCHEME) === "https"
        ? $url
        : null;
}

function bacguide_find_school(array $school): ?array
{
    $externalId = (string) ($school["id"] ?? "");
    $externalSlug = (string) ($school["slug"] ?? "");
    $q = db()->prepare(
        "SELECT s.* FROM school_external_sources x JOIN schools s ON s.id=x.school_id WHERE x.provider='bacguide' AND (x.external_id=? OR x.external_slug=?) LIMIT 1",
    );
    $q->execute([$externalId, $externalSlug]);
    $found = $q->fetch();
    if ($found) {
        return $found;
    }

    $aliases = [
        "ena-meknes" => "ena-meknes",
        "inau-rabat" => "inau",
        "cpge-maroc" => "cpge",
        "bts-maroc" => "bts",
        "ensa-maroc" => "ensa",
        "encg-maroc" => "encg",
        "fst-maroc" => "fst",
        "iav-rabat" => "iav-hassan-ii",
        "fmp-maroc" => "fmpd",
        "ispits-maroc" => "ispits",
        "isss-settat" => "isss",
        "est-maroc" => "est",
        "ens-esef-maroc" => "esef",
        "isit-tanger" => "isit",
        "isic-rabat" => "isic",
        "ena-maroc" => "ena-architecture",
    ];
    if (isset($aliases[$externalSlug])) {
        $q = db()->prepare("SELECT * FROM schools WHERE slug=? LIMIT 1");
        $q->execute([$aliases[$externalSlug]]);
        if ($found = $q->fetch()) {
            return $found;
        }
    }

    $apiNames = array_filter([
        bacguide_normalize((string) ($school["name_fr"] ?? "")),
        bacguide_normalize((string) ($school["name"] ?? "")),
    ]);
    $rows = db()->query("SELECT * FROM schools")->fetchAll();
    $apiCityText = (string) ($school["city_fr"] ?: $school["city"] ?? "");
    foreach ($rows as $row) {
        if (
            bacguide_normalize($row["slug"]) ===
            bacguide_normalize($externalSlug)
        ) {
            return $row;
        }
        $cityMatches = bacguide_cities_match(
            $apiCityText,
            (string) $row["city"],
        );
        if (
            in_array(bacguide_normalize($row["name"]), $apiNames, true) &&
            $cityMatches
        ) {
            return $row;
        }
        $apiHost = strtolower(
            (string) parse_url(
                (string) ($school["official_url"] ?? ""),
                PHP_URL_HOST,
            ),
        );
        $rowHost = strtolower(
            (string) parse_url(
                (string) ($row["official_url"] ?? ""),
                PHP_URL_HOST,
            ),
        );
        if ($apiHost !== "" && $apiHost === $rowHost && $cityMatches) {
            return $row;
        }
    }
    return null;
}

function bacguide_branch_names(array $branches): array
{
    $map = [
        "رياضيات" => "Sciences Mathématiques",
        "mathématiques" => "Sciences Mathématiques",
        "فيزيائية" => "Sciences Physiques",
        "physique" => "Sciences Physiques",
        "الحياة والأرض" => "Sciences de la Vie et de la Terre",
        "svt" => "Sciences de la Vie et de la Terre",
        "اقتصاد" => "Sciences Économiques",
        "gestion" => "Gestion Comptable",
        "التدبير" => "Gestion Comptable",
        "آداب" => "Lettres",
        "lettres" => "Lettres",
        "إنسانية" => "Sciences Humaines",
        "arts" => "Arts",
        "فنية" => "Arts",
        "technolog" => "Sciences et Technologies",
        "تقنيات" => "Sciences et Technologies",
    ];
    $result = [];
    foreach ($branches as $branch) {
        if (!is_string($branch) || trim($branch) === "") {
            continue;
        }
        $result[] = mb_substr(trim($branch), 0, 100);
        $lower = mb_strtolower($branch);
        foreach ($map as $needle => $normalized) {
            if (mb_stripos($lower, $needle) !== false) {
                $result[] = $normalized;
            }
        }
    }
    return array_values(array_unique($result));
}

function bacguide_year_for_date(string $date): string
{
    $year = (int) substr($date, 0, 4);
    if ((int) substr($date, 5, 2) < 6) {
        $year--;
    }
    return sprintf("%04d-%04d", $year, $year + 1);
}

function bacguide_current_academic_year(
    ?DateTimeImmutable $today = null,
): string {
    $today ??= new DateTimeImmutable(
        "now",
        new DateTimeZone("Africa/Casablanca"),
    );
    $year = (int) $today->format("Y");
    if ((int) $today->format("n") < 9) {
        $year--;
    }
    return sprintf("%04d-%04d", $year, $year + 1);
}

function bacguide_parse_date(mixed $value): ?string
{
    if (
        !is_string($value) ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value))
    ) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat(
        "!Y-m-d",
        trim($value),
        new DateTimeZone("Africa/Casablanca"),
    );
    return $date && $date->format("Y-m-d") === trim($value)
        ? trim($value)
        : null;
}

function bacguide_event_definitions(): array
{
    return [
        "application_open" => [
            "application_open",
            "Ouverture des inscriptions",
            "Début de la période de candidature.",
        ],
        "deadline" => [
            "deadline",
            "Date limite de candidature",
            "Dernier jour pour déposer une candidature.",
        ],
        "preselection_results" => [
            "preselection_results_date",
            "Résultats de présélection",
            "Publication des résultats de présélection.",
        ],
        "written_exam" => [
            "exam_date",
            "Concours écrit",
            "Date du concours ou de l’épreuve d’admission.",
        ],
        "oral_exam" => [
            "oral_exam_date",
            "Entretien oral",
            "Date de l’entretien oral.",
        ],
        "final_results" => [
            "final_results_date",
            "Résultats définitifs",
            "Publication des résultats définitifs.",
        ],
        "final_registration" => [
            "final_registration_deadline",
            "Inscription définitive",
            "Date limite de l’inscription définitive.",
        ],
    ];
}

function bacguide_record_events(
    array $record,
    string $academicYear,
    string $sourceUrl,
    string $verifiedAt,
): array {
    $verifiedDate = bacguide_parse_date($verifiedAt);
    if (!$verifiedDate) {
        return [];
    }
    $events = [];
    foreach (
        bacguide_event_definitions()
        as $key => [$field, $title, $description]
    ) {
        $date = bacguide_parse_date($record[$field] ?? null);
        if ($date) {
            $events[] = [
                "academic_year" => $academicYear,
                "event_key" => $key,
                "event_title" => $title,
                "event_date" => $date,
                "description" => $description,
                "source_url" => $sourceUrl ?: null,
                "verified_at" => $verifiedDate,
            ];
        }
    }
    return $events;
}

function bacguide_icon_theme(array $school): string
{
    $text = mb_strtolower(
        implode(" ", [
            (string) ($school["name_fr"] ?? ""),
            (string) ($school["diploma"] ?? ""),
            (string) ($school["category"] ?? ""),
        ]),
    );
    $themes = [
        "medical" => ["médec", "pharm", "santé", "infirm", "health"],
        "pharmacy" => ["pharmacie", "pharmacy"],
        "business" => ["commerce", "gestion", "management", "business"],
        "architecture" => ["architecture", "urbanisme", "architect"],
        "agriculture" => ["agricol", "agronom", "vétér", "agriculture"],
        "tourism" => ["tourisme", "hôtel", "tourism", "hospitality"],
        "education" => [
            "enseign",
            "éducation",
            "formation des cadres",
            "education",
        ],
        "military" => ["militaire", "armée", "police", "sécurité", "military"],
        "technology" => [
            "informat",
            "numérique",
            "digital",
            "intelligence artificielle",
            "computer",
            "technolog",
            "ingén",
        ],
        "arts" => ["art", "design", "cinéma", "culture"],
    ];
    foreach ($themes as $theme => $keywords) {
        foreach ($keywords as $keyword) {
            if (mb_stripos($text, $keyword) !== false) {
                return $theme;
            }
        };
    }
    return "university";
}

function bacguide_generated_svg(array $school, string $externalId): string
{
    $themes = [
        "medical" =>
            '<path d="M91 48h18v18h18v18h-18v18H91V84H73V66h18z" fill="#2768d7"/><path d="M82 119c8-16 29-16 37 0" fill="none" stroke="#62c5dc" stroke-width="6" stroke-linecap="round"/>',
        "pharmacy" =>
            '<path d="M82 58h36v14H82zM88 72h24v41H88z" fill="none" stroke="#2768d7" stroke-width="6"/><path d="M90 94h20M100 84v20" stroke="#62c5dc" stroke-width="5"/>',
        "business" =>
            '<path d="M68 113V76l32-22 32 22v37z" fill="none" stroke="#2768d7" stroke-width="6"/><path d="M81 93h10v20H81zm27-14h10v34h-10z" fill="#62c5dc"/><path d="M76 67h48" stroke="#132e55" stroke-width="5"/>',
        "architecture" =>
            '<path d="M65 112h70M72 112V76h56v36M67 76l33-24 33 24" fill="none" stroke="#2768d7" stroke-width="6" stroke-linejoin="round"/><path d="M91 87h18v25H91z" fill="#62c5dc"/>',
        "agriculture" =>
            '<path d="M100 117V72M99 93C75 91 70 74 72 61c18 1 31 12 27 32zm3 8c0-23 13-38 30-41 3 19-9 37-30 41z" fill="none" stroke="#138a68" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>',
        "tourism" =>
            '<rect x="68" y="72" width="64" height="46" rx="8" fill="none" stroke="#2768d7" stroke-width="6"/><path d="M87 72V60h26v12M68 91h64M94 88h12v8H94z" fill="none" stroke="#62c5dc" stroke-width="5"/>',
        "education" =>
            '<path d="M100 65c-15-12-29-9-35-5v51c12-5 24-5 35 5 11-10 23-10 35-5V60c-6-4-20-7-35 5z" fill="none" stroke="#2768d7" stroke-width="6"/><path d="M100 65v51" stroke="#62c5dc" stroke-width="5"/>',
        "military" =>
            '<path d="M100 51l37 13v27c0 23-18 37-37 47-19-10-37-24-37-47V64z" fill="none" stroke="#132e55" stroke-width="6"/><path d="M100 71l5 14 15 1-12 9 4 15-12-8-12 8 4-15-12-9 15-1z" fill="#62c5dc"/>',
        "technology" =>
            '<rect x="73" y="66" width="54" height="54" rx="8" fill="none" stroke="#2768d7" stroke-width="6"/><path d="M86 82h28v22H86zM100 54v12m0 54v12M61 93h12m54 0h12M74 67l-8-8m68 68-8-8m0-52 8-8m-68 68 8-8" stroke="#62c5dc" stroke-width="5" stroke-linecap="round"/>',
        "arts" =>
            '<path d="M74 112c7-23 30-50 52-59 8 21-4 49-27 66-9 6-20 4-25-7z" fill="none" stroke="#2768d7" stroke-width="6"/><path d="M76 112l-10 17 20-8M89 102l17 16" fill="none" stroke="#62c5dc" stroke-width="5"/>',
        "university" =>
            '<path d="M62 75l38-24 38 24zM70 111V79m20 32V79m20 32V79m20 32V79M63 117h74" fill="none" stroke="#2768d7" stroke-width="6" stroke-linejoin="round"/><path d="M94 50V38h12v12" stroke="#62c5dc" stroke-width="5"/>',
    ];
    $theme = bacguide_icon_theme($school);
    $seed = hash("sha256", $externalId);
    $accent = ["#2768d7", "#138a68", "#b6740c", "#6253b7", "#227c9d"][
        hexdec($seed[0]) % 5
    ];
    $abbr =
        bacguide_abbreviation($school) ?:
        strtoupper(
            substr(
                bacguide_safe_slug(
                    (string) ($school["name_fr"] ?? ($school["name"] ?? "")),
                ),
                0,
                3,
            ),
        );
    $abbr = mb_substr(preg_replace("/[^A-Za-z0-9]/", "", $abbr) ?: "ÉCO", 0, 5);
    $motif = $themes[$theme] ?? $themes["university"];
    $motif = str_replace("#2768d7", $accent, $motif);
    $title = htmlspecialchars(
        (string) ($school["name_fr"] ?? ($school["name"] ?? "Établissement")),
        ENT_QUOTES | ENT_XML1,
        "UTF-8",
    );
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200" role="img" aria-labelledby="title"><title id="title">Identité générée — ' .
        $title .
        '</title><rect x="1" y="1" width="198" height="198" rx="32" fill="#f2f8ff"/><path d="M15 42Q100 4 185 42M15 158Q100 196 185 158" fill="none" stroke="#d8eaf7" stroke-width="3"/><circle cx="100" cy="87" r="58" fill="#fff" stroke="#dfeaf4" stroke-width="3"/>' .
        $motif .
        '<rect x="48" y="145" width="104" height="32" rx="16" fill="#132e55"/><text x="100" y="166" text-anchor="middle" font-family="Arial,sans-serif" font-size="14" font-weight="700" fill="#fff">' .
        htmlspecialchars($abbr, ENT_QUOTES | ENT_XML1, "UTF-8") .
        "</text></svg>";
}

function bacguide_image_dir(string $type): string
{
    $map = [
        "bacguide_logo" => "bacguide",
        "official_logo" => "official",
        "official_photo" => "photos",
        "generated_icon" => "generated",
        "fallback" => "fallback",
    ];
    return dirname(__DIR__) .
        "/assets/images/schools/" .
        ($map[$type] ?? "generated");
}

function bacguide_save_icon(
    array $school,
    string $externalId,
    int $schoolId,
): string {
    $dir = bacguide_image_dir("generated_icon");
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException("Création du dossier d’icônes impossible.");
    }
    $filename = $schoolId . ".svg";
    $path = $dir . "/" . $filename;
    $svg = bacguide_generated_svg($school, $externalId);
    if (!is_file($path)) {
        file_put_contents($path, $svg, LOCK_EX);
    }
    $fallbackDir = bacguide_image_dir("fallback");
    if (
        !is_dir($fallbackDir) &&
        !mkdir($fallbackDir, 0755, true) &&
        !is_dir($fallbackDir)
    ) {
        throw new RuntimeException(
            "Création du dossier de secours impossible.",
        );
    }
    if (!is_file($fallbackDir . "/" . $filename)) {
        file_put_contents($fallbackDir . "/" . $filename, $svg, LOCK_EX);
    }
    return "assets/images/schools/generated/" . $filename;
}

function bacguide_public_host(string $url): ?string
{
    if (
        !filter_var($url, FILTER_VALIDATE_URL) ||
        strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== "https"
    ) {
        return null;
    }
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if (
        $host === "" ||
        (filter_var(
            $host,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) === false &&
            filter_var($host, FILTER_VALIDATE_IP))
    ) {
        return null;
    }
    $ip = gethostbyname($host);
    if (
        $ip === $host ||
        !filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        )
    ) {
        return null;
    }
    return $host;
}

function bacguide_download_image(
    string $url,
    string $host,
    string $externalId,
    string $type,
): ?array {
    $urlHost = bacguide_public_host($url);
    if (
        !$urlHost ||
        ($urlHost !== $host && !str_ends_with($urlHost, "." . $host))
    ) {
        return null;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => "MarocPostBac/1.0",
        CURLOPT_HTTPHEADER => [
            "Accept: image/avif,image/webp,image/png,image/jpeg",
        ],
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $mime = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    if (
        !is_string($body) ||
        $status < 200 ||
        $status >= 300 ||
        strlen($body) > 3 * 1024 * 1024
    ) {
        return null;
    }
    $actualMime = (new finfo(FILEINFO_MIME_TYPE))->buffer($body);
    $extensions = [
        "image/webp" => "webp",
        "image/png" => "png",
        "image/jpeg" => "jpg",
    ];
    if ($actualMime === "image/svg+xml" || str_contains($body, "<svg")) {
        if (
            stripos($body, "<script") !== false ||
            stripos($body, "<foreignObject") !== false ||
            preg_match(
                "/\\son[a-z]+\\s*=|javascript:|<!DOCTYPE|<!ENTITY/i",
                $body,
            ) ||
            preg_match(
                '/(?:href|src)\\s*=\\s*(?:https?:|["\\x27]\\s*https?:)/i',
                $body,
            )
        ) {
            return null;
        }
        if (!class_exists(DOMDocument::class)) {
            return null;
        }
        $xml = new DOMDocument();
        if (
            !@$xml->loadXML($body, LIBXML_NONET | LIBXML_NOBLANKS) ||
            strtolower($xml->documentElement?->localName ?? "") !== "svg"
        ) {
            return null;
        }
        $actualMime = "image/svg+xml";
        $extensions[$actualMime] = "svg";
    }
    if (!isset($extensions[$actualMime])) {
        return null;
    }
    $hash = hash("sha256", $body);
    $existing = db()->prepare(
        "SELECT image_path,image_type FROM school_assets WHERE sha256=? LIMIT 1",
    );
    $existing->execute([$hash]);
    if ($row = $existing->fetch()) {
        $real = dirname(__DIR__) . "/" . $row["image_path"];
        if (is_file($real)) {
            return [
                "path" => $row["image_path"],
                "type" => $row["image_type"],
                "sha256" => $hash,
                "source_url" => $url,
                "duplicate" => true,
            ];
        }
    }
    $dir = bacguide_image_dir($type);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return null;
    }
    $filename =
        bacguide_safe_slug($externalId) .
        "-" .
        substr($hash, 0, 12) .
        "." .
        $extensions[$actualMime];
    if (file_put_contents($dir . "/" . $filename, $body, LOCK_EX) === false) {
        return null;
    }
    return [
        "path" =>
            "assets/images/schools/" .
            ($type === "bacguide_logo"
                ? "bacguide"
                : ($type === "official_logo"
                    ? "official"
                    : "photos")) .
            "/" .
            $filename,
        "type" => $type,
        "sha256" => $hash,
        "source_url" => $url,
        "duplicate" => false,
    ];
}

function bacguide_official_logo_candidate(
    string $officialUrl,
    string $externalId,
    bool $photo = false,
): ?array {
    $host = bacguide_public_host($officialUrl);
    if (!$host || !function_exists("curl_init")) {
        return null;
    }
    $ch = curl_init($officialUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => "MarocPostBac/1.0",
        CURLOPT_HTTPHEADER => ["Accept: text/html"],
    ]);
    $html = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $mime = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    if (
        !is_string($html) ||
        $status < 200 ||
        $status >= 300 ||
        !str_contains(strtolower($mime), "text/html") ||
        strlen($html) > 2 * 1024 * 1024
    ) {
        return null;
    }
    if (!class_exists(DOMDocument::class)) {
        return null;
    }
    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    $candidates = [];
    foreach ($dom->getElementsByTagName("img") as $img) {
        $alt = strtolower(
            $img->getAttribute("alt") .
                " " .
                $img->getAttribute("class") .
                " " .
                $img->getAttribute("id") .
                " " .
                $img->getAttribute("src"),
        );
        $pattern = $photo
            ? "/campus|faculte|école|ecole|building|college|institut|university/"
            : "/logo|emblem|brand|identite/";
        if (!preg_match($pattern, $alt)) {
            continue;
        }
        $src = trim($img->getAttribute("src"));
        if ($src !== "") {
            $candidates[] = $src;
        }
    }
    foreach ($dom->getElementsByTagName("link") as $link) {
        if (
            !preg_match("/icon|logo/", strtolower($link->getAttribute("rel")))
        ) {
            continue;
        }
        if ($link->getAttribute("href") !== "") {
            $candidates[] = $link->getAttribute("href");
        }
    }
    foreach ($candidates as $candidate) {
        if (str_starts_with($candidate, "//")) {
            $candidate = "https:" . $candidate;
        } elseif (str_starts_with($candidate, "/")) {
            $candidate = "https://" . $host . $candidate;
        } elseif (!preg_match("/^https:\/\//i", $candidate)) {
            $candidate = "https://" . $host . "/" . ltrim($candidate, "/");
        }
        $asset = bacguide_download_image(
            $candidate,
            $host,
            $externalId,
            $photo ? "official_photo" : "official_logo",
        );
        if ($asset) {
            return $asset;
        }
    }
    return null;
}

function bacguide_set_asset(int $schoolId, array $asset): void
{
    db()
        ->prepare(
            "INSERT INTO school_assets(school_id,image_path,image_type,source_url,sha256,checked_at) VALUES(?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE image_path=VALUES(image_path),image_type=VALUES(image_type),source_url=VALUES(source_url),sha256=VALUES(sha256),checked_at=NOW()",
        )
        ->execute([
            $schoolId,
            $asset["path"],
            $asset["type"],
            $asset["source_url"] ?? null,
            $asset["sha256"] ?? null,
        ]);
}

function bacguide_update_branches(
    int $schoolId,
    array $record,
    bool $isNew,
): void {
    $branches = bacguide_branch_names((array) ($record["bac_streams"] ?? []));
    if (!$branches) {
        return;
    }
    if ($isNew) {
        db()
            ->prepare("DELETE FROM school_branches WHERE school_id=?")
            ->execute([$schoolId]);
    }
    $insert = db()->prepare(
        "INSERT IGNORE INTO school_branches(school_id,branch) VALUES(?,?)",
    );
    foreach ($branches as $branch) {
        $insert->execute([$schoolId, $branch]);
    }
}

function bacguide_sync_school(
    array $record,
    array &$stats,
    string $syncAcademicYear,
): void {
    $externalId = trim((string) ($record["id"] ?? ""));
    $externalSlug = trim((string) ($record["slug"] ?? ""));
    $name =
        trim((string) ($record["name_fr"] ?? "")) ?:
        trim((string) ($record["name"] ?? ""));
    if ($externalId === "" || $externalSlug === "" || $name === "") {
        throw new RuntimeException(
            "Établissement sans id, slug ou nom valide.",
        );
    }
    $existing = bacguide_find_school($record);
    $city =
        trim((string) ($record["city_fr"] ?? "")) ?:
        trim((string) ($record["city"] ?? ""));
    $description = bacguide_description($record);
    $requirements = trim((string) ($record["admission_requirement"] ?? ""));
    $official = (string) ($record["official_url"] ?? "");
    $registration = bacguide_registration_url($record);
    $opening = bacguide_parse_date($record["application_open"] ?? null);
    $deadline = bacguide_parse_date($record["deadline"] ?? null);
    $duration = bacguide_duration($record);
    $type = bacguide_institution_type($record);
    $categoryId = bacguide_category_id($record);
    if (!$categoryId) {
        throw new RuntimeException("Catégorie de catalogue introuvable.");
    }
    $isNew = !$existing;
    $importedByProvider =
        $isNew ||
        (bool) ($existing["id"] &&
            !empty($existing["slug"]) &&
            str_contains((string) $existing["slug"], "-bg"));
    $source = db()->prepare(
        "SELECT * FROM school_external_sources WHERE provider='bacguide' AND (external_id=? OR external_slug=?) LIMIT 1",
    );
    $source->execute([$externalId, $externalSlug]);
    $sourceRow = $source->fetch();
    $preserveManual = $sourceRow && !empty($sourceRow["manually_verified_at"]);
    $importedByProvider = $sourceRow
        ? (bool) $sourceRow["imported_by_provider"]
        : $isNew;

    if ($isNew) {
        $baseSlug = bacguide_safe_slug($externalSlug);
        $slug =
            substr($baseSlug, 0, 145) .
            "-bg" .
            substr(hash("sha256", $externalId), 0, 8);
        $stmt = db()->prepare(
            "INSERT INTO schools(category_id,name,slug,description,city,duration,admission_requirements,official_url,registration_url,application_opening,application_deadline,application_status,institution_type,abbreviation) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
        );
        $stmt->execute([
            $categoryId,
            mb_substr($name, 0, 180),
            $slug,
            $description ?:
            "Consultez les liens officiels pour les informations de formation.",
            mb_substr($city ?: "Maroc", 0, 100),
            $duration,
            $requirements ?: "Consultez l’avis officiel de l’établissement.",
            filter_var($official, FILTER_VALIDATE_URL) ? $official : null,
            $registration,
            $opening,
            $deadline,
            "upcoming",
            $type,
            bacguide_abbreviation($record),
        ]);
        $schoolId = (int) db()->lastInsertId();
        $stats["schools_imported"]++;
    } else {
        $schoolId = (int) $existing["id"];
        if (!$preserveManual) {
            if ($importedByProvider) {
                $stmt = db()->prepare(
                    "UPDATE schools SET category_id=?,name=?,description=?,city=?,duration=?,admission_requirements=?,official_url=?,registration_url=?,application_opening=?,application_deadline=?,institution_type=?,abbreviation=? WHERE id=?",
                );
                $stmt->execute([
                    $categoryId,
                    mb_substr($name, 0, 180),
                    $description ?: $existing["description"],
                    mb_substr($city ?: $existing["city"], 0, 100),
                    $duration,
                    $requirements ?: $existing["admission_requirements"],
                    filter_var($official, FILTER_VALIDATE_URL)
                        ? $official
                        : $existing["official_url"],
                    $registration ?: $existing["registration_url"],
                    $opening,
                    $deadline,
                    $type,
                    bacguide_abbreviation($record) ?: $existing["abbreviation"],
                    $schoolId,
                ]);
                if ($stmt->rowCount() > 0) {
                    $stats["schools_updated"]++;
                }
            } else {
                $stmt = db()->prepare(
                    "UPDATE schools SET description=?,admission_requirements=?,official_url=COALESCE(official_url,?),registration_url=COALESCE(registration_url,?),application_opening=COALESCE(application_opening,?),application_deadline=COALESCE(application_deadline,?),institution_type=COALESCE(institution_type,?),abbreviation=COALESCE(abbreviation,?) WHERE id=?",
                );
                $stmt->execute([
                    $existing["description"] ?: $description,
                    $existing["admission_requirements"] ?: $requirements,
                    filter_var($official, FILTER_VALIDATE_URL)
                        ? $official
                        : null,
                    $registration,
                    $opening,
                    $deadline,
                    $type,
                    bacguide_abbreviation($record),
                    $schoolId,
                ]);
            }
        }
    }
    $raw = json_encode(
        $record,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
    );
    db()
        ->prepare(
            "INSERT INTO school_external_sources(school_id,provider,external_id,external_slug,imported_by_provider,raw_record,first_seen_at,last_seen_at) VALUES(?,'bacguide',?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE school_id=VALUES(school_id),raw_record=VALUES(raw_record),last_seen_at=NOW()",
        )
        ->execute([
            $schoolId,
            $externalId,
            $externalSlug,
            $importedByProvider ? 1 : 0,
            $raw,
        ]);
    $stats["source_school_ids"][$schoolId] = true;
    if ($isNew || $importedByProvider) {
        bacguide_update_branches($schoolId, $record, $isNew);
    }
    $diploma = trim((string) ($record["diploma"] ?? ""));
    if ($diploma !== "") {
        db()
            ->prepare(
                "INSERT INTO programs(school_id,name,details) SELECT ?,?,NULL WHERE NOT EXISTS(SELECT 1 FROM programs WHERE school_id=? AND name=?)",
            )
            ->execute([
                $schoolId,
                mb_substr($diploma, 0, 180),
                $schoolId,
                mb_substr($diploma, 0, 180),
            ]);
    }

    $sourceUrl =
        (string) ($record["dates_source_url"] ?? "") ?:
        (string) ($record["official_notice_url"] ?? "") ?:
        $official ?:
        (string) ($record["page_fr"] ?? "") ?:
        (string) ($record["page_ar"] ?? "");
    $verifiedAt = (string) ($record["dates_verified_on"] ?? "");
    $dates = array_filter(
        array_map(
            fn($field) => bacguide_parse_date($record[$field] ?? null),
            array_column(bacguide_event_definitions(), 0),
        ),
    );
    $academicYear = $dates
        ? bacguide_year_for_date(
            (string) ($deadline ?: $opening ?: end($dates)),
        )
        : $syncAcademicYear;
    if (!$preserveManual) {
        db()
            ->prepare(
                "DELETE FROM school_admission_events WHERE school_id=? AND academic_year=? AND source_provider='bacguide'",
            )
            ->execute([$schoolId, $academicYear]);
    }
    foreach (
        $preserveManual
            ? []
            : bacguide_record_events(
                $record,
                $academicYear,
                $sourceUrl,
                $verifiedAt,
            )
        as $event
    ) {
        db()
            ->prepare(
                "INSERT INTO school_admission_events(school_id,academic_year,event_key,event_title,event_date,description,source_provider,source_url,source_verified_at) VALUES(?,?,?,?,?,?,'bacguide',?,?) ON DUPLICATE KEY UPDATE event_title=VALUES(event_title),event_date=VALUES(event_date),description=VALUES(description),source_url=VALUES(source_url),source_verified_at=VALUES(source_verified_at)",
            )
            ->execute([
                $schoolId,
                $event["academic_year"],
                $event["event_key"],
                $event["event_title"],
                $event["event_date"],
                $event["description"],
                $event["source_url"],
                $event["verified_at"],
            ]);
    }
    if (!$preserveManual && $importedByProvider) {
        $currentEvents =
            bacguide_events_for_schools(
                [$schoolId],
                bacguide_current_academic_year(),
            )[$schoolId] ?? [];
        $currentStatus = bacguide_status($currentEvents, $verifiedAt);
        $storedStatus =
            ["open" => "open", "upcoming" => "upcoming", "closed" => "closed"][
                $currentStatus["status"]
            ] ?? "upcoming";
        db()
            ->prepare(
                "UPDATE schools SET application_opening=?,application_deadline=?,application_status=? WHERE id=?",
            )
            ->execute([
                $currentStatus["opening"],
                $currentStatus["deadline"],
                $storedStatus,
                $schoolId,
            ]);
    }

    $asset = null;
    $current = db()->prepare(
        "SELECT image_path,image_type FROM school_assets WHERE school_id=?",
    );
    $current->execute([$schoolId]);
    $currentAsset = $current->fetch();
    $iconExisted = is_file(
        bacguide_image_dir("generated_icon") . "/" . $schoolId . ".svg",
    );
    $generatedPath = bacguide_save_icon($record, $externalId, $schoolId);
    if (!$iconExisted) {
        $stats["icons_generated"]++;
    }
    $legacy = (string) ($existing["image_path"] ?? "");
    if (
        $legacy !== "" &&
        preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $legacy) &&
        is_file(dirname(__DIR__) . "/uploads/" . $legacy)
    ) {
        $asset = [
            "path" => "uploads/" . $legacy,
            "type" => "legacy_upload",
            "source_url" => "Manuel — fichier téléversé",
        ];
    } else {
        $currentIsValid =
            $currentAsset &&
            is_file(dirname(__DIR__) . "/" . $currentAsset["image_path"]);
        if (
            $currentIsValid &&
            in_array(
                $currentAsset["image_type"],
                [
                    "legacy_upload",
                    "bacguide_logo",
                    "official_logo",
                    "official_photo",
                ],
                true,
            )
        ) {
            $asset = [
                "path" => $currentAsset["image_path"],
                "type" => $currentAsset["image_type"],
                "source_url" => null,
            ];
        }
        if (
            (!$asset || $currentAsset["image_type"] === "generated_icon") &&
            !empty($record["logo"])
        ) {
            $host = bacguide_public_host((string) $record["logo"]);
            if ($host === "bacguide.ma") {
                $asset = bacguide_download_image(
                    (string) $record["logo"],
                    "bacguide.ma",
                    $externalId,
                    "bacguide_logo",
                );
            }
            if ($asset && !$asset["duplicate"]) {
                $stats["logos_downloaded"]++;
            }
        }
        if (
            (!$asset ||
                ($currentAsset &&
                    $currentAsset["image_type"] === "generated_icon")) &&
            !empty($record["official_url"])
        ) {
            $asset = bacguide_official_logo_candidate(
                (string) $record["official_url"],
                $externalId,
            );
            if ($asset && !$asset["duplicate"]) {
                $stats["logos_downloaded"]++;
            }
        }
        if (!$asset && !empty($record["official_url"])) {
            $asset = bacguide_official_logo_candidate(
                (string) $record["official_url"],
                $externalId,
                true,
            );
            if ($asset && !$asset["duplicate"]) {
                $stats["photos_downloaded"]++;
            }
        }
        if (!$asset) {
            $asset = [
                "path" => $generatedPath,
                "type" => "generated_icon",
                "source_url" => null,
                "sha256" =>
                    hash_file(
                        "sha256",
                        dirname(__DIR__) . "/" . $generatedPath,
                    ) ?:
                    null,
            ];
        }
    }
    if ($asset) {
        bacguide_set_asset($schoolId, $asset);
        if ($asset["type"] !== "legacy_upload") {
            db()
                ->prepare("UPDATE schools SET image_path=? WHERE id=?")
                ->execute([$asset["path"], $schoolId]);
        }
    }
}

function bacguide_sync_run(): array
{
    $started = date("Y-m-d H:i:s");
    $stats = [
        "schools_received" => 0,
        "schools_imported" => 0,
        "schools_updated" => 0,
        "logos_downloaded" => 0,
        "photos_downloaded" => 0,
        "icons_generated" => 0,
        "invalid_images" => 0,
        "images_valid" => 0,
        "errors" => [],
        "source_school_ids" => [],
    ];
    $responses = [];
    $fresh = [];
    foreach (BACGUIDE_ENDPOINTS as $key => $url) {
        try {
            $response = bacguide_fetch($url);
            if (
                $key === "schools" &&
                (!isset($response["data"]["schools"]) ||
                    !is_array($response["data"]["schools"]) ||
                    !$response["data"]["schools"])
            ) {
                throw new RuntimeException(
                    "Le catalogue schools est vide ou mal formé.",
                );
            }
            if (
                $key === "deadlines" &&
                (!isset($response["data"]["deadlines"]) ||
                    !is_array($response["data"]["deadlines"]) ||
                    (isset($response["data"]["count"]) &&
                        (!is_int($response["data"]["count"]) ||
                            $response["data"]["count"] !== count($response["data"]["deadlines"]))))
            ) {
                throw new RuntimeException(
                    "La liste deadlines est absente ou mal formée.",
                );
            }
            if (
                $key === "index" &&
                !isset($response["data"]["endpoints"]) &&
                !isset($response["data"]["name"])
            ) {
                throw new RuntimeException("Le document index est mal formé.");
            }
            bacguide_write_cache($key, $response["body"]);
            $responses[$key] = $response;
            $fresh[$key] = true;
        } catch (Throwable $exception) {
            $stats["errors"][] = $key . ": " . $exception->getMessage();
            $cached = bacguide_read_cache($key);
            if ($cached) {
                $responses[$key] = $cached;
            }
        }
    }
    if (!isset($responses["schools"])) {
        $errorText = implode("\n", $stats["errors"]);
        db()
            ->prepare(
                "INSERT INTO bacguide_sync_runs(started_at,completed_at,status,errors) VALUES(?,NOW(),'failed',?)",
            )
            ->execute([$started, $errorText]);
        return ["status" => "failed"] + $stats;
    }
    $schoolRecords = $responses["schools"]["data"]["schools"];
    $stats["schools_received"] = count($schoolRecords);
    $generatedAt = bacguide_parse_datetime(
        $responses["schools"]["data"]["generatedAt"] ?? null,
    );
    $year = bacguide_current_academic_year();
    try {
        foreach ($schoolRecords as $record) {
            if (!is_array($record)) {
                $stats["errors"][] =
                    "Record BacGuide ignoré : format non objet.";
                continue;
            }
            try {
                db()->beginTransaction();
                bacguide_sync_school($record, $stats, $year);
                db()->commit();
            } catch (Throwable $exception) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                $stats["errors"][] =
                    (string) ($record["slug"] ?? "record") .
                    ": " .
                    $exception->getMessage();
            }
        }
        if (
            isset($responses["deadlines"]["data"]["deadlines"]) &&
            $responses["deadlines"]["data"]["deadlines"]
        ) {
            bacguide_sync_deadlines(
                $responses["deadlines"]["data"]["deadlines"],
                $stats,
            );
        }
        bacguide_ensure_all_school_images($stats);
        $status = $stats["errors"] ? "partial" : "complete";
    } catch (Throwable $exception) {
        $stats["errors"][] = $exception->getMessage();
        $status = "partial";
    }
    $errorText = implode("\n", $stats["errors"]);
    $stmt = db()->prepare(
        "INSERT INTO bacguide_sync_runs(started_at,completed_at,status,source_generated_at,schools_received,schools_imported,schools_updated,logos_downloaded,photos_downloaded,icons_generated,invalid_images,errors) VALUES(?,NOW(),?,?,?,?,?,?,?,?,?,?)",
    );
    $stmt->execute([
        $started,
        $status,
        $generatedAt,
        $stats["schools_received"],
        $stats["schools_imported"],
        $stats["schools_updated"],
        $stats["logos_downloaded"],
        $stats["photos_downloaded"],
        $stats["icons_generated"],
        $stats["invalid_images"],
        $errorText ?: null,
    ]);
    unset($stats["source_school_ids"]);
    return [
        "status" => $status,
        "generated_at" => $generatedAt,
        "cache_fallback" => array_diff(
            array_keys(BACGUIDE_ENDPOINTS),
            array_keys($fresh),
        ),
    ] + $stats;
}

function bacguide_parse_datetime(mixed $value): ?string
{
    if (!is_string($value) || $value === "") {
        return null;
    }
    try {
        return (new DateTimeImmutable($value))
            ->setTimezone(new DateTimeZone("Africa/Casablanca"))
            ->format("Y-m-d H:i:s");
    } catch (Throwable) {
        return null;
    }
}

function bacguide_sync_deadlines(array $deadlines, array &$stats): void
{
    foreach ($deadlines as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = (string) ($item["id"] ?? ($item["school_id"] ?? ""));
        $slug = (string) ($item["slug"] ?? "");
        $q = db()->prepare(
            "SELECT school_id,raw_record FROM school_external_sources WHERE provider='bacguide' AND (external_id=? OR external_slug=?) LIMIT 1",
        );
        $q->execute([$id, $slug]);
        $source = $q->fetch();
        if (!$source && !empty($item["name"])) {
            $q = db()->prepare(
                "SELECT x.school_id,x.raw_record FROM school_external_sources x JOIN schools s ON s.id=x.school_id WHERE x.provider='bacguide' AND s.name=? LIMIT 1",
            );
            $q->execute([(string) $item["name"]]);
            $source = $q->fetch();
        }
        if (!$source) {
            continue;
        }
        $record = json_decode((string) $source["raw_record"], true) ?: [];
        foreach ($item as $key => $value) {
            if (
                !array_key_exists($key, $record) &&
                in_array(
                    $key,
                    [
                        "application_open",
                        "deadline",
                        "exam_date",
                        "preselection_results_date",
                        "final_results_date",
                        "final_registration_deadline",
                        "oral_exam_date",
                        "academic_year",
                        "dates_source_url",
                        "verified_at",
                    ],
                    true,
                )
            ) {
                $record[$key] = $value;
            }
        }
        $explicitYear = preg_match(
            '/^\d{4}-\d{4}$/',
            (string) ($item["academic_year"] ?? ""),
        )
            ? (string) $item["academic_year"]
            : null;
        $date =
            bacguide_parse_date(
                $item["deadline"] ?? ($item["application_deadline"] ?? null),
            ) ?:
            bacguide_parse_date($item["application_open"] ?? null);
        $year =
            $explicitYear ?:
            ($date
                ? bacguide_year_for_date($date)
                : bacguide_current_academic_year());
        $sourceUrl =
            (string) ($item["source_url"] ??
                ($item["dates_source_url"] ?? ($item["official_url"] ?? "")));
        foreach (
            bacguide_record_events(
                $record,
                $year,
                $sourceUrl,
                (string) ($record["dates_verified_on"] ?? ""),
            )
            as $event
        ) {
            db()
                ->prepare(
                    "INSERT INTO school_admission_events(school_id,academic_year,event_key,event_title,event_date,description,source_provider,source_url,source_verified_at) VALUES(?,?,?,?,?,?,'bacguide',?,?) ON DUPLICATE KEY UPDATE event_date=VALUES(event_date),source_url=VALUES(source_url),source_verified_at=VALUES(source_verified_at)",
                )
                ->execute([
                    (int) $source["school_id"],
                    $year,
                    $event["event_key"],
                    $event["event_title"],
                    $event["event_date"],
                    $event["description"],
                    $event["source_url"],
                    $event["verified_at"],
                ]);
        }
    }
}

function bacguide_ensure_all_school_images(array &$stats): void
{
    $schools = db()
        ->query(
            'SELECT s.id,s.name,s.description,s.city,s.image_path,x.external_id,x.raw_record FROM schools s LEFT JOIN (SELECT source.school_id,source.external_id,source.raw_record FROM school_external_sources source JOIN (SELECT school_id,MIN(id) id FROM school_external_sources WHERE provider="bacguide" GROUP BY school_id) first_source ON first_source.id=source.id) x ON x.school_id=s.id ORDER BY s.id',
        )
        ->fetchAll();
    foreach ($schools as $school) {
        $record = json_decode((string) ($school["raw_record"] ?? ""), true);
        if (!is_array($record)) {
            $record = [
                "name_fr" => $school["name"],
                "diploma" => $school["description"],
            ];
        }
        $externalId =
            (string) ($school["external_id"] ?? "") ?:
            "local-school-" . (int) $school["id"];
        $fallbackPath =
            bacguide_image_dir("fallback") . "/" . (int) $school["id"] . ".svg";
        $fallbackMissing = !is_file($fallbackPath);
        bacguide_save_icon($record, $externalId, (int) $school["id"]);
        if ($fallbackMissing) {
            $stats["icons_generated"]++;
        }

        $assetQuery = db()->prepare(
            "SELECT image_path,image_type FROM school_assets WHERE school_id=?",
        );
        $assetQuery->execute([(int) $school["id"]]);
        $asset = $assetQuery->fetch();
        $imagePath = (string) ($asset["image_path"] ?? "");
        $valid =
            $imagePath !== "" && is_file(dirname(__DIR__) . "/" . $imagePath);
        $legacy = (string) ($school["image_path"] ?? "");
        if (
            !$valid &&
            $legacy !== "" &&
            preg_match('/^[a-f0-9]{32}\\.(jpg|png|webp)$/', $legacy) &&
            is_file(dirname(__DIR__) . "/uploads/" . $legacy)
        ) {
            $asset = [
                "path" => "uploads/" . $legacy,
                "type" => "legacy_upload",
                "source_url" => "Manuel — fichier téléversé",
            ];
            bacguide_set_asset((int) $school["id"], $asset);
            $imagePath = $asset["path"];
            $valid = true;
        }
        if (!$valid) {
            $active =
                "assets/images/schools/generated/" .
                (int) $school["id"] .
                ".svg";
            bacguide_set_asset((int) $school["id"], [
                "path" => $active,
                "type" => "generated_icon",
                "source_url" => null,
                "sha256" =>
                    hash_file("sha256", dirname(__DIR__) . "/" . $active) ?:
                    null,
            ]);
            db()
                ->prepare("UPDATE schools SET image_path=? WHERE id=?")
                ->execute([$active, (int) $school["id"]]);
            $asset = ["image_type" => "generated_icon"];
            $imagePath = $active;
        }
        if (
            ($asset["image_type"] ?? ($asset["type"] ?? "")) !==
            "legacy_upload"
        ) {
            db()
                ->prepare("UPDATE schools SET image_path=? WHERE id=?")
                ->execute([$imagePath, (int) $school["id"]]);
        }
        $stats["images_valid"]++;
    }
}

function bacguide_events_for_schools(
    array $schoolIds,
    ?string $academicYear = null,
): array {
    $ids = array_values(
        array_unique(array_filter(array_map("intval", $schoolIds))),
    );
    if (!$ids) {
        return [];
    }
    $academicYear ??= bacguide_current_academic_year();
    $placeholders = implode(",", array_fill(0, count($ids), "?"));
    try {
        $stmt = db()->prepare(
            "SELECT school_id,academic_year,event_key,event_title,event_date,description,source_url,source_verified_at FROM school_admission_events WHERE academic_year=? AND school_id IN ($placeholders) ORDER BY event_date,event_key",
        );
        $stmt->execute(array_merge([$academicYear], $ids));
        $result = [];
        foreach ($stmt->fetchAll() as $event) {
            $result[(int) $event["school_id"]][] = $event;
        }
    } catch (PDOException) {
        return [];
    }
    return $result;
}

function bacguide_public_school_data(array $schools): array
{
    $ids = array_values(
        array_unique(
            array_filter(
                array_map(fn($school) => (int) ($school["id"] ?? 0), $schools),
            ),
        ),
    );
    if (!$ids) {
        return [];
    }
    $events = bacguide_events_for_schools($ids);
    $placeholders = implode(",", array_fill(0, count($ids), "?"));
    $verified = [];
    try {
        $stmt = db()->prepare(
            "SELECT school_id,JSON_UNQUOTE(JSON_EXTRACT(raw_record,'$.verified_at')) AS verified_at FROM school_external_sources WHERE provider='bacguide' AND school_id IN ($placeholders)",
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) {
            $verified[(int) $row["school_id"]] = $row["verified_at"];
        }
    } catch (PDOException) {
    }
    $result = [];
    foreach ($schools as $school) {
        $id = (int) $school["id"];
        $result[$id] = [
            "events" => $events[$id] ?? [],
            "status" => bacguide_status(
                $events[$id] ?? [],
                $verified[$id] ?? null,
            ),
            "academic_year" => bacguide_current_academic_year(),
        ];
    }
    return $result;
}

function bacguide_status(
    array $events,
    ?string $verifiedAt = null,
    ?DateTimeImmutable $today = null,
): array {
    $today ??= new DateTimeImmutable(
        "today",
        new DateTimeZone("Africa/Casablanca"),
    );
    $byKey = [];
    foreach ($events as $event) {
        $byKey[$event["event_key"]] = $event["event_date"];
    }
    $opening = $byKey["application_open"] ?? null;
    $deadline = $byKey["deadline"] ?? null;
    $status = "unknown";
    $label = "DATES NON COMMUNIQUÉES";
    $remaining = null;
    if ($opening || $deadline) {
        $openDate = $opening
            ? new DateTimeImmutable(
                $opening,
                new DateTimeZone("Africa/Casablanca"),
            )
            : null;
        $closeDate = $deadline
            ? new DateTimeImmutable(
                $deadline,
                new DateTimeZone("Africa/Casablanca"),
            )
            : null;
        if ($openDate && $openDate > $today) {
            $status = "upcoming";
            $label = "INSCRIPTIONS BIENTÔT OUVERTES";
        } elseif ($closeDate && $closeDate < $today) {
            $status = "closed";
            $label = "EN ATTENTE D'ANNONCE";
        } elseif (
            (!$openDate || $openDate <= $today) &&
            $closeDate &&
            $closeDate >= $today
        ) {
            $status = "open";
            $label = "INSCRIPTIONS OUVERTES";
        }
    } else {
        $verified = bacguide_parse_date($verifiedAt ?? "");
        if (
            $verified &&
            $verified >= $today->modify("-180 days")->format("Y-m-d")
        ) {
            $status = "pending";
            $label = "EN ATTENTE D'ANNONCE";
        }
    }
    if ($status === "upcoming" && $opening) {
        $remaining = (int) $today
            ->diff(
                new DateTimeImmutable(
                    $opening,
                    new DateTimeZone("Africa/Casablanca"),
                ),
            )
            ->format("%r%a");
    } elseif (in_array($status, ["open", "closed"], true) && $deadline) {
        $remaining = (int) $today
            ->diff(
                new DateTimeImmutable(
                    $deadline,
                    new DateTimeZone("Africa/Casablanca"),
                ),
            )
            ->format("%r%a");
    }
    return [
        "status" => $status,
        "label" => $label,
        "days_remaining" => $remaining,
        "opening" => $opening,
        "deadline" => $deadline,
    ];
}

function bacguide_school_calendar(int $schoolId): array
{
    $year = bacguide_current_academic_year();
    $events = bacguide_events_for_schools([$schoolId], $year)[$schoolId] ?? [];
    try {
        $stmt = db()->prepare(
            "SELECT JSON_UNQUOTE(JSON_EXTRACT(raw_record,'$.verified_at')) FROM school_external_sources WHERE provider='bacguide' AND school_id=?",
        );
        $stmt->execute([$schoolId]);
        $verifiedAt = $stmt->fetchColumn();
    } catch (PDOException) {
        $verifiedAt = null;
    }
    return [
        "events" => $events,
        "status" => bacguide_status(
            $events,
            is_string($verifiedAt) ? $verifiedAt : null,
        ),
        "academic_year" => $year,
    ];
}

function bacguide_timeline_status(
    string $date,
    ?DateTimeImmutable $today = null,
): string {
    $today ??= new DateTimeImmutable(
        "today",
        new DateTimeZone("Africa/Casablanca"),
    );
    $eventDate = new DateTimeImmutable(
        $date,
        new DateTimeZone("Africa/Casablanca"),
    );
    if ($eventDate->format("Y-m-d") === $today->format("Y-m-d")) {
        return "Aujourd’hui";
    }
    return $eventDate > $today ? "À venir" : "Passé";
}

function bacguide_image_type_label(string $type): string
{
    return [
        "bacguide_logo" => "Image fournie par BacGuide",
        "official_logo" => "Logo officiel du site",
        "official_photo" => "Photo officielle",
        "generated_icon" => "Icône générée (non officielle)",
        "legacy_upload" => "Image téléversée manuellement",
        "fallback" => "Icône de secours",
    ][$type] ?? "Identité visuelle";
}
