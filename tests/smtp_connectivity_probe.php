<?php
if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("CLI only\n");
}
require __DIR__ . "/../includes/bootstrap.php";
require __DIR__ . "/../includes/mailer.php";
try {
    $mailer = mpb_configure_mailer(new \PHPMailer\PHPMailer\PHPMailer(true));
    if (!$mailer->smtpConnect()) {
        fwrite(STDOUT, "SMTP_AUTH_FAILED\n");
        exit(1);
    }
    $mailer->smtpClose();
    fwrite(STDOUT, "SMTP_AUTH_OK\n");
} catch (Throwable $exception) {
    fwrite(STDOUT, "SMTP_AUTH_FAILED\n");
    exit(1);
}
