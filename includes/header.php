<?php
$pageTitle = $pageTitle ?? APP_NAME;
$pageDescription = $pageDescription ?? "Découvrez les établissements, concours et dates d’admission post-bac au Maroc.";
$user = current_user();
$admin = $_SESSION["admin"] ?? null;

$requestPath = (string) (parse_url((string) ($_SERVER["REQUEST_URI"] ?? "/"), PHP_URL_PATH) ?: "/");
$appBasePath = rtrim((string) (parse_url(APP_URL, PHP_URL_PATH) ?: ""), "/");
if (
    $appBasePath !== "" &&
    ($requestPath === $appBasePath || str_starts_with($requestPath, $appBasePath . "/"))
) {
    $requestPath = substr($requestPath, strlen($appBasePath)) ?: "/";
}
$legacyRedirects = [
    "/index.php" => "/",
    "/schools.php" => "/ecoles",
    "/calculatrice.php" => "/calculatrice",
    "/seuils-admission.php" => "/seuils-admission-maroc",
    "/meilleures-ecoles.php" => "/meilleures-ecoles-superieures",
    "/inscriptions-2026.php" => "/guide-inscription",
    "/contact.php" => "/contact",
];
if (
    isset($legacyRedirects[$requestPath]) &&
    in_array($_SERVER["REQUEST_METHOD"] ?? "GET", ["GET", "HEAD"], true)
) {
    $queryString = (string) ($_SERVER["QUERY_STRING"] ?? "");
    header(
        "Location: " .
            rtrim(APP_URL, "/") .
            $legacyRedirects[$requestPath] .
            ($queryString !== "" ? "?" . $queryString : ""),
        true,
        301,
    );
    exit();
}
$canonicalAliases = [
    "/index.php" => "/",
    "/schools.php" => "/ecoles",
    "/calculatrice.php" => "/calculatrice",
    "/seuils-admission.php" => "/seuils-admission-maroc",
    "/meilleures-ecoles.php" => "/meilleures-ecoles-superieures",
    "/inscriptions-2026.php" => "/guide-inscription",
    "/contact.php" => "/contact",
];
$requestPath = $canonicalAliases[$requestPath] ?? $requestPath;
if ($requestPath !== "/") {
    $requestPath = rtrim($requestPath, "/");
}
$canonicalBaseUrl = $pageCanonicalUrl ?? rtrim(APP_URL, "/") . $requestPath;
$canonicalUrl = $canonicalBaseUrl;
if (isset($_GET["lang"]) && in_array($_GET["lang"], ["fr", "ar"], true)) {
    $canonicalUrl .= "?lang=" . $_GET["lang"];
}
$frenchAlternateUrl = $canonicalBaseUrl . "?lang=fr";
$arabicAlternateUrl = $canonicalBaseUrl . "?lang=ar";
?>
<!doctype html>
<html lang="<?= e(app_language()) ?>"<?= app_language() === "ar" ? ' dir="rtl"' : "" ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= e($pageDescription) ?>">
    <title><?= e($pageTitle) ?> · Maroc Post-Bac</title>
    <link rel="canonical" href="<?= e($canonicalUrl) ?>">
    <link rel="alternate" hreflang="fr" href="<?= e($frenchAlternateUrl) ?>">
    <link rel="alternate" hreflang="ar" href="<?= e($arabicAlternateUrl) ?>">
    <link rel="alternate" hreflang="x-default" href="<?= e($canonicalBaseUrl) ?>">
    <script type="application/ld+json"><?= json_encode(
        [
            [
                "@context" => "https://schema.org",
                "@type" => "Organization",
                "name" => APP_NAME,
                "url" => rtrim(APP_URL, "/"),
                "logo" => rtrim(APP_URL, "/") . "/assets/images/maroc-postbac-logo.png",
            ],
            [
                "@context" => "https://schema.org",
                "@type" => "WebSite",
                "name" => APP_NAME,
                "url" => rtrim(APP_URL, "/") . "/",
                "inLanguage" => ["fr", "ar"],
                "potentialAction" => [
                    "@type" => "SearchAction",
                    "target" => rtrim(APP_URL, "/") . "/ecoles?q={search_term_string}",
                    "query-input" => "required name=search_term_string",
                ],
            ],
        ],
        JSON_UNESCAPED_SLASHES |
            JSON_UNESCAPED_UNICODE |
            JSON_HEX_TAG |
            JSON_HEX_AMP |
            JSON_HEX_APOS |
            JSON_HEX_QUOT,
    ) ?></script>
    <link rel="icon" href="<?= e(APP_URL) ?>/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(APP_URL) ?>/assets/images/favicon-32x32.png">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(APP_URL) ?>/assets/images/apple-touch-icon.png">
    <link rel="manifest" href="<?= e(APP_URL) ?>/site.webmanifest">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(APP_URL) ?>/assets/css/style.css?v=<?= filemtime(__DIR__ . "/../assets/css/style.css") ?>">
    <script>window.MPB_BASE=<?= json_encode(APP_URL) ?>;</script>
