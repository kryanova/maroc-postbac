<?php
require __DIR__ . "/includes/bootstrap.php";

header("Content-Type: application/xml; charset=UTF-8");

$baseUrl = rtrim(APP_URL, "/");
$escapeXml = static fn(string $value): string => htmlspecialchars(
    $value,
    ENT_XML1 | ENT_QUOTES,
    "UTF-8",
);
$urls = [
    ["loc" => $baseUrl . "/", "lastmod" => null],
    ["loc" => $baseUrl . "/ecoles", "lastmod" => null],
    ["loc" => $baseUrl . "/calculatrice", "lastmod" => null],
    ["loc" => $baseUrl . "/seuils-admission-maroc", "lastmod" => null],
    ["loc" => $baseUrl . "/meilleures-ecoles-superieures", "lastmod" => null],
    ["loc" => $baseUrl . "/guide-inscription", "lastmod" => null],
    ["loc" => $baseUrl . "/contact", "lastmod" => null],
    ["loc" => $baseUrl . "/orientation-apres-pc", "lastmod" => null],
    ["loc" => $baseUrl . "/orientation-apres-svt", "lastmod" => null],
    ["loc" => $baseUrl . "/orientation-apres-eco", "lastmod" => null],
    ["loc" => $baseUrl . "/difference-ensa-fst", "lastmod" => null],
];

$schools = db()->query("SELECT id,slug,updated_at FROM schools ORDER BY id")->fetchAll();
foreach ($schools as $school) {
    $slug = school_public_slug($school);
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
        continue;
    }

    $updatedAt = strtotime((string) $school["updated_at"]);
    $urls[] = [
        "loc" => $baseUrl . "/ecoles/" . rawurlencode($slug),
        "lastmod" => $updatedAt === false ? null : date("Y-m-d", $updatedAt),
    ];
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
foreach ($urls as $url) {
    $location = (string) $url["loc"];
    echo "  <url>\n";
    echo "    <loc>" . $escapeXml($location) . "</loc>\n";
    if ($url["lastmod"] !== null) {
        echo "    <lastmod>" . $escapeXml((string) $url["lastmod"]) . "</lastmod>\n";
    }
    foreach (["fr", "ar"] as $language) {
        echo '    <xhtml:link rel="alternate" hreflang="' . $language . '" href="' .
            $escapeXml($location . "?lang=" . $language) . "\" />\n";
    }
    echo "  </url>\n";
}
echo "</urlset>\n";
