<?php
require __DIR__ . "/config/config.php";

header("Content-Type: text/plain; charset=UTF-8");

$basePath = rtrim((string) (parse_url(APP_URL, PHP_URL_PATH) ?: ""), "/");
$restrictedPaths = [
    "/admin/",
    "/student/",
    "/dashboard.php",
    "/login.php",
    "/logout.php",
    "/register.php",
    "/forgot-password.php",
    "/reset-password.php",
    "/verify-email.php",
];

echo "User-agent: *\n";
echo "Allow: /\n";
foreach ($restrictedPaths as $path) {
    echo "Disallow: " . $basePath . $path . "\n";
}
echo "Sitemap: " . rtrim(APP_URL, "/") . "/sitemap.xml\n";
