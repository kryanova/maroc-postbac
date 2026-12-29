<?php
declare(strict_types=1);

if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("CLI only\n");
}
require __DIR__ . "/../includes/bootstrap.php";

try {
    $result = bacguide_sync_run();
    fwrite(
        STDOUT,
        json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) .
            PHP_EOL,
    );
    exit(($result["status"] ?? "failed") === "complete" ? 0 : 1);
} catch (Throwable $exception) {
    error_log("[BacGuide sync] " . $exception->getMessage());
    fwrite(
        STDERR,
        "Échec de synchronisation : " . $exception->getMessage() . PHP_EOL,
    );
    exit(1);
}
