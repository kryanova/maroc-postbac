<?php
declare(strict_types=1);

$environmentFile = dirname(__DIR__) . "/.env";
if (is_file($environmentFile)) {
    $environment = parse_ini_file($environmentFile, false, INI_SCANNER_RAW);
    if ($environment === false) {
        throw new RuntimeException("Le fichier .env est invalide.");
    }
    foreach ($environment as $name => $value) {
        if (!preg_match('/^[A-Z][A-Z0-9_]*$/D', (string) $name)) {
            throw new RuntimeException("Nom de variable invalide dans .env.");
        }
        if (getenv($name) === false) {
            $value = (string) $value;
            putenv($name . "=" . $value);
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

define("APP_ENV", getenv("MPB_ENV") ?: "development");
define("DB_HOST", getenv("MPB_DB_HOST") ?: "127.0.0.1");
define("DB_NAME", getenv("MPB_DB_NAME") ?: "maroc_postbac");
define(
    "DB_USER",
    getenv("MPB_DB_USER") ?: (APP_ENV === "development" ? "root" : ""),
);
define("DB_PASS", getenv("MPB_DB_PASS") ?: "");
define("SMTP_HOST", getenv("MPB_SMTP_HOST") ?: "mail.kryanovadev.com");
define("SMTP_PORT", (int) (getenv("MPB_SMTP_PORT") ?: 465));
define("SMTP_ENCRYPTION", getenv("MPB_SMTP_ENCRYPTION") ?: "ssl");
define("SMTP_USERNAME", getenv("MPB_SMTP_USER") ?: "");
define("SMTP_PASSWORD", getenv("MPB_SMTP_PASS") ?: "");
define("SMTP_FROM", getenv("MPB_MAIL_FROM") ?: SMTP_USERNAME);
define("SMTP_FROM_NAME", getenv("MPB_MAIL_NAME") ?: "Maroc Post-Bac");
define("APP_NAME", "Maroc Post-Bac");
define(
    "APP_URL",
    rtrim(
        getenv("MPB_APP_URL") ?:
        (APP_ENV === "development"
            ? "http://localhost/maroc-postbac"
            : ""),
        "/",
    ),
);
define("UPLOAD_DIR", dirname(__DIR__) . "/uploads");
define("UPLOAD_URL", APP_URL . "/uploads");

if (APP_ENV === "production") {
    if (DB_USER === "" || DB_USER === "root" || DB_PASS === "") {
        error_log("Production database credentials are missing or unsafe.");
        http_response_code(500);
        exit("Configuration de production manquante.");
    }
    if (!preg_match("#^https://#i", APP_URL)) {
        error_log("Production application URL must use HTTPS.");
        http_response_code(500);
        exit("Configuration de production manquante.");
    }
}

date_default_timezone_set("Africa/Casablanca");

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set("session.use_strict_mode", "1");
    ini_set("session.use_only_cookies", "1");
    $secure =
        APP_ENV === "production" ||
        (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off");
    session_name("maroc_postbac_session");
    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => $secure,
        "httponly" => true,
        "samesite" => "Lax",
    ]);
    session_start();
}
