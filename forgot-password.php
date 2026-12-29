<?php
require __DIR__ . "/includes/bootstrap.php";
$message = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    if (!rate_limit("forgot", 5, 3600)) {
        $message = tr("contact.rate");
    } else {
        $email = strtolower(trim($_POST["email"] ?? ""));
        $q = db()->prepare(
            "SELECT id,full_name,email FROM users WHERE email=? AND is_verified=1",
        );
        $q->execute([$email]);
        if ($u = $q->fetch()) {
            $token = bin2hex(random_bytes(32));
            db()
                ->prepare(
                    "UPDATE users SET reset_token_hash=?,reset_expires_at=DATE_ADD(NOW(),INTERVAL 1 HOUR) WHERE id=?",
                )
                ->execute([hash("sha256", $token), $u["id"]]);
            $url = APP_URL . "/reset-password.php?token=" . $token;
            $payload = json_encode(
                [
                    "subject" => "Réinitialisation du mot de passe",
                    "html" =>
                        "<p>Bonjour " .
                        e($u["full_name"]) .
                        ',</p><p><a href="' .
                        e($url) .
                        '">Choisir un nouveau mot de passe</a> (valable une heure).</p>',
                ],
                JSON_UNESCAPED_UNICODE,
            );
            db()
                ->prepare(
                    "INSERT INTO notification_queue(user_id,channel,recipient,payload,status,available_at) VALUES(?,'email',?,?,'pending',NOW())",
                )
                ->execute([$u["id"], $u["email"], $payload]);
        }
        $message = tr("auth.forgot_generic");
    }
}
$pageTitle = tr("auth.forgot_title");
require __DIR__ . "/includes/header.php";
?><section class="form-section"><div class="form-card"><h1><?= e(tr("auth.forgot_title")) ?></h1><p class="muted"><?= e(tr("auth.forgot_intro")) ?></p><?php if (
    $message
): ?><div class="alert alert-info"><?= e(
    $message,
) ?></div><?php endif; ?><form method="post" class="stack-form"><?= csrf_field() ?><label><?= e(tr("auth.email")) ?><input type="email" name="email" required></label><button class="btn btn-primary"><?= e(tr("auth.send_link")) ?></button></form></div></section><?php require __DIR__ .
    "/includes/footer.php"; ?>