</head>
<body>
<header class="site-header">
    <nav class="navbar container">
        <a class="brand" href="<?= e(APP_URL) ?>/" aria-label="Maroc Post-Bac">
            <img class="brand-logo" src="<?= e(APP_URL) ?>/assets/images/maroc-postbac-logo.png" alt="Maroc Post-Bac" width="320" height="180">
        </a>
        <button class="nav-toggle" aria-label="<?= e(tr("nav.open_menu")) ?>" data-open-label="<?= e(tr("nav.open_menu")) ?>" data-close-label="<?= e(tr("nav.close_menu")) ?>" aria-expanded="false">☰</button>
        <div class="nav-links">
            <a href="<?= e(APP_URL) ?>/ecoles"><?= e(tr("nav.schools")) ?></a>
            <a href="<?= e(APP_URL) ?>/#how"><?= e(tr("nav.how")) ?></a>
            <details class="nav-dropdown">
                <summary><?= e(tr("nav.tools")) ?></summary>
                <div class="nav-dropdown-panel">
                    <a href="<?= e(APP_URL) ?>/calculatrice"><?= e(tr("nav.calculator")) ?></a>
                    <a href="<?= e(APP_URL) ?>/seuils-admission-maroc"><?= e(tr("nav.thresholds")) ?></a>
                    <a href="<?= e(APP_URL) ?>/meilleures-ecoles-superieures"><?= e(tr("nav.best_schools")) ?></a>
                    <a href="<?= e(APP_URL) ?>/guide-inscription"><?= e(tr("nav.registration")) ?></a>
                </div>
            </details>
            <?php if ($admin): ?>
                <a href="<?= e(APP_URL) ?>/admin/index.php"><?= e(tr("nav.admin")) ?></a>
                <a href="<?= e(APP_URL) ?>/admin/settings.php"><?= e(tr("nav.settings")) ?></a>
                <form class="nav-logout-form" method="post" action="<?= e(APP_URL) ?>/admin/logout.php">
                    <?= csrf_field() ?>
                    <button class="nav-cta" type="submit"><?= e(tr("nav.logout_admin")) ?></button>
                </form>
            <?php elseif ($user): ?>
                <a href="<?= e(APP_URL) ?>/dashboard.php"><?= e(tr("nav.dashboard")) ?></a>
                <form class="nav-logout-form" method="post" action="<?= e(APP_URL) ?>/logout.php">
                    <?= csrf_field() ?>
                    <button class="nav-cta" type="submit"><?= e(tr("nav.logout")) ?></button>
                </form>
            <?php else: ?>
                <a href="<?= e(APP_URL) ?>/login.php"><?= e(tr("nav.login")) ?></a>
                <a class="nav-cta" href="<?= e(APP_URL) ?>/register.php"><?= e(tr("nav.register")) ?></a>
            <?php endif; ?>
            <span class="language-switch" aria-label="<?= e(tr("language")) ?>">
                <a href="<?= e(app_language_url("fr")) ?>" hreflang="fr" lang="fr" <?= app_language() === "fr" ? 'aria-current="true"' : "" ?>>FR</a>
                <span aria-hidden="true">|</span>
                <a href="<?= e(app_language_url("ar")) ?>" hreflang="ar" lang="ar" <?= app_language() === "ar" ? 'aria-current="true"' : "" ?>>العربية</a>
            </span>
        </div>
    </nav>
</header>
<main>
<?php foreach (take_flashes() as $item): ?>
    <div class="container">
        <div class="alert alert-<?= e($item["type"]) ?>"><?= e($item["message"]) ?></div>
    </div>
<?php endforeach; ?>
