<?php
require __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/mailer.php";
if (current_user()) {
    redirect("dashboard.php");
}
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    if (!rate_limit("login", 8, 900)) {
        $error = tr("auth.error_rate");
    } else {
        $stmt = db()->prepare("SELECT * FROM users WHERE email=? LIMIT 1");
        $stmt->execute([strtolower(trim($_POST["email"] ?? ""))]);
        $user = $stmt->fetch();
        if (
            $user &&
            password_verify(
                (string) ($_POST["password"] ?? ""),
                $user["password_hash"],
            )
        ) {
            if (!$user["is_verified"]) {
                $verification = db()->prepare(
                    "SELECT user_id FROM email_verifications WHERE user_id=?",
                );
                $verification->execute([$user["id"]]);
                if (!$verification->fetchColumn()) {
                    $code = str_pad(
                        (string) random_int(0, 999999),
                        6,
                        "0",
                        STR_PAD_LEFT,
                    );
                    db()
                        ->prepare(
                            "INSERT INTO email_verifications(user_id,code_hash,expires_at,attempts,sent_at) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE),0,UTC_TIMESTAMP())",
                        )
                        ->execute([
                            $user["id"],
                            password_hash($code, PASSWORD_DEFAULT),
                        ]);
                    db()
                        ->prepare(
                            "UPDATE users SET verification_token_hash=NULL WHERE id=?",
                        )
                        ->execute([$user["id"]]);
                    try {
                        $html =
                            "<p>Bonjour <strong>" .
                            e($user["full_name"]) .
                            "</strong>,</p>" .
                            "<p>Votre code de vérification Maroc Post-Bac est :</p>" .
                            '<p style="font-size:32px;font-weight:bold;letter-spacing:8px;color:#102b55">' .
                            e($code) .
                            "</p>" .
                            "<p>Ce code expire dans 10 minutes. Ne le partagez avec personne.</p>";
                        mpb_send_email(
                            $user["email"],
                            "Votre code de vérification – Maroc Post-Bac",
                            mpb_branded_email(
                                "Vérification de votre adresse",
                                "Vérifiez votre email",
                                $html,
                                "Ouvrir Maroc Post-Bac",
                                APP_URL . "/verify-email.php",
                            ),
                        );
                        $_SESSION["verification_email_sent"] = true;
                    } catch (Throwable $exception) {
                        db()
                            ->prepare(
                                "UPDATE email_verifications SET sent_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 60 SECOND) WHERE user_id=?",
                            )
                            ->execute([$user["id"]]);
                        error_log("Verification email delivery failed.");
                        $_SESSION["verification_email_sent"] = false;
                    }
                }
                session_regenerate_id(true);
                $_SESSION["pending_verification_user_id"] = (int) $user["id"];
                redirect("verify-email.php");
            }
            if (!$user["is_active"]) {
                $error = tr("auth.error_inactive");
            } else {
                session_regenerate_id(true);
                $_SESSION["user"] = [
                    "id" => (int) $user["id"],
                    "name" => $user["full_name"],
                    "email" => $user["email"],
                    "session_version" => (int) $user["session_version"],
                ];
                db()
                    ->prepare("UPDATE users SET last_login_at=NOW() WHERE id=?")
                    ->execute([$user["id"]]);
                redirect("dashboard.php");
            }
        } else {
            $error = tr("auth.error_credentials");
        }
    }
}
$pageTitle = tr("nav.login");
require __DIR__ . "/includes/header.php";
?>
<section class="form-section"><div class="form-card"><span class="eyebrow"><?= e(tr("auth.return")) ?></span><h1><?= e(tr("auth.login_title")) ?></h1><p class="muted"><?= e(tr("auth.login_intro")) ?></p><?php if (
    $error
): ?><div class="alert alert-danger"><?= e(
    $error,
) ?></div><?php endif; ?><form method="post" class="stack-form"><?= csrf_field() ?><label><?= e(tr("auth.email")) ?><input type="email" name="email" required autocomplete="email"></label><label><?= e(tr("auth.password")) ?><input type="password" name="password" required autocomplete="current-password"></label><button class="btn btn-primary"><?= e(tr("auth.submit_login")) ?></button></form><p><a href="<?= e(
    APP_URL,
) ?>/forgot-password.php"><?= e(tr("auth.forgot")) ?></a></p><p><?= e(tr("auth.no_account")) ?> <a href="<?= e(
    APP_URL,
) ?>/register.php"><?= e(tr("nav.register")) ?></a></p></div></section>
<?php require __DIR__ . "/includes/footer.php"; ?>
